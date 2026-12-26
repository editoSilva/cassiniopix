<x-filament-panels::page>
    <x-filament::section>
        <label for="page"><strong>Página do site (opcional)</strong></label>
        <x-filament::input.wrapper style="margin-top: .5rem">
            <x-filament::input id="page" type="text" wire:model.live.debounce.400ms="page" placeholder="Cole um link do site, como o de um afiliado. Em branco, vale a página inicial." />
        </x-filament::input.wrapper>
    </x-filament::section>

    <x-filament::section>
        <div style="display: grid; gap: 1.25rem">
            @foreach($this->links() as $code => $link)
                <div wire:key="{{ $code }}-{{ md5($link['url']) }}" x-data="{ copied: false }" style="display: flex; flex-wrap: wrap; align-items: center; gap: .75rem">
                    <img src="{{ $link['flag'] }}" alt="" style="width: 28px; border-radius: 2px">
                    <strong style="width: 6rem">{{ $link['name'] }}</strong>
                    <code style="flex: 1; min-width: 12rem; overflow-wrap: anywhere">{{ $link['url'] }}</code>
                    <x-filament::button size="sm" color="gray" x-on:click="navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($link['url']) }}).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                        <span x-text="copied ? 'Copiado' : 'Copiar'">Copiar</span>
                    </x-filament::button>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-panels::page>
