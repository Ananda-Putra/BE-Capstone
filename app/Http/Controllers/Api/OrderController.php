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
    public function store(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'address_id'      => ['required', 'integer'],
            'book_id'         => ['required_without:cart_item_ids', 'integer', 'exists:books,id'],
            'qty'             => ['required_with:book_id', 'integer', 'min:1'],
            'cart_item_ids'   => ['required_without:book_id', 'array', 'min:1'],
            'cart_item_ids.*' => ['integer'],
        ]);

        $address = Address::where('user_id', $user->id)->findOrFail($data['address_id']);

        $order = DB::transaction(function () use ($user, $address, $data) {
            $checkoutLines = [];

            if (! empty($data['book_id'])) {
                // ALUR 1: BELI LANGSUNG (tanpa keranjang)
                $book = Book::whereKey($data['book_id'])->lockForUpdate()->firstOrFail();

                if ($book->stok < $data['qty']) {
                    abort(422, "Stok buku {$book->judul} tidak mencukupi.");
                }

                $checkoutLines[] = [
                    'book' => $book,
                    'qty'  => (int) $data['qty'],
                ];
            } else {
                // ALUR 2: CHECKOUT BARANG TERPILIH DARI KERANJANG
                $cartItems = CartItem::where('user_id', $user->id)
                    ->whereIn('id', $data['cart_item_ids'])
                    ->get();

                if ($cartItems->isEmpty()) {
                    abort(422, 'Pilih minimal 1 buku di keranjang untuk checkout.');
                }

                foreach ($cartItems as $item) {
                    $book = Book::whereKey($item->book_id)->lockForUpdate()->firstOrFail();

                    if ($book->stok < $item->qty) {
                        abort(422, "Stok buku {$book->judul} tidak mencukupi.");
                    }

                    $checkoutLines[] = [
                        'book' => $book,
                        'qty'  => (int) $item->qty,
                    ];
                }

                // Hapus HANYA item yang di-checkout, sisakan item lain di keranjang
                CartItem::where('user_id', $user->id)
                    ->whereIn('id', $data['cart_item_ids'])
                    ->delete();
            }

            $totalHarga = collect($checkoutLines)->sum(
                fn ($line) => $line['book']->harga * $line['qty']
            );

            $alamatLengkap = collect([
                $address->alamat_lengkap,
                $address->kecamatan,
                $address->kota,
                trim(($address->provinsi ?? '') . ' ' . ($address->kode_pos ?? '')),
            ])->filter()->implode(', ');

            $kode = 'ORD-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));

            $order = Order::create([
                'kode'           => $kode,
                'user_id'        => $user->id,
                'address_id'     => $address->id,
                'penerima'       => $address->penerima,
                'no_hp'          => $address->no_hp,
                'alamat_lengkap' => $alamatLengkap,
                'total_harga'    => $totalHarga,
                'status'         => 'menunggu_bayar',
                'expired_at'     => now()->addHours(24),
            ]);

            foreach ($checkoutLines as $line) {
                OrderItem::create([
                    'order_id'     => $order->id,
                    'book_id'      => $line['book']->id,
                    'qty'          => $line['qty'],
                    'harga_satuan' => $line['book']->harga,
                    'subtotal'     => $line['book']->harga * $line['qty'],
                ]);

                $line['book']->decrement('stok', $line['qty']);
            }

            return $order;
        });

        return response()->json([
            'message' => 'Pesanan berhasil dibuat.',
            'order'   => $order->load('items.book'),
        ], 201);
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
