<?php

namespace App\Services;

use App\Models\Book;
use App\Models\EventRegistration;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

class ExpiryService
{
    public function expireRegistration(EventRegistration $reg): void
    {
        if ($reg->status !== 'menunggu_bayar') {
            return;
        }

        $reg->forceFill(['status' => 'kadaluarsa'])->save();
        $this->closePayments(['registration_id' => $reg->id]);
    }

    // status -> kadaluarsa, stok dikembalikan
    public function expireOrder(Order $order): void
    {
        if ($order->status !== 'menunggu_bayar') {
            return;
        }

        DB::transaction(function () use ($order) {
            $order->loadMissing('items');

            foreach ($order->items as $it) {
                Book::withTrashed()->whereKey($it->book_id)->increment('stok', $it->qty);
            }

            $order->forceFill(['status' => 'kadaluarsa'])->save();
            $this->closePayments(['order_id' => $order->id]);
        });
    }

    private function closePayments(array $owner): void
    {
        Payment::where($owner)
            ->where('transaction_status', 'pending')
            ->update(['transaction_status' => 'expire']);
    }
}