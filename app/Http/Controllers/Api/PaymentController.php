<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EventRegistration;
use App\Models\Order;
use App\Models\Payment;
use App\Services\MidtransService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    public function payRegistration(Request $request, EventRegistration $registration, MidtransService $midtrans)
    {
        abort_unless($registration->user_id === $request->user()->id, 403);
        $user = $request->user();

        $payment = DB::transaction(function () use ($registration, $user, $midtrans) {
            $reg = EventRegistration::with('event')->lockForUpdate()->find($registration->id);

            if ($reg->status !== 'menunggu_bayar' || Carbon::parse($reg->expired_at)->isPast()) {
                return null;
            }

            $amount = (int) $reg->event->harga;

            return $this->snap(
                $midtrans,
                $reg->kode,
                $amount,
                [[
                    'id'       => 'EVENT-' . $reg->event_id,
                    'price'    => $amount,
                    'quantity' => 1,
                    'name'     => mb_substr('Pendaftaran ' . $reg->event->judul, 0, 50),
                ]],
                ['first_name' => $reg->nama_lengkap, 'email' => $user->email, 'phone' => $reg->no_whatsapp],
                $reg->expired_at,
                ['registration_id' => $reg->id]
            );
        });

        return $this->respond($payment, 'Pendaftaran tidak bisa dibayar (sudah lunas atau kadaluarsa). Silakan daftar ulang.');
    }

    public function payOrder(Request $request, Order $order, MidtransService $midtrans)
    {
        abort_unless($order->user_id === $request->user()->id, 403);
        $user = $request->user();

        $payment = DB::transaction(function () use ($order, $user, $midtrans) {
            $o = Order::with('items.book')->lockForUpdate()->find($order->id);

            if ($o->status !== 'menunggu_bayar' || Carbon::parse($o->expired_at)->isPast()) {
                return null;
            }

            $items = $o->items->map(fn ($it) => [
                'id'       => 'BOOK-' . $it->book_id,
                'price'    => (int) $it->harga_satuan,
                'quantity' => (int) $it->qty,
                'name'     => mb_substr($it->book->judul ?? 'Buku', 0, 50),
            ])->all();

            return $this->snap(
                $midtrans,
                $o->kode,
                (int) $o->total_harga,
                $items,
                ['first_name' => $o->penerima, 'email' => $user->email, 'phone' => $o->no_hp],
                $o->expired_at,
                ['order_id' => $o->id]
            );
        });

        return $this->respond($payment, 'Pesanan tidak bisa dibayar (sudah dibayar, dibatalkan, atau kadaluarsa).');
    }

    private function respond(?Payment $payment, string $failMessage)
    {
        if (! $payment) {
            return response()->json(['message' => $failMessage], 422);
        }

        return response()->json([
            'snap_token'        => $payment->snap_token,
            'client_key'        => config('midtrans.client_key'),
            'midtrans_order_id' => $payment->midtrans_order_id,
            'expired_at'        => $payment->expired_at,
        ]);
    }

    // $owner = ['registration_id' => x] atau ['order_id' => x]
    private function snap(MidtransService $midtrans, string $kode, int $amount, array $items, array $customer, $expiredAt, array $owner): Payment
    {
        // pakai ulang transaksi pending yang masih berlaku
        $existing = Payment::where($owner)
            ->where('transaction_status', 'pending')
            ->whereNotNull('snap_token')
            ->where('expired_at', '>', now())
            ->latest('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        // order_id Midtrans harus unik: ODR-001, ODR-001-2, ...
        $n       = Payment::where($owner)->count();
        $orderId = $n === 0 ? $kode : $kode . '-' . ($n + 1);
        $menit   = min(120, max(1, (int) ceil(now()->diffInSeconds(Carbon::parse($expiredAt), false) / 60)));

        $token = $midtrans->snapToken([
            'transaction_details' => ['order_id' => $orderId, 'gross_amount' => $amount],
            'item_details'        => $items,
            'customer_details'    => $customer,
            'expiry'              => [
                'start_time' => now()->format('Y-m-d H:i:s O'),
                'unit'       => 'minutes',
                'duration'   => $menit,
            ],
        ]);

        $payment = (new Payment)->forceFill($owner + [
            'midtrans_order_id'  => $orderId,
            'snap_token'         => $token,
            'gross_amount'       => $amount,
            'transaction_status' => 'pending',
            'expired_at'         => $expiredAt,
        ]);
        $payment->save();

        return $payment;
    }
}
