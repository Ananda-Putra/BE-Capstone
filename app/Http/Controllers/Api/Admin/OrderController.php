<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    // Filter: ?status=dibayar&q=kode/penerima
    public function index(Request $request)
    {
        return Order::with('user:id,name,email')
            ->when($request->status, fn ($q, $s) => $q->where('status', $s))
            ->when($request->q, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->where('kode', 'like', "%{$s}%")->orWhere('penerima', 'like', "%{$s}%");
            }))
            ->latest()
            ->paginate(20);
    }

    public function show(Order $order)
    {
        return $order->load(['items.book', 'user:id,name,email,phone']);
    }

    // dibayar -> dikirim
    public function ship(Order $order)
    {
        if ($order->status !== 'dibayar') {
            return response()->json(['message' => 'Hanya pesanan berstatus "dibayar" yang bisa dikirim.'], 422);
        }

        $order->forceFill(['status' => 'dikirim'])->save();

        return $order;
    }
}
