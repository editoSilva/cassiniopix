<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sem valor, não há limite
        Schema::table('games_keys', function (Blueprint $table) {
            $table->decimal('ggr_limit', 20, 2)->nullable();
            $table->string('ggr_limit_period', 10)->default('daily');
        });
    }

    public function down(): void
    {
        Schema::table('games_keys', fn (Blueprint $table) => $table->dropColumn(['ggr_limit', 'ggr_limit_period']));
    }
};
