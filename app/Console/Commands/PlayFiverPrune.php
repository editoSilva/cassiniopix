<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FetchesPlayFiverCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PlayFiverPrune extends Command
{
    use FetchesPlayFiverCatalog;

    protected $signature = 'playfiver:limpar
        {--apagar : Apaga de verdade. Sem esta opção, só mostra o que sairia}
        {--forcar : Apaga mesmo que sejam mais de 20% dos jogos}
        {--restaurar= : Devolve os jogos de uma cópia feita por este comando (ex.: jogos-removidos/20261227-230000.json)}';

    protected $description = 'Deixa no banco só os jogos que existem no catálogo da PlayFiver (rode o playfiver:sync antes)';

    /** Tabelas que apontam para o jogo. As apostas (orders) guardam o próprio código e não são tocadas */
    private const RELATED = ['category_game', 'game_favorites', 'game_likes', 'game_reviews'];

    /** Acima disso, o mais provável é catálogo incompleto ou sync que ainda não rodou */
    private const MAX_PERCENT = 20;

    public function handle(): int
    {
        if ($this->option('restaurar')) {
            return $this->restore((string) $this->option('restaurar'));
        }

        $catalog = $this->fetchCatalog();
        if ($catalog === null) {
            return self::FAILURE;
        }

        $inCatalog = [];
        foreach ($catalog as $item) {
            $inCatalog[$this->key($item['provider']['name'], $item['game_code'])] = true;
        }

        // Nos repetidos, fica o ativo e mais visto
        $games = DB::table('games')
            ->leftJoin('providers', 'providers.id', '=', 'games.provider_id')
            ->orderByDesc('games.status')->orderByDesc('games.views')->orderBy('games.id')
            ->get(['games.id', 'games.game_name', 'games.game_code', 'games.status', 'providers.name as provider']);

        $kept = [];
        [$outside, $repeated] = [collect(), collect()];
        foreach ($games as $game) {
            $key = $this->key((string) $game->provider, (string) $game->game_code);
            if (!isset($inCatalog[$key])) {
                $outside->push($game);
            } elseif (isset($kept[$key])) {
                $repeated->push($game);
            } else {
                $kept[$key] = true;
            }
        }

        $remove = $outside->concat($repeated);
        $this->info("Jogos no banco: {$games->count()} | Ficam: " . count($kept) . " | Saem: {$remove->count()}");
        $this->line("Fora do catálogo: {$outside->count()} | Repetidos: {$repeated->count()} | Ativos entre os que saem: {$remove->where('status', 1)->count()}");
        foreach ($remove as $game) {
            $line = "  #{$game->id} {$game->game_name} ({$game->game_code}) - " . ($game->provider ?? 'sem provedor');
            // Os ativos aparecem sempre: são os que os jogadores veem
            $game->status ? $this->warn($line . ' - ATIVO') : $this->line($line, null, 'v');
        }

        if ($remove->isEmpty()) {
            return self::SUCCESS;
        }

        $tooMany = $remove->count() * 100 > $games->count() * self::MAX_PERCENT;
        if ($tooMany && !$this->option('forcar')) {
            $this->error('Sairiam mais de ' . self::MAX_PERCENT . '% dos jogos, então nada foi apagado. Rode o playfiver:sync antes. Se estiver certo mesmo assim, use --forcar.');
            return self::FAILURE;
        }

        if (!$this->option('apagar')) {
            $this->comment('Simulação: nada foi apagado. Para apagar, rode com --apagar. Use -v para listar todos.');
            return self::SUCCESS;
        }

        return $this->remove($remove->pluck('id'));
    }

    private function remove(Collection $ids): int
    {
        // As tabelas são MyISAM (sem transação), por isso a cópia é gravada e conferida antes de apagar
        $backup = ['games' => DB::table('games')->whereIn('id', $ids)->get()->all()];
        foreach (self::RELATED as $table) {
            $backup[$table] = DB::table($table)->whereIn('game_id', $ids)->get()->all();
        }

        $file = 'jogos-removidos/' . now()->format('Ymd-His') . '.json';
        $json = json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (!Storage::disk('local')->put($file, $json) || Storage::disk('local')->get($file) !== $json) {
            $this->error('Não foi possível gravar a cópia em storage/app. Nada foi apagado.');
            return self::FAILURE;
        }

        foreach (self::RELATED as $table) {
            DB::table($table)->whereIn('game_id', $ids)->delete();
        }
        $deleted = DB::table('games')->whereIn('id', $ids)->delete();

        $this->info("Apagados: {$deleted}. Ficaram: " . DB::table('games')->count());
        $this->line("Cópia em storage/app/{$file}. Para desfazer: php artisan playfiver:limpar --restaurar={$file}");

        return self::SUCCESS;
    }

    private function restore(string $file): int
    {
        $backup = json_decode((string) Storage::disk('local')->get($file), true);
        if (!is_array($backup) || !isset($backup['games'])) {
            $this->error("Cópia não encontrada ou inválida: storage/app/{$file}");
            return self::FAILURE;
        }

        foreach (['games', ...self::RELATED] as $table) {
            $restored = 0;
            foreach (array_chunk($backup[$table] ?? [], 200) as $rows) {
                $restored += DB::table($table)->insertOrIgnore($rows);
            }
            $this->line("{$table}: {$restored} restaurados");

            // category_game aceita linhas repetidas: sem isto, restaurar duas vezes duplicaria as categorias
            if ($table === 'games' && $restored === 0) {
                $this->warn('Os jogos desta cópia já estão no banco. Nada foi alterado.');
                break;
            }
        }

        return self::SUCCESS;
    }

    private function key(string $provider, string $code): string
    {
        return strtolower($provider . '|' . $code);
    }
}
