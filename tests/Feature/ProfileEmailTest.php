<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ProfileEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_changes_require_approval_from_the_old_address_only_for_email(): void
    {
        Mail::fake();
        /** @var User $user */
        $user = User::factory()->createOne(['email' => 'old@example.com']);
        $this->actingAs($user, 'sanctum');
        $this->putJson('/api/me', ['name' => 'Ani Putri', 'phone' => '0812345678'])->assertOk();
        $this->putJson('/api/me', ['name' => 'Ani1', 'phone' => '+123'])
            ->assertJsonValidationErrors(['name', 'phone']);
        $change = ['email' => 'new@example.com'];
        $this->putJson('/api/me', $change + ['name' => 'Ani1'])
            ->assertJsonValidationErrors('name')->assertJsonMissingValidationErrors('otp');
        $this->putJson('/api/me', $change)->assertJsonValidationErrors('otp');
        $this->postJson('/api/me/email-otp', $change)->assertOk()->assertJsonPath('status', 'success');
        $this->postJson('/api/me/email-otp', $change)->assertStatus(429)
            ->assertJsonPath('status', 'failed')->assertJsonStructure(['message', 'data' => ['retry_after']]);
        Mail::assertSent(OtpMail::class, 1);
        $mail = Mail::sent(OtpMail::class)->sole();
        $this->assertTrue($mail->hasTo('old@example.com'));
        $this->assertFalse($mail->hasTo('new@example.com'));
        $mail->assertSeeInHtml('new@example.com');
        $this->putJson('/api/me', ['email' => 'other@example.com', 'otp' => $mail->otp])
            ->assertJsonValidationErrors('otp');
        $this->assertSame('old@example.com', $user->fresh()->email);
        $this->putJson('/api/me', $change + ['otp' => $mail->otp])
            ->assertOk()->assertJsonPath('data.user.email', 'new@example.com');
        $this->assertNull($user->fresh()->email_verified_at);
        $this->putJson('/api/me', ['email' => 'old@example.com', 'otp' => $mail->otp])
            ->assertJsonValidationErrors('otp');
    }

    public function test_otp_expires_and_five_wrong_attempts_invalidate_the_code(): void
    {
        Mail::fake();
        /** @var User $user */
        $user = User::factory()->createOne();
        $this->actingAs($user, 'sanctum');
        $change = ['email' => 'new@example.com'];
        $this->postJson('/api/me/email-otp', $change)->assertOk();
        $otp = Mail::sent(OtpMail::class)->sole()->otp;
        $wrong = $otp === '000000' ? '000001' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->putJson('/api/me', $change + ['otp' => $wrong])->assertJsonValidationErrors('otp');
        }
        $this->putJson('/api/me', $change + ['otp' => $otp])->assertJsonValidationErrors('otp');
        $this->travel(61)->seconds();
        $this->postJson('/api/me/email-otp', $change)->assertOk();
        $otp = Mail::sent(OtpMail::class)->last()->otp;
        $this->travel(6)->minutes();
        $this->putJson('/api/me', $change + ['otp' => $otp])->assertJsonValidationErrors('otp');
        $this->assertSame($user->email, $user->fresh()->email);
    }
}
