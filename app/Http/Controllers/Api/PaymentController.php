<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EventRegistration;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Http\Request;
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

    public function payRegistration(Request $request, EventRegistration $registration, PaymentService $payments)
    {
        if ($registration->user_id !== $request->user()->id) {
            return $this->failed('Akses ditolak.', 403);
        }

        $payment = $payments->payRegistration($registration, $request->user());

        return $this->respond($payment, 'Pendaftaran tidak bisa dibayar (sudah lunas atau kadaluarsa). Silakan daftar ulang.');
    }

    public function payOrder(Request $request, Order $order, PaymentService $payments)
    {
        if ($order->user_id !== $request->user()->id) {
            return $this->failed('Akses ditolak.', 403);
        }

        $payment = $payments->payOrder($order, $request->user());

        return $this->respond($payment, 'Pesanan tidak bisa dibayar (sudah dibayar, dibatalkan, atau kadaluarsa).');
    }

    private function respond(?Payment $payment, string $failMessage)
    {
        if (! $payment) {
            return $this->failed($failMessage);
        }

        return $this->success('Token pembayaran berhasil diperoleh.', [
            'snap_token'        => $payment->snap_token,
            'client_key'        => config('midtrans.client_key'),
            'midtrans_order_id' => $payment->midtrans_order_id,
            'expired_at'        => $payment->expired_at,
        ]);
    }

    public function syncRegistration(Request $request, EventRegistration $registration, PaymentService $payments)
    {
        if ($registration->user_id !== $request->user()->id) {
            return $this->failed('Akses ditolak.', 403);
        }

        $payments->syncOwnerPayment(['registration_id' => $registration->id]);

        return $this->success('Status pembayaran diperbarui.', [
            'registration' => $registration->fresh(['event', 'subject']),
        ]);
    }

    public function syncOrder(Request $request, Order $order, PaymentService $payments)
    {
        if ($order->user_id !== $request->user()->id) {
            return $this->failed('Akses ditolak.', 403);
        }

        $payments->syncOwnerPayment(['order_id' => $order->id]);

        return $this->success('Status pembayaran diperbarui.', [
            'order' => $order->fresh(['items.book', 'payment']),
        ]);
    }
}
