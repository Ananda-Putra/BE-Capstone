<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Payment;
use App\Models\User;
use App\Services\MidtransService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_snap_reuses_pending_token_and_assigns_unique_ids_even_after_rollback(): void
    {
        /** @var User $user */
        $user = User::factory()->createOne();
        $event = Event::create([
            'judul' => 'Test', 'slug' => 'test', 'deskripsi' => 'Test', 'harga' => 50000,
            'pendaftaran_mulai' => now(), 'pendaftaran_selesai' => now()->addDay(),
            'tanggal_event' => now()->addWeek(), 'lokasi' => 'Test',
        ]);
        $reg = EventRegistration::create([
            'kode' => 'REG-001', 'user_id' => $user->id, 'event_id' => $event->id,
            'nama_lengkap' => 'Ana', 'nama_orang_tua' => 'Ani', 'asal_sekolah' => 'SD 1',
            'jenjang' => 'SD', 'no_whatsapp' => '6281234567890', 'expired_at' => now()->addHour(),
        ]);
        $this->actingAs($user, 'sanctum');
        $path = "/api/registrations/{$reg->id}";
        $ids = [];
        $midtrans = $this->mock(MidtransService::class);
        $midtrans->shouldReceive('snapToken')->twice()->andReturnUsing(function ($params) use (&$ids) {
            $ids[] = $params['transaction_details']['order_id'];
            if (count($ids) === 1) {
                throw new \RuntimeException('Simulated Snap failure');
            }

            return 'test-token';
        });

        $this->postJson("$path/pay")->assertServerError();
        $this->assertDatabaseCount('payments', 0);
        $this->postJson("$path/pay")->assertOk()->assertJsonPath('data.snap_token', 'test-token');
        $this->assertNotSame($ids[0], $ids[1]);
        $this->assertStringStartsWith('REG-001-', $ids[1]);
        $this->assertLessThanOrEqual(50, strlen($ids[1]));
        $this->postJson("$path/pay")->assertOk()->assertJsonPath('data.midtrans_order_id', $ids[1]);
        $this->assertSame($ids[1], Payment::sole()->midtrans_order_id);

        $midtrans->shouldReceive('validSignature')->once()->andReturnTrue();
        $this->postJson('/api/midtrans/notification', [
            'order_id' => $ids[1], 'gross_amount' => 50000, 'transaction_status' => 'settlement',
        ])->assertSuccessful();
        $this->assertSame('lunas', $reg->fresh()->status);
        $this->postJson("$path/pay")->assertStatus(422);
    }
}
