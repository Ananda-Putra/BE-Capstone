<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\CartItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BookController extends Controller
{
    public function index(Request $request)
    {
        return Book::when($request->q, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->where('judul', 'like', "%{$s}%")->orWhere('penulis', 'like', "%{$s}%");
            }))
            ->latest()
            ->paginate(15);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules(false));

        $data['slug'] = $this->uniqueSlug($data['judul']);

        if ($request->hasFile('cover')) {
            $data['cover'] = $request->file('cover')->store('covers', 'public');
        }

        return response()->json(Book::forceCreate($data), 201);
    }

    public function show(Book $book)
    {
        return $book;
    }

    // Upload cover: kirim POST + field _method=PUT
    public function update(Request $request, Book $book)
    {
        $data = $request->validate($this->rules(true));

        if ($request->hasFile('cover')) {
            if ($book->cover) {
                Storage::disk('public')->delete($book->cover);
            }
            $data['cover'] = $request->file('cover')->store('covers', 'public');
        }

        $book->forceFill($data)->save();

        return $book->fresh();
    }

    // Soft delete: riwayat order_items tetap aman
    public function destroy(Book $book)
    {
        CartItem::where('book_id', $book->id)->delete();
        $book->delete();

        return response()->json(['message' => 'Buku dihapus.']);
    }

    private function rules(bool $update): array
    {
        $r = $update ? 'sometimes' : 'required';

        return [
            'judul'     => [$r, 'string', 'max:255'],
            'penulis'   => [$r, 'string', 'max:255'],
            'deskripsi' => [$r, 'string'],
            'cover'     => ['nullable', 'image', 'max:2048'],
            'harga'     => [$r, 'integer', 'min:0'],
            'stok'      => [$r, 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    private function uniqueSlug(string $judul): string
    {
        $base = Str::slug($judul) ?: 'buku';
        $slug = $base;
        $i = 2;

        while (Book::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }
}
