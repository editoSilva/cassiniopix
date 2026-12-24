<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ligados por padrão: mantém o site como está até o admin escolher
        Schema::table('games_keys', function (Blueprint $table) {
            $table->boolean('clones_enabled')->default(true);
            $table->boolean('originals_enabled')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('games_keys', fn (Blueprint $table) => $table->dropColumn(['clones_enabled', 'originals_enabled']));
    }
};
