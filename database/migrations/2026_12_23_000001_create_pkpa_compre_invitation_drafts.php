<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pkpa_compre_invitation_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pkpa_program_id')->constrained('pkpa_programs', indexName: 'compre_invite_draft_program_fk');
            $table->string('roster_code', 50);
            $table->string('recipient_key', 150);
            $table->string('recipient_name', 200);
            $table->json('schedule_snapshot');
            $table->foreignId('created_by')->constrained('users', indexName: 'compre_invite_draft_creator_fk');
            $table->timestamps();
            $table->unique(['pkpa_program_id', 'roster_code', 'recipient_key'], 'compre_invite_draft_recipient_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pkpa_compre_invitation_drafts');
    }
};
