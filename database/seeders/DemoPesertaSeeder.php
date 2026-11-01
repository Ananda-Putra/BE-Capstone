<?php

namespace Database\Seeders;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoPesertaSeeder extends Seeder
{
    public function run(): void
    {
        $event   = Event::where('slug', 'olimpiade-sains-2026')->firstOrFail();
        $subject = $event->subjects()->where('nama', 'Matematika')->firstOrFail();

        foreach (range(1, 5) as $i) {
            $user = User::firstOrNew(['email' => "peserta{$i}@test.com"]);
            $user->forceFill([
                'name'              => "Peserta {$i}",
                'password'          => Hash::make('password123'),
                'role'              => 'user',
                'email_verified_at' => now(),
            ])->save();

            $reg = EventRegistration::firstOrNew(['user_id' => $user->id, 'event_id' => $event->id]);
            $reg->forceFill([
                'kode'           => 'DEMO-' . str_pad($i, 3, '0', STR_PAD_LEFT),
                'subject_id'     => $subject->id,
                'nama_lengkap'   => "Peserta {$i}",
                'asal_sekolah'   => "SMP Negeri {$i}",
                'nama_orang_tua' => "Orang Tua {$i}",
                'jenjang'        => 'SMP',
                'no_whatsapp'    => '62812345678' . str_pad($i, 2, '0', STR_PAD_LEFT),
                'status'         => 'lunas',
                'expired_at'     => now()->addHours(2),
                'paid_at'        => now()->subMinutes(60 - $i), // peserta 1 bayar paling awal
            ])->save();
        }
    }
}
