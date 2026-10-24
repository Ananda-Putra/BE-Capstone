<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('spreadsheet_sync_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_spreadsheet_integration_id')
                ->constrained()->cascadeOnDelete();
            $table->string('direction');
            $table->string('status')->index();
            $table->unsignedInteger('rows_processed')->default(0);
            $table->text('message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->json('details')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spreadsheet_sync_logs');
    }
};
