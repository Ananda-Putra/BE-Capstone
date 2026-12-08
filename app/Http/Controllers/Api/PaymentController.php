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
use App\Services\PaymentService;

class PaymentController extends Controller
{
    // --- ENDPOINT ADMIN ---

    public function index(Request $request)
    {
        $payments = Payment::with([
                'registration:id,kode,user_id,event_id,nama_lengkap,status,paid_at',
                'registration.event:id,judul',
                'registration.user:id,name,email',
                'order:id,kode,user_id,penerima,status,paid_at',
                'order.user:id,name,email',
            ])
            ->when($request->jenis === 'event', fn ($q) => $q->whereNotNull('registration_id'))
            ->when($request->jenis === 'order', fn ($q) => $q->whereNotNull('order_id'))
            ->when($request->status, function ($q, $s) {
                match ($s) {
                    'paid'    => $q->whereIn('transaction_status', ['settlement', 'capture']),
                    'pending' => $q->where('transaction_status', 'pending'),
                    'expired' => $q->whereIn('transaction_status', ['expire', 'expired']),
                    'failed'  => $q->whereIn('transaction_status', ['cancel', 'deny', 'failure']),
                    default   => $q->where('transaction_status', $s),
                };
            })
            ->when($request->q, function ($q, $s) {
                $q->where(function ($w) use ($s) {
                    $w->where('midtrans_order_id', 'like', "%{$s}%")
                      ->orWhereHas('registration', fn ($r) => $r
                          ->where('kode', 'like', "%{$s}%")
                          ->orWhere('nama_lengkap', 'like', "%{$s}%"))
                      ->orWhereHas('order', fn ($o) => $o
                          ->where('kode', 'like', "%{$s}%")
                          ->orWhere('penerima', 'like', "%{$s}%"));
                });
            })
            ->latest()
            ->paginate(20);

        if ($payments->isEmpty()) {
            return $this->failed('Transaksi tidak ditemukan.', 404);
        }

        return $this->success('Transaksi ditemukan.', [
            'payments' => $payments->items(),
            'meta'     => [
                'current_page' => $payments->currentPage(),
                'last_page'    => $payments->lastPage(),
                'per_page'     => $payments->perPage(),
                'total'        => $payments->total(),
            ],
        ]);
    }

    public function show(Payment $payment)
    {
        $payment->load([
            'registration.event:id,judul,harga',
            'registration.subject:id,nama',
            'registration.user:id,name,email,phone',
            'order.items.book',
            'order.user:id,name,email,phone',
        ]);

        return $this->success('Transaksi ditemukan.', ['payment' => $payment]);
    }

    // --- ENDPOINT USER ---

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
    public function syncRegistration(Request $request, EventRegistration $registration, PaymentService $payments)
    {
        abort_unless($registration->user_id === $request->user()->id, 403);

        $payments->syncOwnerPayment(['registration_id' => $registration->id]);

        return response()->json([
            'message' => 'Status pembayaran diperbarui.',
            'data'    => $registration->fresh(['event', 'subject', 'payment']),
        ]);
    }

    public function syncOrder(Request $request, Order $order, PaymentService $payments)
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        $payments->syncOwnerPayment(['order_id' => $order->id]);

        return response()->json([
            'message' => 'Status pembayaran diperbarui.',
            'data'    => $order->fresh(['items.book', 'payment']),
        ]);
    }
}
