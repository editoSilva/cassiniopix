@php
    [$label, $color] = match ($connection) {
        'open' => ['Conectado', 'success'],
        'connecting' => ['Aguardando leitura do QR Code', 'warning'],
        'close' => ['Desconectado', 'danger'],
        'missing' => ['Instância ainda não criada', 'gray'],
        'error' => ['A Evolution não respondeu ou recusou a chave', 'danger'],
        default => ['Não verificado', 'gray'],
    };
@endphp

<x-filament-panels::page>
    <div wire:init="loadConnection">
        <x-filament::section heading="Número conectado">
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:1rem">
                <x-filament::badge :color="$color">{{ $label }}</x-filament::badge>

                @if ($connection !== 'open' && !$connecting)
                    <x-filament::button wire:click="connect" icon="heroicon-o-qr-code">
                        Conectar WhatsApp
                    </x-filament::button>
                @endif
            </div>

            @if ($connecting)
                <div wire:poll.5s="refreshQrCode" style="margin-top:1.5rem;display:flex;flex-wrap:wrap;gap:1.5rem;align-items:center">
                    @if ($qrCode)
                        <img src="{{ $qrCode }}" alt="QR Code para conectar o WhatsApp" width="260" height="260"
                             style="background:#fff;padding:10px;border-radius:12px">
                    @else
                        <x-filament::loading-indicator class="h-10 w-10" />
                    @endif

                    <div class="text-sm">
                        @if ($qrCode)
                            <ol style="list-style:decimal;padding-left:1.25rem;line-height:1.9">
                                <li>Abra o WhatsApp no celular do número que vai enviar</li>
                                <li>Toque em Aparelhos conectados</li>
                                <li>Toque em Conectar um aparelho e leia o código</li>
                            </ol>
                        @else
                            <p>Gerando o QR Code...</p>
                        @endif
                        <br>
                        <x-filament::button wire:click="stopConnecting" color="gray" size="sm">Cancelar</x-filament::button>
                    </div>
                </div>
            @endif
        </x-filament::section>
    </div>

    <form wire:submit="submit">
        {{ $this->form }}

        <br>
        <x-filament::button type="submit">
            Salvar
        </x-filament::button>
    </form>

    {{ $this->table }}
</x-filament-panels::page>
