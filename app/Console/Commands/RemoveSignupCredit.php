<?php

namespace App\Console\Commands;

use App\Models\Wallet;
use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Storage;

class RemoveSignupCredit extends Command
{
    protected $signature = 'carteiras:remover-credito-cadastro
        {--valor=0.50 : Bônus exato que a conta recebeu no cadastro}
        {--aplicar : Grava; sem isso só mostra}';

    protected $description = 'Zera o crédito dado no cadastro de quem nunca depositou nem apostou';

    public function handle(): int
    {
        $value = $this->option('valor');
        if (!is_numeric($value) || $value <= 0) {
            $this->error('Informe um valor maior que zero, por exemplo --valor=0.50');
            return self::FAILURE;
        }

        // Bônus exato e nenhum outro saldo: quem ganhou na roleta ou recebeu crédito do admin fica de fora
        $query = Wallet::query()->toBase()
            ->where('balance_bonus', number_format((float) $value, 2, '.', ''))
            ->where('balance', 0)
            ->where('balance_withdrawal', 0)
            ->where('balance_bonus_rollover', 0)
            ->whereNotExists(fn (Builder $q) => $q->from('deposits')->whereColumn('deposits.user_id', 'wallets.user_id')->where('status', 1))
            ->whereNotExists(fn (Builder $q) => $q->from('transactions')->whereColumn('transactions.user_id', 'wallets.user_id')->where('status', 1))
            ->whereNotExists(fn (Builder $q) => $q->from('orders')->whereColumn('orders.user_id', 'wallets.user_id'));

        $wallets = (clone $query)->orderBy('id')->get(['id', 'user_id', 'balance_bonus', 'created_at']);
        $this->table(['Carteira', 'Usuário', 'Bônus', 'Criada em'], $wallets->take(20)->map(fn ($wallet) => (array) $wallet));
        $this->info($wallets->count() . ' contas, R$ ' . number_format($wallets->sum('balance_bonus'), 2, ',', '.') . ' no total' . ($wallets->count() > 20 ? ' (mostrando 20)' : ''));

        $this->line('Bônus mais comuns nas carteiras:');
        $this->table(['Bônus', 'Contas'], Wallet::query()->toBase()->where('balance_bonus', '>', 0)
            ->selectRaw('balance_bonus, count(*) as total')->groupBy('balance_bonus')->orderByDesc('total')->limit(5)->get()->map(fn ($row) => (array) $row));

        if (!$this->option('aplicar')) {
            $this->warn('Nada foi gravado. Para gravar, use --aplicar.');
            return self::SUCCESS;
        }
        if ($wallets->isEmpty()) {
            return self::SUCCESS;
        }

        $file = 'creditos-removidos/' . now()->format('Ymd-His') . '.json';
        if (!Storage::disk('local')->put($file, $wallets->toJson())) {
            $this->error('Não foi possível salvar a cópia da lista. Nada foi alterado.');
            return self::FAILURE;
        }

        // As condições vão junto no update: quem depositar ou apostar agora não perde saldo
        $removed = 0;
        foreach ($wallets->pluck('id')->chunk(500) as $ids) {
            $removed += (clone $query)->whereIn('id', $ids)->update(['balance_bonus' => 0, 'updated_at' => now()]);
        }
        $this->info("Crédito removido de {$removed} contas. Lista salva em storage/app/{$file}");

        return self::SUCCESS;
    }
}
