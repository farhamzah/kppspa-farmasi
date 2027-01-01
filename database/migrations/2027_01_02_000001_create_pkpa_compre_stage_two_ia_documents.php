<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pkpa_compre_stage_two_ia_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pkpa_enrollment_id')->constrained('pkpa_enrollments')->restrictOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('disk')->default('local');
            $table->string('path');
            $table->string('download_filename');
            $table->unsignedBigInteger('file_size');
            $table->string('uploaded_by_core_user_id', 80);
            $table->timestamps();
            $table->unique(['pkpa_enrollment_id', 'version_number'], 'pkpa_compre_ia_version_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pkpa_compre_stage_two_ia_documents');
    }
};
