<?php

namespace Database\Seeders;

use App\Models\Book;
use Illuminate\Database\Seeder;

class BookSeeder extends Seeder
{
    public function run(): void
    {
        $books = [
            ['Buku Latihan Matematika', 'buku-latihan-matematika', 75000, 50],
            ['Kumpulan Soal Olimpiade', 'kumpulan-soal-olimpiade', 90000, 30],
        ];

        foreach ($books as [$judul, $slug, $harga, $stok]) {
            Book::updateOrCreate(['slug' => $slug], [
                'judul'     => $judul,
                'penulis'   => 'Tim Yayasan',
                'deskripsi' => 'Deskripsi ' . $judul,
                'harga'     => $harga,
                'stok'      => $stok,
                'is_active' => true,
            ]);
        }
    }
}