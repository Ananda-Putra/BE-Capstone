<?php

namespace App\Console\Commands;

use App\Models\EventRegistration;
use App\Models\Order;
use App\Services\ExpiryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpirePendingTransactions extends Command
{
    protected $signature = 'transactions:expire';
    protected $description = 'Kadaluarsakan pendaftaran dan pesanan yang lewat batas bayar';

    public function handle(ExpiryService $expiry): int
    {
        $regs = 0;
        $orders = 0;

        EventRegistration::where('status', 'menunggu_bayar')
            ->where('expired_at', '<', now())
            ->pluck('id')
            ->each(function ($id) use ($expiry, &$regs) {
                DB::transaction(function () use ($id, $expiry, &$regs) {
                    $r = EventRegistration::lockForUpdate()->find($id);
                    if ($r && $r->status === 'menunggu_bayar') {
                        $expiry->expireRegistration($r);
                        $regs++;
                    }
                });
            });

        Order::where('status', 'menunggu_bayar')
            ->where('expired_at', '<', now())
            ->pluck('id')
            ->each(function ($id) use ($expiry, &$orders) {
                DB::transaction(function () use ($id, $expiry, &$orders) {
                    $o = Order::lockForUpdate()->find($id);
                    if ($o && $o->status === 'menunggu_bayar') {
                        $expiry->expireOrder($o);
                        $orders++;
                    }
                });
            });

        $this->info("Kadaluarsa: {$regs} pendaftaran, {$orders} pesanan.");

        return self::SUCCESS;
    }
}