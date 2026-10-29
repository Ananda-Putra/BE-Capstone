<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use Illuminate\Http\Request;

class BookController extends Controller
{
    public function index(Request $request)
    {
        return Book::where('is_active', true)
            ->when($request->q, fn ($q, $s) => $q->where(function ($w) use ($s) {
                $w->where('judul', 'like', "%{$s}%")->orWhere('penulis', 'like', "%{$s}%");
            }))
            ->latest()
            ->paginate(12)
            ->through(fn ($b) => $this->payload($b));
    }

    public function show(Book $book)
    {
        abort_unless($book->is_active, 404);

        return $this->payload($book);
    }

    private function payload(Book $b): array
    {
        return array_merge($b->makeHidden(['deleted_at'])->toArray(), [
            'cover_url' => $b->cover ? asset('storage/' . $b->cover) : null,
        ]);
    }
}