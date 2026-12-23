<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pkpa_preceptor_assessment_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pkpa_program_id')->index();
            $table->foreignId('practice_site_id')->index();
            $table->string('assessor_name');
            $table->string('rubric_key', 16);
            $table->string('recipient_key');
            $table->string('active_scope', 64)->nullable()->unique();
            $table->string('access_digest', 64)->unique();
            $table->foreignId('created_by');
            $table->dateTime('revoked_at')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pkpa_preceptor_link_scores', function (Blueprint $table) {
            $table->foreignId('link_id')->constrained('pkpa_preceptor_assessment_links')->cascadeOnDelete();
            $table->foreignId('score_id')->constrained('pkpa_rotation_component_scores')->cascadeOnDelete();
            $table->primary(['link_id', 'score_id']);
            $table->index('score_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pkpa_preceptor_link_scores');
        Schema::dropIfExists('pkpa_preceptor_assessment_links');
    }
};
