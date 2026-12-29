<x-filament-panels::page>
    {{ $this->form }}

    @foreach($links as $title => [$text, $help])
        <x-filament::section :heading="$title" :description="$help">
            <div wire:key="{{ md5($title . $text) }}" x-data="{ copied: false }" style="display: flex; flex-wrap: wrap; align-items: center; gap: .75rem">
                <code style="flex: 1; min-width: 12rem; overflow-wrap: anywhere">{{ $text }}</code>
                <x-filament::button size="sm" color="gray" x-on:click="navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($text) }}).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                    <span x-text="copied ? 'Copiado' : 'Copiar'">Copiar</span>
                </x-filament::button>
            </div>
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
