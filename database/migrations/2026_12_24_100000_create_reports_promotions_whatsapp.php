<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PAYABLES = ['deposits', 'withdrawals', 'affiliate_withdraws'];

    public function up(): void
    {
        // "amount" guarda só o prêmio quando a rodada tem aposta e prêmio juntos
        Schema::table('orders', function (Blueprint $table) {
            $table->decimal('bet_amount', 20, 2)->nullable();
            $table->decimal('win_amount', 20, 2)->nullable();
            $table->index('created_at');
        });

        foreach (self::PAYABLES as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->timestamp('paid_at')->nullable()->index();
            });
            // Melhor data disponível para o que já estava pago
            DB::table($name)->where('status', 1)->update(['paid_at' => DB::raw('COALESCE(updated_at, created_at)')]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('whatsapp_opt_in')->default(false);
            $table->timestamp('whatsapp_opt_in_at')->nullable();
        });

        // Sem chaves estrangeiras: a tabela users é MyISAM
        Schema::create('daily_closings', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->date('date')->unique();
            $table->json('summary');
            $table->json('levels');
            $table->json('games');
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestamps();
        });

        Schema::create('promotions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('title');
            $table->text('message');
            $table->string('image')->nullable();
            $table->boolean('active')->default(false);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->string('audience', 20)->default('all');
            $table->decimal('bonus_percent', 6, 2)->default(0);
            $table->decimal('min_deposit', 20, 2)->default(0);
            $table->decimal('max_bonus', 20, 2)->default(0);
            $table->unsignedInteger('max_uses_per_user')->default(1);
            $table->decimal('rollover', 6, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('promotion_uses', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('promotion_id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('transaction_id')->unique();
            $table->decimal('deposit_amount', 20, 2);
            $table->decimal('bonus_amount', 20, 2);
            $table->timestamps();
            $table->index(['promotion_id', 'user_id']);
            $table->index('created_at');
        });

        Schema::create('whatsapp_settings', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->string('base_url')->nullable();
            $table->text('api_key')->nullable();
            $table->string('instance')->nullable();
            $table->string('api_version', 5)->default('v2');
            $table->unsignedSmallInteger('per_minute')->default(10);
            $table->boolean('deposit_enabled')->default(true);
            $table->text('deposit_template');
            $table->boolean('invite_enabled')->default(false);
            $table->string('webhook_token', 64);
            $table->timestamps();
        });

        Schema::create('whatsapp_messages', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('promotion_id')->nullable()->index();
            $table->string('kind', 20);
            $table->string('phone', 20);
            $table->text('body');
            $table->string('image')->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('error')->nullable();
            $table->string('dedupe_key', 100)->nullable()->unique();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'id']);
        });
    }

    public function down(): void
    {
        foreach (['whatsapp_messages', 'whatsapp_settings', 'promotion_uses', 'promotions', 'daily_closings'] as $name) {
            Schema::dropIfExists($name);
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['whatsapp_opt_in', 'whatsapp_opt_in_at']));

        foreach (self::PAYABLES as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('paid_at'));
        }

        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
            $table->dropColumn(['bet_amount', 'win_amount']);
        });
    }
};
