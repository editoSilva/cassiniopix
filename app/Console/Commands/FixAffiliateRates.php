<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Console\Command;

class FixAffiliateRates extends Command
{
    protected $signature = 'afiliados:corrigir-comissao {--aplicar : Grava; sem isso só mostra}';

    protected $description = 'Troca o CPA de R$ 10 com baseline de R$ 40, que vinha do banco, pelo valor de Configurações > Taxas';

    public function handle(): int
    {
        $setting = Setting::first();
        $rates = ['affiliate_cpa' => $setting->cpa_value ?? 0, 'affiliate_baseline' => $setting->cpa_baseline ?? 0];
        // Só quem tem link e está exatamente com os dois valores antigos do banco
        $query = User::whereNotNull('inviter_code')->where('inviter_code', '!=', '')
            ->where('affiliate_cpa', 10)->where('affiliate_baseline', 40);

        $this->info("Configurado: CPA R$ {$rates['affiliate_cpa']}, baseline R$ {$rates['affiliate_baseline']}");
        $this->table(['ID', 'Afiliado', 'CPA', 'Baseline'], (clone $query)->toBase()->get(['id', 'name', 'affiliate_cpa', 'affiliate_baseline'])->map(fn ($user) => (array) $user));

        if (!$this->option('aplicar')) {
            $this->warn('Nada foi gravado. Para gravar, use --aplicar.');
            return self::SUCCESS;
        }
        $this->info($query->update($rates) . ' afiliados corrigidos.');

        return self::SUCCESS;
    }
}
