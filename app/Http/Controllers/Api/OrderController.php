<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\Book;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    // Checkout: keranjang -> orders + order_items, stok dikurangi, keranjang dikosongkan
    public function store(Request $request)
    {
        $data = $request->validate(['address_id' => ['required', 'integer']]);

        $user    = $request->user();
        $address = Address::where('user_id', $user->id)->findOrFail($data['address_id']);

        return DB::transaction(function () use ($user, $address) {
            $cart = CartItem::where('user_id', $user->id)->get();

            if ($cart->isEmpty()) {
                return response()->json(['message' => 'Keranjang kosong.'], 422);
            }

            $books = Book::whereIn('id', $cart->pluck('book_id'))->lockForUpdate()->get()->keyBy('id');

            $total = 0;
            $lines = [];

            foreach ($cart as $c) {
                $b = $books->get($c->book_id);

                if (! $b || ! $b->is_active) {
                    return response()->json(['message' => 'Ada buku yang sudah tidak tersedia.'], 422);
                }
                if ($b->stok < $c->qty) {
                    return response()->json(['message' => "Stok \"{$b->judul}\" tidak cukup (sisa {$b->stok})."], 422);
                }

                $sub = $b->harga * $c->qty;
                $total += $sub;
                $lines[] = [
                    'book_id'      => $b->id,
                    'qty'          => $c->qty,
                    'harga_satuan' => $b->harga,
                    'subtotal'     => $sub,
                ];
            }

            $order = (new Order)->forceFill([
                'kode'           => 'TMP-' . Str::random(12),
                'user_id'        => $user->id,
                'address_id'     => $address->id,
                'penerima'       => $address->penerima,
                'no_hp'          => $address->no_hp,
                'alamat_lengkap' => "{$address->alamat_lengkap}, {$address->kecamatan}, {$address->kota}, {$address->provinsi} {$address->kode_pos}",
                'total_harga'    => $total,
                'status'         => 'menunggu_bayar',
                'expired_at'     => now()->addHours(2),
            ]);
            $order->save();

            $order->forceFill(['kode' => 'ODR-' . str_pad($order->id, 3, '0', STR_PAD_LEFT)])->save();

            OrderItem::insert(array_map(fn ($l) => $l + ['order_id' => $order->id], $lines));

            foreach ($lines as $l) {
                $books[$l['book_id']]->decrement('stok', $l['qty']);
            }

            CartItem::where('user_id', $user->id)->delete();

            return response()->json($order->load('items.book'), 201);
        });
    }

    // Riwayat Pemesanan
    public function index(Request $request)
    {
        return Order::with('items.book')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(10);
    }

    public function show(Request $request, Order $order)
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        return $order->load('items.book');
    }

    public function cancel(Request $request, Order $order, PaymentService $payments)
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        $done = DB::transaction(function () use ($order) {
            $o = Order::with('items')->lockForUpdate()->find($order->id);

            if ($o->status !== 'menunggu_bayar') {
                return false;
            }

            foreach ($o->items as $it) {
                Book::withTrashed()->whereKey($it->book_id)->increment('stok', $it->qty);
            }
            $o->forceFill(['status' => 'batal'])->save();

            return true;
        });

        if (! $done) {
            return response()->json(['message' => 'Pesanan tidak bisa dibatalkan.'], 422);
        }

        $payments->cancelPending($order);

        return $order->fresh()->load('items.book');
    }

    // User konfirmasi pesanan sudah diterima
    public function complete(Request $request, Order $order)
    {
        abort_unless($order->user_id === $request->user()->id, 403);

        if ($order->status !== 'dikirim') {
            return response()->json(['message' => 'Pesanan belum dikirim.'], 422);
        }

        $order->forceFill(['status' => 'selesai'])->save();

        return $order;
    }
}
