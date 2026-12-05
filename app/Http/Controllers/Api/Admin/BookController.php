<?php

namespace App\Http\Controllers\Api\Admin;

use App\Helpers\SlugHelper;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BookRequest;
use App\Models\Book;
use App\Models\CartItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class BookController extends Controller
{
    public function index(Request $request)
    {
        $book = Book::when($request->q, fn($q, $s) => $q->where(function ($w) use ($s) {
            $w->where('judul', 'like', "%{$s}%")->orWhere('penulis', 'like', "%{$s}%");
        }))
            ->latest()
            ->paginate(15);

        if ($book->isEmpty()) {
            return $this->failed('Buku tidak ditemukan.', 404);
        }

        return $this->success('Buku ditemukan.', [
            'books' => $book->items(),
            'meta'  => [
                'current_page' => $book->currentPage(),
                'last_page'    => $book->lastPage(),
                'per_page'     => $book->perPage(),
                'total'        => $book->total(),
            ],
        ], 201);
    }

    public function store(BookRequest $request)
    {
        $data = $request->validated();

        $data['slug'] = SlugHelper::unique(Book::class, $data['judul'], 'buku', true);

        if ($request->hasFile('cover')) {
            $data['cover'] = $request->file('cover')->store('covers', 'public');
        }

        $book = Book::create($data);

        return $this->success('Buku berhasil ditambahkan.', ['book' => $book], 201);
    }

    public function show(Book $book)
    {
        return $this->success('Buku ditemukan.', ['book' => $book]);
    }

    // Upload cover: kirim POST + field _method=PUT
    // Upload cover: kirim POST + field _method=PUT
    public function update(BookRequest $request, Book $book)
    {
        $data = $request->validated();

        if (isset($data['judul']) && $data['judul'] !== $book->judul) {
            $data['slug'] = SlugHelper::unique(Book::class, $data['judul'], 'buku', true);
        }

        if ($request->hasFile('cover')) {
            if ($book->cover) {
                Storage::disk('public')->delete($book->cover);
            }
            $data['cover'] = $request->file('cover')->store('covers', 'public');
        }

        $book->forceFill($data)->save();

        return $this->success('Buku berhasil diperbarui.', ['book' => $book->fresh()]);
    }

    // Soft delete: riwayat order_items tetap aman
    public function destroy(Book $book)
    {
        CartItem::where('book_id', $book->id)->delete();
        $book->delete();

        return $this->success('Buku dihapus.');
    }
}
