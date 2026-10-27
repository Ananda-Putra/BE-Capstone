<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_registrations', function (Blueprint $table) {
            $table->id();
            $table->string('kode')->unique(); // REG-001
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('nama_lengkap');
            $table->string('asal_sekolah');
            $table->string('nama_orang_tua');
            $table->string('jenjang');
            $table->string('no_whatsapp'); // format 628xxxx
            $table->enum('status', ['menunggu_bayar', 'lunas', 'batal', 'kadaluarsa'])
                  ->default('menunggu_bayar');
            $table->timestamp('expired_at');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_registrations');
    }
};
