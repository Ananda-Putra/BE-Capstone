<?php

namespace App\Services;

use App\Models\EventRegistration;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Models\Book;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Midtrans\Transaction;

class PaymentService
{
    public function __construct(
        private MidtransService $midtrans,
        private ExpiryService $expiry,
    ) {}

    public function payRegistration(EventRegistration $registration, User $user): ?Payment
    {
        return DB::transaction(function () use ($registration, $user) {
            $reg = EventRegistration::with('event')->lockForUpdate()->find($registration->id);

            if ($reg->status !== 'menunggu_bayar' || Carbon::parse($reg->expired_at)->isPast()) {
                return null;
            }

            $amount = (int) $reg->event->harga;

            return $this->snap(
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
    }

    public function payOrder(Order $order, User $user): ?Payment
    {
        return DB::transaction(function () use ($order, $user) {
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
                $o->kode,
                (int) $o->total_harga,
                $items,
                ['first_name' => $o->penerima, 'email' => $user->email, 'phone' => $o->no_hp],
                $o->expired_at,
                ['order_id' => $o->id]
            );
        });
    }

    public function cancelPending(Order $order): void
    {
        Payment::where('order_id', $order->id)
            ->where('transaction_status', 'pending')
            ->get()
            ->each(function ($p) {
                try {
                    Transaction::cancel($p->midtrans_order_id);
                } catch (\Throwable $e) {
                    // best effort
                }
                $p->forceFill(['transaction_status' => 'cancel'])->save();
            });
    }


    // return false kalau signature tidak valid
    public function handleNotification(array $p): bool
    {
        if (! $this->midtrans->validSignature($p)) {
            return false;
        }

        DB::transaction(function () use ($p) {
            $payment = Payment::where('midtrans_order_id', $p['order_id'] ?? '')
                ->lockForUpdate()
                ->first();

            // order_id tidak dikenal (mis. "test notification" dari dashboard)
            if (! $payment) {
                return;
            }

            // nominal harus sama dengan yang kita simpan
            if ((int) round((float) ($p['gross_amount'] ?? 0)) !== (int) $payment->gross_amount) {
                return;
            }

            $status = $p['transaction_status'] ?? '';
            $fraud  = $p['fraud_status'] ?? null;
            $lunas  = $status === 'settlement' || ($status === 'capture' && $fraud === 'accept');

            // sudah lunas: jangan diturunkan oleh notifikasi telat/duplikat
            if ($payment->paid_at && ! $lunas) {
                return;
            }

            $payment->forceFill([
                'transaction_id'     => $p['transaction_id'] ?? $payment->transaction_id,
                'payment_type'       => $p['payment_type'] ?? $payment->payment_type,
                'transaction_status' => $status,
                'fraud_status'       => $fraud,
                'raw_response'       => $p,
            ]);

            if ($lunas) {
                $payment->paid_at = $payment->paid_at ?? now();
                $payment->save();
                $this->markPaid($payment);
            } elseif ($status === 'expire') {
                $payment->save();
                $this->markExpired($payment);
            } else {
                $payment->save();
            }
        });

        return true;
    }

    private function snap(string $kode, int $amount, array $items, array $customer, $expiredAt, array $owner): Payment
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

        // Snap membatasi order_id hingga 50 karakter, termasuk pemisah dan ULID (26 karakter).
        $orderId = substr($kode, 0, 23) . '-' . Str::ulid();
        $menit   = min(120, max(1, (int) ceil(now()->diffInSeconds(Carbon::parse($expiredAt), false) / 60)));

        $token = $this->midtrans->snapToken([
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

    private function markPaid(Payment $payment): void
    {
        if ($payment->registration_id) {
            $reg = EventRegistration::lockForUpdate()->find($payment->registration_id);

            if ($reg && $reg->status !== 'lunas') {
                // paid_at dipakai untuk tie-break ranking
                $reg->forceFill(['status' => 'lunas', 'paid_at' => $payment->paid_at])->save();
            }
        }

        if ($payment->order_id) {
            $order = Order::with('items')->lockForUpdate()->find($payment->order_id);

            if ($order && $order->status === 'menunggu_bayar') {
                $order->forceFill(['status' => 'dibayar', 'paid_at' => $payment->paid_at])->save();
            } elseif ($order && in_array($order->status, ['kadaluarsa', 'batal'], true)) {
                $this->reviveOrder($order, $payment);
            }
        }
    }

    private function markExpired(Payment $payment): void
    {
        if ($payment->registration_id) {
            $reg = EventRegistration::lockForUpdate()->find($payment->registration_id);
            if ($reg) {
                $this->expiry->expireRegistration($reg);
            }
        }

        if ($payment->order_id) {
            $order = Order::lockForUpdate()->find($payment->order_id);
            if ($order) {
                $this->expiry->expireOrder($order);
            }
        }
    }

    private function reviveOrder(Order $order, Payment $payment): void
    {
        $books = Book::withTrashed()
            ->whereIn('id', $order->items->pluck('book_id'))
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($order->items as $it) {
            if (($books[$it->book_id]->stok ?? 0) < $it->qty) {
                Log::warning('Pembayaran masuk setelah ' . $order->status . ', stok tidak cukup. Perlu refund manual.', [
                    'order'   => $order->kode,
                    'payment' => $payment->midtrans_order_id,
                ]);
                return;
            }
        }

        foreach ($order->items as $it) {
            $books[$it->book_id]->decrement('stok', $it->qty);
        }

        $order->forceFill(['status' => 'dibayar', 'paid_at' => $payment->paid_at])->save();
    }

    public function syncOwnerPayment(array $owner): ?Payment
    {
        $payment = Payment::where($owner)->latest('id')->first();

        if (! $payment) {
            return null;
        }

        $statusObj = Transaction::status($payment->midtrans_order_id);
        $p = json_decode(json_encode($statusObj), true);

        DB::transaction(function () use ($payment, $p) {
            $locked = Payment::lockForUpdate()->find($payment->id);
            if (! $locked) {
                return;
            }

            $status = $p['transaction_status'] ?? '';
            $fraud  = $p['fraud_status'] ?? null;
            $lunas  = $status === 'settlement' || ($status === 'capture' && $fraud === 'accept');

            if ($locked->paid_at && ! $lunas) {
                return;
            }

            $locked->forceFill([
                'transaction_id'     => $p['transaction_id'] ?? $locked->transaction_id,
                'payment_type'       => $p['payment_type'] ?? $locked->payment_type,
                'transaction_status' => $status,
                'fraud_status'       => $fraud,
                'raw_response'       => $p,
            ]);

            if ($lunas) {
                $locked->paid_at = $locked->paid_at ?? now();
                $locked->save();
                $this->markPaid($locked);
            } elseif ($status === 'expire') {
                $locked->save();
                $this->markExpired($locked);
            } else {
                $locked->save();
            }
        });

        return $payment->fresh();
    }
}
