<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GalleryRequest;
use App\Models\Gallery;
use Illuminate\Support\Facades\Storage;

class GalleryController extends Controller
{
    public function index()
    {
        $galleries = Gallery::orderBy('urutan')
            ->latest()
            ->get()
            ->map(fn ($g) => array_merge($g->toArray(), [
                'gambar_url' => $g->gambar ? asset('storage/' . $g->gambar) : null,
            ]));

        if ($galleries->isEmpty()) {
            return $this->failed('Galeri tidak ditemukan.', 404);
        }

        return $this->success('Galeri ditemukan.', ['galleries' => $galleries]);
    }

    public function store(GalleryRequest $request)
    {
        $data = $request->validated();

        $path = $request->file('gambar')->store('galleries', 'public');

        $gallery = Gallery::create([
            'judul'     => $data['judul'] ?? null,
            'gambar'    => $path,
            'urutan'    => $data['urutan'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return $this->success('Foto galeri berhasil ditambahkan.', [
            'gallery' => array_merge($gallery->toArray(), [
                'gambar_url' => asset('storage/' . $gallery->gambar),
            ]),
        ], 201);
    }

    public function destroy(Gallery $gallery)
    {
        if ($gallery->gambar) {
            Storage::disk('public')->delete($gallery->gambar);
        }

        $gallery->delete();

        return $this->success('Foto galeri berhasil dihapus.');
    }
}
