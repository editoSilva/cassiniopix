<x-filament-panels::page>
    {{ $this->form }}

    <x-filament::section>
        <x-slot name="heading">Resultado por campanha</x-slot>
        <x-slot name="description">Jogadores que se cadastraram no período e tudo o que eles depositaram até agora. Só depósitos pagos, sem influencers. "Sem UTM" é quem entrou por um link sem UTM ou se cadastrou antes de o sistema gravar a origem.</x-slot>
        @include('filament.reports.table', ['columns' => $columns, 'rows' => $rows, 'empty' => 'Nenhum cadastro no período.'])
    </x-filament::section>
</x-filament-panels::page>
