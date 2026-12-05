<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('certificate_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('certificate_templates', 'subject_id')) {
                $table->foreignId('subject_id')
                    ->nullable()
                    ->after('event_id')
                    ->constrained('subjects')
                    ->cascadeOnDelete();
            }

            if (! Schema::hasColumn('certificate_templates', 'jenjang')) {
                $table->string('jenjang')->after('subject_id');
            }
        });

        Schema::table('certificate_templates', function (Blueprint $table) {
            $table->unique(['event_id', 'subject_id', 'jenjang'], 'cert_tpl_event_subject_jenjang_unique');

            // Hapus unique index lama pada event_id saja jika sebelumnya ada
            if (Schema::hasIndex('certificate_templates', 'certificate_templates_event_id_unique')) {
                $table->dropUnique('certificate_templates_event_id_unique');
            }
        });
    }

    public function down(): void
    {
        Schema::table('certificate_templates', function (Blueprint $table) {
            $table->dropUnique('cert_tpl_event_subject_jenjang_unique');
            if (Schema::hasColumn('certificate_templates', 'jenjang')) {
                $table->dropColumn('jenjang');
            }
            if (Schema::hasColumn('certificate_templates', 'subject_id')) {
                $table->dropConstrainedForeignId('subject_id');
            }
        });
    }
};
