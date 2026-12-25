<?php

return [

    /*
     | Provedor de dados dos módulos. "fake" gera eventos, odds e sorteios fictícios.
     | Para ligar a API real: crie uma classe que implemente
     | App\Services\Betting\BettingProvider, registre abaixo e mude BETTING_PROVIDER no .env.
     */
    'provider' => env('BETTING_PROVIDER', 'fake'),

    'providers' => [
        'fake' => App\Services\Betting\FakeBettingProvider::class,
    ],

    // Módulos ligados, separados por vírgula: esportes,vaquejada,bingo,bicho.
    // Só vale até a primeira vez que a página Modalidades do painel for salva.
    'enabled' => array_values(array_filter(array_map('trim', explode(',', (string) env('BETTING_MODULES', 'esportes,vaquejada,bingo,bicho'))))),

    'modules' => [
        'esportes'  => ['name' => 'Esportes', 'icon' => '⚽', 'text' => 'Futebol, basquete e tênis'],
        'vaquejada' => ['name' => 'Vaquejada', 'icon' => '🐂', 'text' => 'Duplas, etapas e valeu o boi'],
        'bingo'     => ['name' => 'Bingo', 'icon' => '🎱', 'text' => 'Cartelas de 75 bolas'],
        'bicho'     => ['name' => 'Jogo do Bicho', 'icon' => '🦁', 'text' => 'Grupo, dezena, centena e milhar'],
    ],

    // Valores em centavos. O saldo de demonstração vive só na sessão do visitante.
    'demo_balance' => 100000,
    'min_stake' => 100,
    'max_stake' => 50000,
    'max_payout' => 5000000,

    'bingo' => [
        'balls' => 40,
        'max_cards' => 4,
        'prices' => [100, 200, 500, 1000],
        'prizes' => ['1' => 1, '2' => 2, '3' => 5, 'full' => 500], // multiplicador do preço da cartela
    ],

    'bicho' => [
        'payouts' => ['grupo' => 18, 'dezena' => 60, 'centena' => 600, 'milhar' => 4000],
        'animals' => ['Avestruz', 'Águia', 'Burro', 'Borboleta', 'Cachorro', 'Cabra', 'Carneiro', 'Camelo', 'Cobra', 'Coelho', 'Cavalo', 'Elefante', 'Galo', 'Gato', 'Jacaré', 'Leão', 'Macaco', 'Porco', 'Pavão', 'Peru', 'Touro', 'Tigre', 'Urso', 'Veado', 'Vaca'],
        'icons' => ['🐦', '🦅', '🫏', '🦋', '🐕', '🐐', '🐏', '🐫', '🐍', '🐇', '🐎', '🐘', '🐓', '🐈', '🐊', '🦁', '🐒', '🐖', '🦚', '🦃', '🐂', '🐅', '🐻', '🦌', '🐄'],
    ],
];
