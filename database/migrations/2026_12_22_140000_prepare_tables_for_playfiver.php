<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MyISAM não tem transação nem trava de linha: uma falha no meio deixaria a aposta pela metade
        foreach (['wallets', 'orders', 'affiliate_histories'] as $table) {
            DB::statement("ALTER TABLE `{$table}` ENGINE=InnoDB");
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->index('hash');
            $table->index('round_id');
        });

        if (!Schema::hasColumn('games', 'original')) {
            Schema::table('games', function (Blueprint $table) {
                $table->boolean('original')->default(false);
            });
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['hash']);
            $table->dropIndex(['round_id']);
        });

        Schema::table('games', function (Blueprint $table) {
            $table->dropColumn('original');
        });
    }
};
