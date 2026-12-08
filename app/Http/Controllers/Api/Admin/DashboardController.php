<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $pesertaPerEvent = Event::withCount(['registrations as peserta_lunas' => fn ($q) => $q->where('status', 'lunas')])
            ->orderByDesc('peserta_lunas')
            ->get(['id', 'judul'])
            ->map(fn ($e) => ['label' => $e->judul, 'nilai' => $e->peserta_lunas]);

        $pembelianBuku = OrderItem::select('books.judul as label', DB::raw('SUM(order_items.qty) as nilai'))
            ->join('books', 'books.id', '=', 'order_items.book_id')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.status', ['dibayar', 'dikirim', 'selesai'])
            ->groupBy('books.id', 'books.judul')
            ->orderByDesc('nilai')
            ->get();

        return $this->success('Data dashboard ditemukan.', [
            'total_user'            => User::where('role', 'user')->count(),
            'total_event'           => Event::count(),
            'pendaftar_lunas'       => EventRegistration::where('status', 'lunas')->count(),
            'pesanan_perlu_dikirim' => Order::where('status', 'dibayar')->count(),
            'pendapatan_event'      => (int) Payment::whereNotNull('registration_id')->whereNotNull('paid_at')->sum('gross_amount'),
            'pendapatan_buku'       => (int) Payment::whereNotNull('order_id')->whereNotNull('paid_at')->sum('gross_amount'),
            'peserta_per_event'     => $pesertaPerEvent,
            'pembelian_buku'        => $pembelianBuku,
        ]);
    }
}
    