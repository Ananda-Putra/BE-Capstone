<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Gallery;

class GalleryController extends Controller
{
    public function index()
    {
        $galleries = Gallery::where('is_active', true)
            ->orderBy('urutan')
            ->latest()
            ->get()
            ->map(fn ($g) => [
                'id'         => $g->id,
                'judul'      => $g->judul,
                'gambar_url' => $g->gambar ? asset('storage/' . $g->gambar) : null,
                'urutan'     => $g->urutan,
            ]);

        return $this->success('Galeri ditemukan.', ['galleries' => $galleries]);
    }
}
