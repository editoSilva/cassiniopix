<?php

namespace App\Services\Betting;

use Carbon\CarbonImmutable;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Dados fictícios. A mesma data gera sempre os mesmos eventos e odds,
 * então o servidor consegue conferir a odd enviada pela tela sem usar banco.
 */
class FakeBettingProvider implements BettingProvider
{
    private const MARGIN = 1.07;

    private const SPORTS = [
        'Futebol' => [
            'league' => 'Liga Demo de Futebol',
            'teams' => ['Atlético Serrano', 'União Litoral', 'Real Cerrado', 'Ferroviário do Vale', 'Estrela do Norte', 'Porto Azul FC', 'Guarani da Serra', 'Independente Paulistano', 'Sertão EC', 'Vila Rica FC'],
        ],
        'Basquete' => [
            'league' => 'Copa Demo de Basquete',
            'teams' => ['Falcões', 'Trovão', 'Lobos', 'Gigantes', 'Tubarões', 'Panteras'],
        ],
        'Tênis' => [
            'league' => 'Aberto Demo de Tênis',
            'teams' => ['R. Tavares', 'M. Lacerda', 'J. Pontes', 'C. Amorim'],
        ],
    ];

    private const PARKS = ['Parque Boa Vista', 'Parque Santa Luzia', 'Parque Mandacaru', 'Parque Três Riachos'];

    private const DUOS = ['Zé Neto e Biu', 'Chico Lima e Dedé', 'Tonho Alves e Naldo', 'Vaqueiro Juca e Ciço', 'Beto Rocha e Guga', 'Lula Preto e Mano', 'Neném Dias e Tico', 'Raí Souza e Pebinha', 'Galego e Toinho', 'Dão Farias e Vavá'];

    public function isDemo(): bool
    {
        return true;
    }

    public function events(string $module): array
    {
        $events = [];

        for ($offset = 0; $offset <= 2; $offset++) {
            $day = CarbonImmutable::today()->addDays($offset);
            $events = array_merge($events, $module === 'vaquejada' ? $this->vaquejadas($day) : $this->matches($day));
        }

        $events = array_filter($events, fn ($event) => CarbonImmutable::parse($event['starts_at'])->isFuture());
        usort($events, fn ($a, $b) => strcmp($a['starts_at'], $b['starts_at']));

        return $events;
    }

    /** Sorteia conforme a chance embutida na odd */
    public function result(array $selection): ?bool
    {
        return random_int(1, 1000000) <= (int) (1000000 / ($selection['odd'] * self::MARGIN));
    }

    public function bingoBalls(int $quantity): array
    {
        $balls = (new Randomizer())->shuffleArray(range(1, 75));

        return array_slice($balls, 0, $quantity);
    }

    public function bichoDraw(): array
    {
        return array_map(fn () => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT), range(1, 5));
    }

    private function matches(CarbonImmutable $day): array
    {
        $events = [];

        foreach (self::SPORTS as $sport => $data) {
            $rand = $this->randomizer($sport . $day->toDateString());
            $teams = $rand->shuffleArray($data['teams']);

            foreach (array_chunk($teams, 2) as $i => [$home, $away]) {
                $strength = $rand->getInt(30, 70) / 100;

                if ($sport === 'Futebol') {
                    $draw = $rand->getInt(22, 30) / 100;
                    $over = $rand->getInt(38, 62) / 100;
                    $both = $rand->getInt(42, 60) / 100;
                    $markets = [
                        $this->market('resultado', 'Resultado final', [[$home, $strength * (1 - $draw)], ['Empate', $draw], [$away, (1 - $strength) * (1 - $draw)]]),
                        $this->market('gols', 'Total de gols', [['Mais de 2.5', $over], ['Menos de 2.5', 1 - $over]]),
                        $this->market('ambas', 'Ambas marcam', [['Sim', $both], ['Não', 1 - $both]]),
                    ];
                } else {
                    $markets = [$this->market('vencedor', 'Vencedor', [[$home, $strength], [$away, 1 - $strength]])];
                    if ($sport === 'Basquete') {
                        $line = $rand->getInt(150, 175) . '.5';
                        $markets[] = $this->market('pontos', 'Total de pontos', [["Mais de $line", 0.5], ["Menos de $line", 0.5]]);
                    }
                }

                $events[] = [
                    'id' => 'esp-' . $day->format('Ymd') . '-' . substr(md5($sport), 0, 4) . "-$i",
                    'sport' => $sport,
                    'league' => $data['league'],
                    'title' => "$home x $away",
                    'starts_at' => $day->setTime($rand->getInt(11, 22), $rand->getInt(0, 1) * 30)->toIso8601String(),
                    'markets' => $markets,
                ];
            }
        }

        return $events;
    }

    private function vaquejadas(CarbonImmutable $day): array
    {
        $rand = $this->randomizer('vaquejada' . $day->toDateString());
        $park = self::PARKS[$rand->getInt(0, count(self::PARKS) - 1)];
        $events = [];

        foreach (['Amador', 'Aspirante', 'Profissional'] as $i => $category) {
            $duos = array_slice($rand->shuffleArray(self::DUOS), 0, 6);
            $weights = array_map(fn () => $rand->getInt(10, 30), $duos);
            $total = array_sum($weights);
            $valid = $rand->getInt(45, 70) / 100;

            $events[] = [
                'id' => 'vaq-' . $day->format('Ymd') . "-$i",
                'sport' => $category,
                'league' => "$park (demo)",
                'title' => "Vaquejada $category",
                'starts_at' => $day->setTime(14 + $i * 3, 0)->toIso8601String(),
                'markets' => [
                    $this->market('campea', 'Dupla campeã', array_map(fn ($duo, $weight) => [$duo, $weight / $total], $duos, $weights)),
                    $this->market('boi', "Primeira corrida de {$duos[0]}", [['Valeu o boi', $valid], ['Zero boi', 1 - $valid]]),
                ],
            ];
        }

        return $events;
    }

    /** @param array<int, array{0:string,1:float}> $picks nome e probabilidade */
    private function market(string $key, string $name, array $picks): array
    {
        return [
            'key' => $key,
            'name' => $name,
            'picks' => array_map(fn ($pick, $i) => [
                'key' => (string) $i,
                'name' => $pick[0],
                'odd' => round(max(1.05, 1 / ($pick[1] * self::MARGIN)), 2),
            ], $picks, array_keys($picks)),
        ];
    }

    private function randomizer(string $seed): Randomizer
    {
        return new Randomizer(new Mt19937(crc32($seed)));
    }
}
