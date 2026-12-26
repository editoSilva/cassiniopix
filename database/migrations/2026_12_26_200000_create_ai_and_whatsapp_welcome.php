<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_settings', function (Blueprint $table) {
            $table->boolean('welcome_enabled')->default(true);
            $table->text('welcome_template')->nullable();
        });
        DB::table('whatsapp_settings')->update([
            'welcome_template' => 'Olá, {nome}! Sua conta na {site} foi criada com sucesso. Proibido para menores de 18 anos. Jogue com responsabilidade.',
        ]);

        // Sem chaves estrangeiras: a tabela users é MyISAM
        Schema::create('ai_settings', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->boolean('auto_send')->default(false);
            $table->text('api_key')->nullable();
            $table->string('model', 60)->default('gpt-6-luna');
            $table->unsignedInteger('daily_limit')->default(50);
            $table->unsignedSmallInteger('cooldown_days')->default(7);
            $table->decimal('loss_limit', 20, 2)->default(500);
            $table->text('instructions')->nullable();
            $table->timestamps();
        });

        Schema::create('ai_decisions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('promotion_id')->nullable();
            $table->unsignedBigInteger('whatsapp_message_id')->nullable()->index();
            $table->string('action', 30);
            $table->json('signals');
            $table->text('reason')->nullable();
            $table->text('body')->nullable();
            $table->string('status', 20)->index();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_decisions');
        Schema::dropIfExists('ai_settings');
        Schema::table('whatsapp_settings', fn (Blueprint $table) => $table->dropColumn(['welcome_enabled', 'welcome_template']));
    }
};
