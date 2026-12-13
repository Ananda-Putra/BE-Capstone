<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\OrderRequest;
use App\Models\Address;
use App\Models\Book;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class OrderController extends Controller
{
    public function store(OrderRequest $request)
    {
        $user = $request->user();

        $data = $request->validated();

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

        return $this->success('Pesanan berhasil dibuat.', ['order' => $order->load('items.book')], 201);
    }

    // Riwayat Pemesanan
    public function index(Request $request)
    {
        $orders = Order::with('items.book')
            ->where('user_id', $request->user()->id)
            ->latest()
            ->paginate(10);

        return $this->success('Riwayat pesanan ditemukan.', [
            'orders' => $orders->items(),
            'meta' => Arr::except($orders->toArray(), 'data'),
        ]);
    }

    public function show(Request $request, Order $order)
    {
        if ($order->user_id !== $request->user()->id) {
            return $this->failed('Akses ditolak.', 403);
        }

        return $this->success('Pesanan ditemukan.', ['order' => $order->load('items.book')]);
    }

    public function cancel(Request $request, Order $order, PaymentService $payments)
    {
        if ($order->user_id !== $request->user()->id) {
            return $this->failed('Akses ditolak.', 403);
        }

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
            return $this->failed('Pesanan tidak bisa dibatalkan.');
        }

        $payments->cancelPending($order);

        return $this->success('Pesanan berhasil dibatalkan.', ['order' => $order->fresh()->load('items.book')]);
    }

    // User konfirmasi pesanan sudah diterima
    public function complete(Request $request, Order $order)
    {
        if ($order->user_id !== $request->user()->id) {
            return $this->failed('Akses ditolak.', 403);
        }

        if ($order->status !== 'dikirim') {
            return $this->failed('Pesanan belum dikirim.');
        }

        $order->forceFill(['status' => 'selesai'])->save();

        return $this->success('Pesanan selesai.', ['order' => $order]);
    }
}
