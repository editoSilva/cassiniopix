<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Estas colunas e a tabela vêm do cassinopix.sql, mas nunca tiveram migration
        foreach (['digitopay_uri', 'digitopay_cliente_id', 'digitopay_cliente_secret'] as $column) {
            if (!Schema::hasColumn('gateways', $column)) {
                Schema::table('gateways', fn (Blueprint $table) => $table->string($column)->nullable());
            }
        }

        if (!Schema::hasTable('digito_pay_payments')) {
            Schema::create('digito_pay_payments', function (Blueprint $table) {
                $table->id();
                $table->string('payment_id')->nullable();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('withdrawal_id')->index();
                $table->string('pix_key');
                $table->string('pix_type');
                $table->decimal('amount', 10, 2)->default(0);
                $table->text('observation')->nullable();
                $table->tinyInteger('status')->default(0);
                $table->timestamps();
            });
        }

        // MyISAM não tem transação nem trava de linha: dois avisos juntos creditariam em dobro
        foreach (['transactions', 'deposits', 'withdrawals', 'affiliate_withdraws', 'digito_pay_payments'] as $table) {
            DB::statement("ALTER TABLE `{$table}` ENGINE=InnoDB");
        }

        Schema::table('digito_pay_payments', function (Blueprint $table) {
            $table->string('withdrawal_type', 20)->default('user');
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->index('payment_id');
        });

        Schema::table('transactions', fn (Blueprint $table) => $table->index('payment_id'));
        Schema::table('deposits', fn (Blueprint $table) => $table->index('payment_id'));
    }

    public function down(): void
    {
        Schema::table('deposits', fn (Blueprint $table) => $table->dropIndex(['payment_id']));
        Schema::table('transactions', fn (Blueprint $table) => $table->dropIndex(['payment_id']));

        Schema::table('digito_pay_payments', function (Blueprint $table) {
            $table->dropIndex(['payment_id']);
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn(['withdrawal_type', 'idempotency_key']);
        });
    }
};
