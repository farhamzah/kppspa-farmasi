<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('pkpa_compre_invitation_drafts', function (Blueprint $table) {
            $table->json('authorization_history')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pkpa_compre_invitation_drafts', fn (Blueprint $table) => $table->dropColumn('authorization_history'));
    }
};
