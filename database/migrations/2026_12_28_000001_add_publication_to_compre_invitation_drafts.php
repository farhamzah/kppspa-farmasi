<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pkpa_compre_invitation_drafts', function (Blueprint $table) {
            $table->string('letter_number')->nullable()->unique();
            $table->date('issued_on')->nullable();
            $table->timestamp('authorized_at')->nullable();
            $table->unsignedBigInteger('authorized_by')->nullable();
            $table->uuid('verification_code')->nullable()->unique();
            $table->json('authorization_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pkpa_compre_invitation_drafts', fn (Blueprint $table) => $table->dropColumn([
            'letter_number', 'issued_on', 'authorized_at', 'authorized_by', 'verification_code', 'authorization_snapshot',
        ]));
    }
};
