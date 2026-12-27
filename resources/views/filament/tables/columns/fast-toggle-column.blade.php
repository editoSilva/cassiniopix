@php
    $state = (bool) $getState();
    $isDisabled = $isDisabled();
    $key = "{$this->getId()}.table.record.{$recordKey}.column.{$getName()}.fast-toggle";
@endphp

{{-- A chave muda junto com o estado também no navegador: assim, no próximo redesenho, o Livewire só troca o toggle se o banco estiver diferente da tela --}}
<div wire:key="{{ $key }}.{{ $state ? 'true' : 'false' }}">
    <div
        wire:ignore
        x-data="{
            state: @js($state),
            saving: false,
            show(state) {
                this.state = state
                this.$root.parentElement.setAttribute('wire:key', @js($key) + '.' + state)
            },
            async toggle() {
                if (this.saving) return

                const state = ! this.state
                this.saving = true
                this.show(state)

                let saved = false
                try {
                    const response = await $wire.updateTableColumnState(@js($getName()), @js($recordKey), state)
                    saved = response !== null && response !== undefined && ! response.error
                } catch (error) {}

                this.saving = false

                if (! saved) {
                    this.show(! state)
                    new FilamentNotification().title('Não foi possível salvar. Tente de novo.').danger().send()
                } else if (state && @js($getAlsoTurnsOn())) {
                    this.$dispatch('fast-toggle-on', { record: @js($recordKey), column: @js($getAlsoTurnsOn()) })
                }
            },
        }"
        x-on:fast-toggle-on.window="if ($event.detail.record === @js($recordKey) && $event.detail.column === @js($getName())) show(true)"
        {{ $attributes->merge($getExtraAttributes(), escape: false)->class(['fi-ta-toggle', 'px-3 py-4' => ! $isInline()]) }}
    >
        <button
            type="button"
            role="switch"
            aria-label="{{ $getLabel() }}"
            aria-checked="{{ $state ? 'true' : 'false' }}"
            x-bind:aria-checked="state.toString()"
            x-bind:aria-busy="saving.toString()"
            @disabled($isDisabled)
            x-on:click.stop.prevent="toggle()"
            x-bind:class="state ? 'fi-color-custom bg-custom-600' : 'bg-gray-200 dark:bg-gray-700'"
            x-bind:style="state ? @js(\Filament\Support\get_color_css_variables($getOnColor() ?? 'primary', shades: [600], alias: 'tables::columns.toggle-column.on')) : ''"
            class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent outline-none transition-colors duration-200 ease-in-out focus-visible:ring-2 focus-visible:ring-primary-600 disabled:pointer-events-none disabled:opacity-70"
        >
            <span
                class="pointer-events-none relative inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200 ease-in-out"
                x-bind:class="state ? 'translate-x-5 rtl:-translate-x-5' : 'translate-x-0'"
            ></span>
        </button>
    </div>
</div>
