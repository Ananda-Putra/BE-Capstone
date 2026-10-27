<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('judul');
            $table->string('slug')->unique();
            $table->text('deskripsi');
            $table->string('poster')->nullable();
            $table->unsignedInteger('harga');
            $table->dateTime('pendaftaran_mulai');
            $table->dateTime('pendaftaran_selesai');
            $table->dateTime('tanggal_event');
            $table->string('lokasi');
            $table->enum('status', ['draft', 'buka', 'tutup', 'selesai'])->default('draft');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
