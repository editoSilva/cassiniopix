<?php

namespace App\Services\Betting;

/**
 * Contrato entre os módulos e a fonte de dados (fake hoje, API real depois).
 */
interface BettingProvider
{
    /** true enquanto os dados forem fictícios */
    public function isDemo(): bool;

    /**
     * Eventos abertos de "esportes" ou "vaquejada".
     *
     * @return array<int, array{id:string,sport:string,league:string,title:string,starts_at:string,
     *     markets:array<int, array{key:string,name:string,picks:array<int, array{key:string,name:string,odd:float}>}>}>
     */
    public function events(string $module): array;

    /** Resultado de uma seleção: true ganhou, false perdeu, null ainda em aberto */
    public function result(array $selection): ?bool;

    /** Bolas sorteadas no bingo, em ordem (1 a 75) */
    public function bingoBalls(int $quantity): array;

    /** Os cinco prêmios do bicho, como milhares de 4 dígitos */
    public function bichoDraw(): array;
}
