<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiResponseTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_books_keep_their_slugs_and_pagination(): void
    {
        $this->getJson('/api/books')->assertOk()->assertJsonPath('data.books', []);
        $book = $this->createBook();

        $this->getJson('/api/books')->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonStructure(['message'])
            ->assertJsonPath('data.books.0.slug', $book->slug)
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.meta.per_page', 12);
        $this->getJson("/api/books/{$book->slug}")->assertOk()
            ->assertJsonPath('data.book.id', $book->id);

        $book->update(['is_active' => false]);
        $this->getJson("/api/books/{$book->slug}")->assertNotFound()->assertJsonPath('status', 'failed');
        $this->getJson('/api/books/missing')->assertNotFound()->assertJsonPath('status', 'failed');
    }

    public function test_non_admin_errors_keep_http_codes_and_validation_details(): void
    {
        $this->getJson('/api/me')->assertUnauthorized()->assertJsonPath('status', 'failed');
        $this->postJson('/api/login', [])->assertUnprocessable()
            ->assertJsonPath('status', 'failed')->assertJsonStructure(['message'])
            ->assertJsonValidationErrors(['email', 'password']);
        $this->postJson('/api/forgot-password/send-otp', ['email' => 'unknown@example.com'])
            ->assertUnprocessable()->assertJsonPath('status', 'failed')
            ->assertJsonPath('errors.email.0', 'Email tidak terdaftar pada akun mana pun.');
        $this->getJson('/api/juara?event_id=abc')->assertUnprocessable()
            ->assertJsonPath('status', 'failed')->assertJsonValidationErrors('event_id');
    }

    public function test_ownership_is_checked_before_validation_and_insufficient_stock_aborts_checkout(): void
    {
        $this->actingAs(User::factory()->createOne(), 'sanctum');
        $book = $this->createBook();
        $address = $this->postJson('/api/addresses', [
            'label' => 'Rumah', 'penerima' => 'Ani Putri', 'no_hp' => '08123456789',
            'provinsi' => 'Jawa Barat', 'kota' => 'Bandung', 'kecamatan' => 'Coblong',
            'kode_pos' => '40132', 'alamat_lengkap' => 'Jalan Dago 1',
        ])->assertCreated()->assertJsonPath('status', 'success')
            ->assertJsonPath('data.address.is_default', true)->json('data.address.id');
        $item = $this->postJson('/api/cart', ['book_id' => $book->id, 'qty' => 1])
            ->assertCreated()->json('data.item.id');
        $this->patchJson("/api/cart/$item", ['qty' => 2])->assertOk()->assertJsonPath('data.item.qty', 2);
        $this->postJson('/api/checkout', ['address_id' => $address, 'book_id' => $book->id, 'qty' => 3])
            ->assertUnprocessable()->assertJsonPath('status', 'failed')
            ->assertJsonPath('message', "Stok buku {$book->judul} tidak mencukupi.");
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(2, $book->fresh()->stok);

        $this->actingAs(User::factory()->createOne(), 'sanctum');
        $this->patchJson("/api/addresses/$address", [])->assertForbidden()->assertJsonPath('status', 'failed');
        $this->patchJson("/api/cart/$item", [])->assertForbidden()->assertJsonPath('status', 'failed');
    }

    public function test_registration_validates_subject_for_the_bound_event_and_keeps_pending_conflicts(): void
    {
        $this->actingAs(User::factory()->createOne(), 'sanctum');
        $event = Event::create([
            'judul' => 'Uji', 'slug' => 'uji', 'deskripsi' => 'Uji', 'harga' => 10000,
            'pendaftaran_mulai' => now()->subDay(), 'pendaftaran_selesai' => now()->addDay(),
            'tanggal_event' => now()->addWeek(), 'lokasi' => 'Bandung', 'status' => 'buka',
        ]);
        $subject = $event->subjects()->create(['nama' => 'IPA']);
        $other = Event::create(['slug' => 'lain'] + $event->getAttributes());
        $wrong = $other->subjects()->create(['nama' => 'IPA']);
        $form = [
            'nama_lengkap' => 'Ana', 'nama_orang_tua' => 'Ani', 'asal_sekolah' => 'SD 1',
            'jenjang' => 'SD', 'no_whatsapp' => '6281234567890',
        ];
        $url = "/api/events/{$event->slug}/register";
        $this->postJson($url, $form + ['subject_id' => $wrong->id])->assertUnprocessable()
            ->assertJsonPath('errors.subject_id.0', 'Mata pelajaran tidak valid untuk event ini.');
        $form['subject_id'] = $subject->id;
        $id = $this->postJson($url, $form)->assertCreated()->assertJsonPath('status', 'success')
            ->json('data.registration.id');
        $this->postJson($url, $form)->assertConflict()->assertJsonPath('status', 'failed')
            ->assertJsonPath('data.registration.id', $id);
    }

    private function createBook(): Book
    {
        return Book::create([
            'judul' => 'Buku Uji', 'slug' => 'buku-uji', 'penulis' => 'Ani',
            'deskripsi' => 'Uji', 'harga' => 5000, 'stok' => 2,
        ]);
    }
}
