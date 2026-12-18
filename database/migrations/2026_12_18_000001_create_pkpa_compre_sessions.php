<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pkpa_compre_rooms', function (Blueprint $table) {
            $table->string('code')->primary();
            $table->string('name', 120);
        });
        DB::table('pkpa_compre_rooms')->insert(['code' => 'GEDUNG-B', 'name' => 'Ruang Sidang Gedung B']);

        Schema::create('pkpa_compre_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pkpa_enrollment_id')->constrained('pkpa_enrollments');
            $table->foreignId('external_score_id')->unique()->constrained('pkpa_compre_external_scores', indexName: 'compre_session_external_fk');
            $table->string('stage', 20);
            $table->string('external_domain', 20);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('room', 120);
            $table->json('eligibility_snapshot');
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->unique(['pkpa_enrollment_id', 'stage'], 'compre_session_student_stage_unique');
            $table->index(['starts_at', 'ends_at']);
        });

        Schema::table('pkpa_compre_external_scores', function (Blueprint $table) {
            $table->foreignId('examiner_link_id')->nullable()->change();
            $table->foreignId('compre_session_id')->nullable()->constrained('pkpa_compre_sessions', indexName: 'compre_score_session_fk');
            $table->foreignId('assessor_user_id')->nullable()->constrained('users');
            $table->string('assessor_name_snapshot')->nullable();
            $table->string('panel_slot', 20)->nullable();
            $table->unique(['compre_session_id', 'panel_slot'], 'compre_score_session_slot_unique');
            $table->unique(['compre_session_id', 'assessor_user_id'], 'compre_score_session_assessor_unique');
        });
        Schema::table('pkpa_compre_score_events', function (Blueprint $table) {
            $table->foreignId('examiner_link_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // A rollback must not silently erase panel scores or their audit trail.
        if (DB::table('pkpa_compre_sessions')->exists()) {
            throw new RuntimeException('Back up and reconcile recorded comprehensive sessions before rollback.');
        }
        Schema::table('pkpa_compre_score_events', function (Blueprint $table) {
            $table->foreignId('examiner_link_id')->nullable(false)->change();
        });
        Schema::table('pkpa_compre_external_scores', function (Blueprint $table) {
            $table->dropUnique('compre_score_session_slot_unique');
            $table->dropUnique('compre_score_session_assessor_unique');
            $table->dropForeign('compre_score_session_fk');
            $table->dropForeign(['assessor_user_id']);
            $table->dropColumn(['compre_session_id', 'assessor_user_id', 'assessor_name_snapshot', 'panel_slot']);
            $table->foreignId('examiner_link_id')->nullable(false)->change();
        });
        Schema::dropIfExists('pkpa_compre_sessions');
        Schema::dropIfExists('pkpa_compre_rooms');
    }
};
