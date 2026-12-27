<?php

namespace App\Console\Commands\Concerns;

use Illuminate\Support\Facades\Http;

trait FetchesPlayFiverCatalog
{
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
}
