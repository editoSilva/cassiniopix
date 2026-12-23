<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('team_level', 20)->nullable()->index();
            $table->unsignedBigInteger('team_parent_id')->nullable()->index();
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->decimal('perc_chefe', 5, 2)->default(0);
            $table->decimal('perc_gerente', 5, 2)->default(0);
            $table->decimal('perc_sub', 5, 2)->default(0);
        });

        // Sem chave estrangeira: a tabela users é MyISAM
        Schema::create('level_payments', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('paid_by')->nullable();
            $table->decimal('amount', 20, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('level_commissions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('player_id')->index();
            $table->unsignedBigInteger('order_id')->index();
            $table->string('level', 20);
            $table->decimal('percent', 5, 2);
            $table->decimal('house_result', 20, 2);
            $table->decimal('commission', 20, 6);
            $table->unsignedBigInteger('payment_id')->nullable()->index();
            $table->timestamps();
            $table->index(['user_id', 'payment_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('level_commissions');
        Schema::dropIfExists('level_payments');

        Schema::table('settings', function (Blueprint $table) {
            $table->dropColumn(['perc_chefe', 'perc_gerente', 'perc_sub']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['team_level', 'team_parent_id']);
        });
    }
};
