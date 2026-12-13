<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GalleryRequest;
use App\Models\Gallery;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

        return $this->success('Galeri ditemukan.', ['galleries' => $galleries]);
    }

    public function store(GalleryRequest $request)
    {
        $data = $request->validated();

        $path = $request->file('gambar')->store('galleries', 'public');

        try {
            // Gunakan kunci yang sama saat menambah dan menghapus foto, termasuk saat tabel kosong.
            $gallery = Cache::lock('gallery-order', 30)->block(5, function () use ($data, $path) {
                return Gallery::create([
                    'judul'     => $data['judul'] ?? null,
                    'gambar'    => $path,
                    'urutan'    => (int) Gallery::max('urutan') + 1,
                    'is_active' => $data['is_active'] ?? true,
                ]);
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($path);
            throw $e;
        }

        return $this->success('Foto galeri berhasil ditambahkan.', [
            'gallery' => array_merge($gallery->toArray(), [
                'gambar_url' => asset('storage/' . $gallery->gambar),
            ]),
        ], 201);
    }

    public function destroy(Gallery $gallery)
    {
        Cache::lock('gallery-order', 30)->block(5, function () use ($gallery) {
            DB::transaction(function () use ($gallery) {
                $current = Gallery::findOrFail($gallery->id);
                $current->delete();
                Gallery::where('urutan', '>', $current->urutan)->decrement('urutan');
            });
        });

        if ($gallery->gambar) {
            Storage::disk('public')->delete($gallery->gambar);
        }

        return $this->success('Foto galeri berhasil dihapus.');
    }
}
