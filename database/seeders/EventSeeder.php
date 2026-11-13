<?php

namespace Database\Seeders;

use App\Models\Event;
use Illuminate\Database\Seeder;

class EventSeeder extends Seeder
{
    public function run(): void
    {
        $event = Event::where('slug', 'olimpiade-matematika-2026')->first() ?? new Event;

        $event->forceFill([
            'slug'                => 'olimpiade-matematika-2026',
            'judul'               => 'Olimpiade Matematika 2026',
            'deskripsi'           => 'Olimpiade matematika tingkat SD sampai SMA.',
            'harga'               => 50000,
            'pendaftaran_mulai'   => now()->subDay(),
            'pendaftaran_selesai' => now()->addMonth(),
            'tanggal_event'       => now()->addMonths(2),
            'lokasi'              => 'Surabaya',
            'status'              => 'buka',
        ])->save();

        foreach (['Matematika', 'IPA', 'Bahasa Inggris'] as $nama) {
            $event->subjects()->firstOrCreate(['nama' => $nama]);
        }
    }
}