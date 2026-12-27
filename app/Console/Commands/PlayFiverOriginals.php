<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FetchesPlayFiverCatalog;
use App\Models\Game;
use Illuminate\Console\Command;

class PlayFiverOriginals extends Command
{
    use FetchesPlayFiverCatalog;

    protected $signature = 'playfiver:originais
        {--desativar-todos : Desativa todos os originais, inclusive os que você já tinha ativado à mão}
        {--simular : Mostra o que mudaria, sem gravar}';

    protected $description = 'Atualiza quais jogos são originais ou clones pelo catálogo da PlayFiver e desativa os que viraram originais';

    public function handle(): int
    {
        $catalog = $this->fetchCatalog();
        if ($catalog === null) {
            return self::FAILURE;
        }

        // O mesmo código pode ser original em um provedor e clone em outro, por isso a chave leva os dois
        $byProvider = $byCode = [];
        foreach ($catalog as $item) {
            if (!is_bool($item['original'] ?? null)) {
                continue;
            }
            $code = strtolower($item['game_code']);
            $byProvider[strtolower($item['provider']['name']) . '|' . $code] = $item['original'];
            $byCode[$code][(int) $item['original']] = true;
        }

        $toOriginal = $toClone = $originals = $notFound = [];
        $games = Game::query()->toBase()
            ->leftJoin('providers', 'providers.id', '=', 'games.provider_id')
            ->where('games.distribution', 'play_fiver')
            ->get(['games.id', 'games.game_code', 'games.game_name', 'games.original', 'games.status', 'providers.name as provider']);

        foreach ($games as $game) {
            $code = strtolower((string) $game->game_code);
            $original = $byProvider[strtolower((string) $game->provider) . '|' . $code] ?? null;
            // Sem o par exato, só vale se todos os provedores concordarem sobre esse código
            if ($original === null && count($byCode[$code] ?? []) === 1) {
                $original = (bool) array_key_first($byCode[$code]);
            }

            if ($original === null) {
                $notFound[] = $game;
                $original = (bool) $game->original;
            } elseif ($original && !$game->original) {
                $toOriginal[] = $game->id;
            } elseif (!$original && $game->original) {
                $toClone[] = $game->id;
            }

            if ($original && $game->status) {
                $originals[] = $game->id;
            }
        }

        $disable = $this->option('desativar-todos') ? $originals : array_values(array_intersect($originals, $toOriginal));

        if (!$this->option('simular')) {
            // A tabela games é MyISAM (sem transação). Desativa primeiro: se cair no meio, é só rodar de novo
            Game::whereKey($disable)->update(['status' => 0]);
            Game::whereKey($toOriginal)->update(['original' => 1]);
            Game::whereKey($toClone)->update(['original' => 0]);
        }

        $this->info(($this->option('simular') ? '[SIMULAÇÃO] ' : '') . 'Licenças conferidas: ' . (count($games) - count($notFound)) . ' de ' . count($games));
        $this->line('Viraram originais: ' . count($toOriginal));
        $this->line('Viraram clones: ' . count($toClone));
        $this->line('Originais desativados: ' . count($disable));
        $this->line('Originais que continuam ativos: ' . (count($originals) - count($disable)));

        if ($notFound) {
            $this->warn('Fora do catálogo, sem alteração: ' . count($notFound));
            foreach ($notFound as $game) {
                $this->line("  #{$game->id} {$game->game_name} ({$game->game_code})" . ($game->status ? ' - ativo' : ''), null, 'v');
            }
        }

        return self::SUCCESS;
    }
}
