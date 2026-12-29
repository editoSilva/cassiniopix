<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Conta nova começa zerada. Os padrões das colunas davam bônus no cadastro e comissões que ninguém configurou.
 * Quem já tem conta não muda.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE wallets ALTER COLUMN balance_bonus SET DEFAULT 0');
        DB::statement('ALTER TABLE users ALTER COLUMN affiliate_revenue_share SET DEFAULT 0, ALTER COLUMN affiliate_cpa SET DEFAULT 0, ALTER COLUMN affiliate_baseline SET DEFAULT 0');
    }

    public function down(): void
    {
        // O crédito no cadastro não volta
        DB::statement('ALTER TABLE users ALTER COLUMN affiliate_revenue_share SET DEFAULT 2, ALTER COLUMN affiliate_cpa SET DEFAULT 10, ALTER COLUMN affiliate_baseline SET DEFAULT 40');
    }
};
