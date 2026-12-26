<x-filament-panels::page>
    <x-filament::section heading="Últimos 30 dias">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:1rem">
            @foreach ($this->results() as $label => $value)
                <div>
                    <div class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</div>
                    <div class="text-2xl font-semibold">{{ $value }}</div>
                </div>
            @endforeach
        </div>
    </x-filament::section>

    <form wire:submit="submit">
        {{ $this->form }}

        <br>
        <x-filament::button type="submit">
            Salvar
        </x-filament::button>
    </form>

    {{ $this->table }}
</x-filament-panels::page>
