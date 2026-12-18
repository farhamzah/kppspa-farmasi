<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pkpa_compre_examiner_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pkpa_program_id')->constrained('pkpa_programs');
            $table->string('exam_label', 150);
            $table->date('exam_date');
            $table->string('examiner_name', 200);
            $table->string('institution', 200);
            $table->string('contact', 200)->nullable();
            $table->string('token_hash', 64)->unique();
            $table->dateTime('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
        });
        Schema::create('pkpa_compre_external_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examiner_link_id')->constrained('pkpa_compre_examiner_links');
            $table->foreignId('pkpa_enrollment_id')->constrained('pkpa_enrollments');
            $table->string('student_name_snapshot');
            $table->string('student_number_snapshot')->nullable();
            $table->json('rubric_snapshot');
            $table->json('scores')->nullable();
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();
            $table->string('decision', 30)->nullable();
            $table->decimal('total', 6, 2)->nullable();
            $table->string('status', 20)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->unique(['examiner_link_id', 'pkpa_enrollment_id'], 'pkpa_compre_link_student_unique');
        });
        Schema::create('pkpa_compre_score_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('examiner_link_id')->constrained('pkpa_compre_examiner_links');
            $table->foreignId('score_id')->nullable()->constrained('pkpa_compre_external_scores');
            $table->foreignId('actor_user_id')->nullable()->constrained('users');
            $table->string('actor_type', 30);
            $table->string('action', 30);
            $table->text('reason')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pkpa_compre_score_events');
        Schema::dropIfExists('pkpa_compre_external_scores');
        Schema::dropIfExists('pkpa_compre_examiner_links');
    }
};
