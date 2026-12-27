<x-filament-panels::page>
    {{ $this->form }}

    <x-filament::section>
        <x-slot name="heading">Resultado por pessoa</x-slot>
        <x-slot name="description">Só dinheiro real, sem bônus, influencers e rodadas reembolsadas. A mesma aposta conta no Promotor, no Sub, no Gerente e no Chefe do jogador, então não some níveis diferentes.</x-slot>
        @include('filament.reports.table', ['columns' => $memberColumns, 'rows' => $members, 'empty' => 'Ninguém com nível neste filtro.'])
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">Jogos {{ $selected ? 'da equipe de ' . $selected : '' }}</x-slot>
        @include('filament.reports.table', ['columns' => $gameColumns, 'rows' => $games, 'empty' => $selected ? 'Nenhum jogo no período.' : 'Escolha uma pessoa no filtro para ver os jogos da equipe dela.'])
    </x-filament::section>
</x-filament-panels::page>
