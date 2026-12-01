<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $orders = Order::with('user:id,name,email')
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->q, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->where('kode', 'like', "%{$s}%")->orWhere('penerima', 'like', "%{$s}%");
            }))
            ->latest()
            ->paginate(20);

        if ($orders->isEmpty()) {
            return $this->failed('Pesanan tidak ditemukan.', 404);
        }

        return $this->success('Pesanan ditemukan.', [
            'orders' => $orders->items(),
            'meta'   => [
                'current_page' => $orders->currentPage(),
                'last_page'    => $orders->lastPage(),
                'per_page'     => $orders->perPage(),
                'total'        => $orders->total(),
            ],
        ]);
    }

    public function show(Order $order)
    {
        $order->load(['items.book', 'user:id,name,email,phone']);

        return $this->success('Pesanan ditemukan.', ['order' => $order]);
    }

    // dibayar -> dikirim
    public function ship(Order $order)
    {
        if ($order->status !== 'dibayar') {
            return $this->failed('Hanya pesanan berstatus "dibayar" yang bisa dikirim.');
        }

        $order->forceFill(['status' => 'dikirim'])->save();

        return $this->success('Pesanan berhasil dikirim.', ['order' => $order]);
    }
}
