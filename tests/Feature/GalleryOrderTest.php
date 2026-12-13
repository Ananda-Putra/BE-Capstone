<?php

namespace Tests\Feature;

use App\Models\Gallery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class GalleryOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_upload_order_is_automatic_and_stays_sequential_after_deletion(): void
    {
        Storage::fake('public');
        /** @var User $admin */
        $admin = User::factory()->createOne(['role' => 'admin']);
        $this->actingAs($admin, 'sanctum');
        $url = '/api/admin/galleries';
        $this->getJson($url)->assertOk()->assertJsonPath('data.galleries', []);

        foreach ([1, 2, 3] as $position) {
            $this->postJson($url, [
                'gambar' => UploadedFile::fake()->image("image-$position.jpg"),
                'urutan' => 1,
                'is_active' => $position !== 2,
            ])->assertCreated()->assertJsonPath('data.gallery.urutan', $position);
        }

        $this->assertSame([1, 3], $this->getJson('/api/galleries')->assertOk()->json('data.galleries.*.urutan'));
        $middle = Gallery::where('urutan', 2)->firstOrFail();
        $this->deleteJson("$url/{$middle->id}")->assertOk();
        $this->assertSame([1, 2], Gallery::orderBy('id')->pluck('urutan')->all());
        $this->postJson($url, [
            'gambar' => UploadedFile::fake()->image('next.jpg'),
        ])->assertCreated()->assertJsonPath('data.gallery.urutan', 3);
        $this->assertSame([1, 2, 3], $this->getJson($url)->json('data.galleries.*.urutan'));

        foreach (Gallery::all() as $gallery) {
            $this->deleteJson("$url/{$gallery->id}")->assertOk();
        }
        $this->postJson($url, [
            'gambar' => UploadedFile::fake()->image('first.jpg'),
        ])->assertCreated()->assertJsonPath('data.gallery.urutan', 1);
    }
}
