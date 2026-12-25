<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pkpa_compre_examiner_links', function (Blueprint $table) {
            $table->text('share_token')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pkpa_compre_examiner_links', fn (Blueprint $table) => $table->dropColumn('share_token'));
    }
};
