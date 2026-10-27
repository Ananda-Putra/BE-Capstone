<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nilai', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')
                  ->unique()
                  ->constrained('event_registrations')
                  ->cascadeOnDelete();
            $table->decimal('nilai', 5, 2);
            $table->unsignedSmallInteger('rank')->nullable();
            $table->foreignId('input_by')->constrained('users');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nilai');
    }
};
