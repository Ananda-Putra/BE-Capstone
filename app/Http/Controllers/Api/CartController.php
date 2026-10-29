<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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

        return response()->json([
            'items' => $items,
            'total' => $items->sum('subtotal'), // dihitung saat tampil, tidak disimpan
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'book_id' => ['required', 'integer'],
            'qty'     => ['required', 'integer', 'min:1'],
        ]);

        $book = Book::where('is_active', true)->findOrFail($data['book_id']);

        $item = CartItem::firstOrNew(['user_id' => $request->user()->id, 'book_id' => $book->id]);
        $qty  = ($item->exists ? $item->qty : 0) + $data['qty'];

        if ($qty > $book->stok) {
            return response()->json(['message' => "Stok tidak cukup (sisa {$book->stok})."], 422);
        }

        $item->qty = $qty;
        $item->save();

        return response()->json($item, 201);
    }

    public function update(Request $request, CartItem $cartItem)
    {
        abort_unless($cartItem->user_id === $request->user()->id, 403);

        $data = $request->validate(['qty' => ['required', 'integer', 'min:1']]);

        $book = Book::where('is_active', true)->findOrFail($cartItem->book_id);

        if ($data['qty'] > $book->stok) {
            return response()->json(['message' => "Stok tidak cukup (sisa {$book->stok})."], 422);
        }

        $cartItem->update(['qty' => $data['qty']]);

        return $cartItem;
    }

    public function destroy(Request $request, CartItem $cartItem)
    {
        abort_unless($cartItem->user_id === $request->user()->id, 403);

        $cartItem->delete();

        return response()->json(['message' => 'Item dihapus dari keranjang.']);
    }
}