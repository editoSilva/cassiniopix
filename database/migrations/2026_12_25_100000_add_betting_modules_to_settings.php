<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sem valor, vale o BETTING_MODULES do .env
        Schema::table('settings', fn (Blueprint $table) => $table->json('betting_modules')->nullable());
    }

    public function down(): void
    {
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('betting_modules'));
    }
};
