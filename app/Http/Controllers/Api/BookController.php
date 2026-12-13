<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class BookController extends Controller
{
    public function index(Request $request)
    {
        $books = Book::where('is_active', true)
            ->when($request->q, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->where('judul', 'like', "%{$s}%")->orWhere('penulis', 'like', "%{$s}%");
            }))
            ->latest()
            ->paginate(12)
            ->through(fn ($b) => $this->payload($b));

        return $this->success('Daftar buku ditemukan.', [
            'books' => $books->items(),
            'meta' => Arr::except($books->toArray(), 'data'),
        ]);
    }

    public function show(Book $book)
    {
        if (! $book->is_active) {
            return $this->failed('Buku tidak ditemukan.', 404);
        }

        return $this->success('Buku ditemukan.', ['book' => $this->payload($book)]);
    }

    private function payload(Book $b): array
    {
        return array_merge($b->makeHidden(['deleted_at'])->toArray(), [
            'cover_url' => $b->cover ? asset('storage/' . $b->cover) : null,
        ]);
    }
}
