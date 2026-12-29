<x-filament-panels::page>
      <x-filament::section heading="Situação">
        <div style="display: flex; flex-wrap: wrap; gap: .75rem">
            <x-filament::badge :color="$setting->connected_at ? 'success' : 'gray'">
                {{ $setting->connected_at ? 'App conectado: ' . ($setting->account_name ?: $setting->waba_id) : 'App não conectado' }}
            </x-filament::badge>
            <x-filament::badge :color="$setting->webhook_at ? 'success' : 'warning'">
                {{ $setting->webhook_at ? 'Aviso imediato ativado' : 'Aviso imediato desativado' }}
            </x-filament::badge>
            <x-filament::badge color="gray">Última conferência: {{ $setting->synced_at?->format('d/m/Y H:i') ?? 'nunca' }}</x-filament::badge>
            <x-filament::badge color="gray">Último aviso da Meta: {{ $setting->last_event_at?->format('d/m/Y H:i') ?? 'nenhum' }}</x-filament::badge>
        </div>
    </x-filament::section>

    <form wire:submit="connect">
        {{ $this->form }}
    </form>

    <x-filament::section heading="Ativar o aviso imediato à mão" description="Só é preciso se o botão Conectar não conseguir ativar sozinho." collapsible collapsed>
        <ol class="text-sm" style="list-style: decimal; padding-left: 1.25rem; line-height: 1.9">
            <li>No app da Meta, abra Casos de uso &gt; Personalizar &gt; Configuração (ou WhatsApp &gt; Configuração).</li>
            <li>Em Webhook, cole os dois valores abaixo e clique em Verificar e salvar.</li>
            <li>Na lista de campos, assine <code>message_template_status_update</code> e <code>messages</code>.</li>
        </ol>
        @foreach (['URL de callback' => $webhookUrl, 'Token de verificação' => $setting->verify_token] as $label => $value)
            <div x-data="{ copied: false }" style="display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; margin-top: 1rem">
                <strong class="text-sm" style="width: 10rem">{{ $label }}</strong>
                <code class="text-sm" style="flex: 1; min-width: 12rem; overflow-wrap: anywhere">{{ $value }}</code>
                <x-filament::button size="sm" color="gray" x-on:click="navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($value) }}).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
                    <span x-text="copied ? 'Copiado' : 'Copiar'">Copiar</span>
                </x-filament::button>
            </div>
        @endforeach
    </x-filament::section>
</x-filament-panels::page>
