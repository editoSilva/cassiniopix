<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">Jogos com mais apostas no período</x-slot>
        @include('filament.reports.table', ['columns' => $columns, 'rows' => $rows])
    </x-filament::section>
</x-filament-widgets::widget>
