<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Models\GamesKey;
use App\Models\Provider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class PlayFiverSync extends Command
{
    protected $signature = 'playfiver:sync
        {--oficiais : Também adiciona jogos novos dos provedores OFICIAL (usam carteiras separadas na PlayFiver)}
        {--provedor= : Só adiciona os jogos novos deste provedor, sem mexer nos já cadastrados (ex.: "OFICIAL - CQ9 Live")}
        {--somente-existentes : Só corrige os jogos já cadastrados, sem adicionar novos}
        {--simular : Mostra o que mudaria, sem gravar}';

    protected $description = 'Sincroniza provedores e jogos com o catálogo da PlayFiver';

    /**
     * provider_id dos jogos do cassinopix.sql => provedores no catálogo, por ordem de preferência.
     * Parte desses ids nem existe na tabela providers, por isso o mapa é fixo.
     */
    private const LEGACY_PROVIDERS = [
        1 => ['CRASH GAMES'],
        // 1 => ['PGSOFT', 'OFICIAL - PG SOFT'],
        // 2 => ['PRAGMATIC', 'OFICIAL - PRAGMATIC SLOTS'],
        // 3 => ['OFICIAL - SPRIBE'],
        // 6 => ['OFICIAL - MICRO GAMING'],
        // 7 => ['HABANERO'],
        // 8 => ['PLAYNGO'],
        // 9 => ['OFICIAL - NETENT'],
        // 10 => ['PLAYSON'],
        // 11 => ['OFICIAL - PRAGMATIC LIVE'],
        // 12 => ['TOPTREND'],
        // 13 => ['DREAMTECH'],
        // 14 => ['EVOPLAY', 'OFICIAL - EVOPLAY'],
        // 15 => ['BOOONGO', 'OFICIAL - 3OAKS'],
        // 16 => ['CQ9', 'OFICIAL - CQ9'],
        // 17 => ['REELKINGDOM', 'PRAGMATIC'],
        // 18 => ['OFICIAL - EVOLUTION LIVE'],
    ];

    /** Rinha de galo ao vivo (briga real de animais): nunca é adicionada */
    private const BLOCKED_CODES = '/^56rfryhujhj/i';

    public function handle(): int
    {
        $catalog = $this->fetchCatalog();
        if ($catalog === null) {
            return self::FAILURE;
        }

        $dry = (bool) $this->option('simular');
        if ($this->option('provedor')) {
            return $this->installProvider((string) $this->option('provedor'), $catalog, $dry);
        }

        $byCode = $byName = [];
        foreach ($catalog as $key => $item) {
            $provider = $item['provider']['name'];
            $byCode[$provider][strtolower($item['game_code'])] = $key;
            $byName[$provider][$this->normalize($item['name'])] ??= $key;
        }

        $providers = Provider::whereNotNull('code')->pluck('id', 'code')->all();
        $providerNames = array_flip($providers);
        $used = [];
        $updated = $disabled = $created = 0;

        // Jogos ativos e mais vistos primeiro: em caso de duplicata, são eles que ficam
        $games = Game::where('distribution', 'play_fiver')->orderByDesc('status')->orderByDesc('views')->orderBy('id')->get();

        foreach ($games as $game) {
            $candidates = self::LEGACY_PROVIDERS[$game->provider_id] ?? array_filter([$providerNames[$game->provider_id] ?? null]);
            $key = $this->match($game, $candidates, $byCode, $byName);

            if ($key === null || isset($used[$key])) {
                if ($game->status) {
                    $disabled++;
                    $dry || $this->save($game, ['status' => 0]);
                }
                continue;
            }

            $used[$key] = true;
            $updated++;
            if (!$dry) {
                $item = $catalog[$key];
                $attributes = [
                    'provider_id' => $this->providerId($item['provider']['name'], $providers),
                    'game_id' => $item['game_code'],
                    'game_code' => $item['game_code'],
                    'original' => (bool) $item['original'],
                ];
                if (!$item['status']) {
                    $attributes['status'] = 0;
                }
                $this->save($game, $attributes);
            }
        }

        if (!$this->option('somente-existentes')) {
            // Com os clones desligados no painel, não busca clones novos
            $clonesEnabled = GamesKey::first()?->clones_enabled ?? true;
            foreach ($catalog as $key => $item) {
                if (isset($used[$key]) || !$item['status'] || ($item['original'] ? !$this->option('oficiais') : !$clonesEnabled)) {
                    continue;
                }
                if (!$this->canAdd($item)) {
                    continue;
                }

                $created++;
                $dry || $this->createGame($item, $providers);
            }
        }

        $this->info(($dry ? '[SIMULAÇÃO] ' : '') . "Atualizados: {$updated} | Novos: {$created} | Desativados (fora do catálogo ou repetidos): {$disabled}");

        return self::SUCCESS;
    }

    private function installProvider(string $name, array $catalog, bool $dry): int
    {
        $items = array_filter($catalog, fn ($item) => strcasecmp($item['provider']['name'], $name) === 0);
        if (!$items) {
            $this->error("Provedor \"{$name}\" não encontrado no catálogo.");
            return self::FAILURE;
        }

        $providers = Provider::whereNotNull('code')->pluck('id', 'code')->all();
        $created = 0;
        foreach ($items as $item) {
            $label = "{$item['game_code']} - {$item['name']}";
            if (!$item['status'] || !$this->canAdd($item)) {
                $this->line("Ignorado: {$label}");
                continue;
            }

            $providerId = $providers[$item['provider']['name']] ?? null;
            if ($providerId && Game::where('provider_id', $providerId)->where('game_code', $item['game_code'])->exists()) {
                $this->line("Já cadastrado: {$label}");
                continue;
            }

            $created++;
            $dry || DB::transaction(function () use ($item, &$providers) {
                $this->createGame($item, $providers);
            });
            $this->line("Novo: {$label}");
        }

        $this->info(($dry ? '[SIMULAÇÃO] ' : '') . "Novos: {$created}");

        return self::SUCCESS;
    }

    private function canAdd(array $item): bool
    {
        return in_array('BRL', $item['currency'] ?? [], true) && !preg_match(self::BLOCKED_CODES, $item['game_code']);
    }

    private function fetchCatalog(): ?array
    {
        try {
            $response = Http::withOptions(['force_ip_resolve' => 'v4'])
                ->timeout(120)
                ->acceptJson()
                ->get(rtrim(config('services.playfiver.url'), '/') . '/api/v2/games');
        } catch (\Throwable $e) {
            $this->error('Falha de conexão com a PlayFiver: ' . $e->getMessage());
            return null;
        }

        $items = $response->json('data');
        // Sem catálogo válido não mexe em nada, senão desativaria todos os jogos
        if (!$response->successful() || !is_array($items) || count($items) === 0) {
            $this->error("A PlayFiver não devolveu o catálogo (HTTP {$response->status()}).");
            return null;
        }

        return $items;
    }

    private function match(Game $game, array $candidates, array $byCode, array $byName): ?int
    {
        foreach ([[$byCode, strtolower($game->game_id)], [$byName, $this->normalize($game->game_name)]] as [$index, $needle]) {
            foreach ($candidates as $provider) {
                if ($needle !== '' && isset($index[$provider][$needle])) {
                    return $index[$provider][$needle];
                }
            }
        }

        return null;
    }

    private function createGame(array $item, array &$providers): void
    {
        $live = str_contains(strtoupper($item['provider']['name']), 'LIVE');

        $game = new Game();
        $this->save($game, [
            'provider_id' => $this->providerId($item['provider']['name'], $providers),
            'game_id' => $item['game_code'],
            'game_code' => $item['game_code'],
            'game_name' => $item['name'],
            'game_type' => $live ? 'aovivo' : 'slots',
            // Servida pela rota /storage/playfiver-img, que redireciona para a imagem da PlayFiver
            'cover' => 'playfiver-img' . parse_url((string) $item['image_url'], PHP_URL_PATH),
            'distribution' => 'play_fiver',
            'original' => (bool) $item['original'],
            'status' => 1,
            'show_home' => 0,
        ]);

        // 1 = Todos, 2 = Slots, 3 = Ao vivo
        DB::table('category_game')->insert([
            ['category_id' => 1, 'game_id' => $game->id],
            ['category_id' => $live ? 3 : 2, 'game_id' => $game->id],
        ]);
    }

    private function save(Game $game, array $attributes): void
    {
        $game->forceFill($attributes)->save();
    }

    private function providerId(string $name, array &$providers): int
    {
        return $providers[$name] ??= Provider::create([
            'code' => $name,
            'name' => $name,
            'status' => 1,
            'distribution' => 'play_fiver',
        ])->id;
    }

    private function normalize(string $name): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($name));
    }
}
