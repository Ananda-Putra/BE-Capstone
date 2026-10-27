<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('kode')->unique(); // ODR-001
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('address_id')
                  ->nullable()
                  ->constrained('address')
                  ->nullOnDelete();

            // salinan alamat saat checkout
            $table->string('penerima');
            $table->string('no_hp');
            $table->text('alamat_lengkap');

            $table->unsignedInteger('total_harga');
            $table->enum('status', [
                'menunggu_bayar', 'dibayar', 'dikirim', 'selesai', 'batal', 'kadaluarsa',
            ])->default('menunggu_bayar');
            $table->timestamp('expired_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
