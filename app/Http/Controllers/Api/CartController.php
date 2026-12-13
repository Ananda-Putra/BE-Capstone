<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CartRequest;
use App\Models\Book;
use App\Models\CartItem;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function index(Request $request)
    {
        $items = CartItem::with('book')
            ->where('user_id', $request->user()->id)
            ->whereHas('book', fn ($q) => $q->where('is_active', true))
            ->get()
            ->map(fn ($i) => [
                'id'        => $i->id,
                'book_id'   => $i->book_id,
                'judul'     => $i->book->judul,
                'slug'      => $i->book->slug,
                'cover_url' => $i->book->cover ? asset('storage/' . $i->book->cover) : null,
                'harga'     => $i->book->harga,
                'stok'      => $i->book->stok,
                'qty'       => $i->qty,
                'subtotal'  => $i->book->harga * $i->qty,
            ]);

        return $this->success('Keranjang ditemukan.', [
            'items' => $items,
            'total' => $items->sum('subtotal'), // dihitung saat tampil, tidak disimpan
        ]);
    }

    public function store(CartRequest $request)
    {
        $data = $request->validated();

        $book = Book::where('is_active', true)->findOrFail($data['book_id']);

        $item = CartItem::firstOrNew(['user_id' => $request->user()->id, 'book_id' => $book->id]);
        $qty  = ($item->exists ? $item->qty : 0) + $data['qty'];

        if ($qty > $book->stok) {
            return $this->failed("Stok tidak cukup (sisa {$book->stok}).");
        }

        $item->qty = $qty;
        $item->save();

        return $this->success('Buku ditambahkan ke keranjang.', ['item' => $item], 201);
    }

    public function update(CartRequest $request, CartItem $cartItem)
    {
        $data = $request->validated();

        $book = Book::where('is_active', true)->findOrFail($cartItem->book_id);

        if ($data['qty'] > $book->stok) {
            return $this->failed("Stok tidak cukup (sisa {$book->stok}).");
        }

        $cartItem->update(['qty' => $data['qty']]);

        return $this->success('Jumlah buku diperbarui.', ['item' => $cartItem]);
    }

    public function destroy(CartRequest $request, CartItem $cartItem)
    {
        $cartItem->delete();

        return $this->success('Item dihapus dari keranjang.');
    }
}
