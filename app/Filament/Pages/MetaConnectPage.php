<?php

namespace App\Filament\Pages;

use App\Filament\Resources\MetaTemplateResource;
use App\Models\MetaSetting;
use App\Services\Meta\MetaClient;
use App\Services\Meta\TemplateManager;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\View;
use Filament\Forms\Components\Wizard;
use Filament\Forms\Components\Wizard\Step;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

/** Passo a passo para ligar o app da Meta ao painel */
class MetaConnectPage extends Page
{
    use InteractsWithForms;

    protected static ?string $title = 'WhatsApp oficial (Meta)';

    protected static ?string $slug = 'whatsapp-oficial';

    protected static string $view = 'filament.pages.meta-connect-page';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public function mount(): void
    {
        // As chaves nunca voltam para a tela: o campo abre vazio e só muda se for preenchido
        $this->form->fill(MetaSetting::current()->only(['app_id', 'waba_id']));
    }

    public function form(Form $form): Form
    {
        $setting = MetaSetting::current();
        $guide = fn (string $step) => View::make('filament.pages.meta-guide')->viewData(['step' => $step]);
        $secret = fn (string $name, string $label) => TextInput::make($name)->label($label)
            ->password()->revealable()->autocomplete('new-password')->maxLength(1000)
            ->required(!$setting->{$name})
            ->placeholder($setting->{$name} ? 'Já cadastrado. Preencha só para trocar' : null)
            ->dehydrated(fn ($state) => filled($state));
        $number = fn (string $name, string $label) => TextInput::make($name)->label($label)
            ->required()->rule('regex:/^\d{5,30}$/')->validationMessages(['regex' => 'Use só números, como aparece na Meta.']);

        return $form->schema([
            Wizard::make([
                Step::make('Criar o app')->icon('heroicon-o-plus-circle')->schema([$guide('app')]),
                Step::make('Chaves do app')->icon('heroicon-o-key')->schema([
                    $guide('keys'),
                    $number('app_id', 'ID do aplicativo'),
                    $secret('app_secret', 'Chave secreta do aplicativo'),
                ]),
                Step::make('Conta e token')->icon('heroicon-o-identification')->schema([
                    $guide('token'),
                    $number('waba_id', 'ID da conta do WhatsApp Business'),
                    $secret('access_token', 'Token do usuário do sistema'),
                ]),
                Step::make('Conectar')->icon('heroicon-o-link')->schema([$guide('connect')]),
            ])->submitAction(new HtmlString(Blade::render(
                '<x-filament::button type="submit" icon="heroicon-o-link" wire:target="connect">Conectar</x-filament::button>'
            ))),
        ])->statePath('data');
    }

    public function connect(): void
    {
        $setting = MetaSetting::current();
        $setting->fill($this->form->getState());
        if ($setting->isDirty('waba_id')) {
            $setting->fill(['connected_at' => null, 'webhook_at' => null, 'last_event_at' => null, 'synced_at' => null, 'account_name' => null]);
        }
        $setting->save();
        $this->data['app_secret'] = $this->data['access_token'] = null;

        try {
            $client = new MetaClient($setting);
            $name = $client->accountName();
            $total = TemplateManager::sync();
            $setting->refresh()->update(['account_name' => $name, 'connected_at' => now()]);
        } catch (\Throwable $e) {
            $setting->update(['connected_at' => null]);
            Notification::make()->title('Não foi possível conectar')->body($e->getMessage())->danger()->persistent()->send();
            return;
        }
        Notification::make()->title('App conectado')->body("Conta: {$name}. Modelos encontrados: {$total}.")->success()->send();

        $this->activateWebhook($client, $setting);
    }

    private function activateWebhook(MetaClient $client, MetaSetting $setting): void
    {
        $url = route('meta.webhook');
        if (!str_starts_with($url, 'https://')) {
            Notification::make()->title('Aviso imediato não ativado')
                ->body('A Meta só alcança endereços https publicados. Até lá, a situação é conferida a cada 5 minutos.')->warning()->persistent()->send();
            return;
        }

        try {
            $client->subscribeAccount();
            $client->setWebhook($url);
            $setting->update(['webhook_at' => now()]);
            Notification::make()->title('Aviso imediato ativado')->success()->send();
        } catch (\Throwable $e) {
            Notification::make()->title('Aviso imediato não ativado')
                ->body($e->getMessage() . ' Siga "Ativar o aviso imediato à mão", nesta página. Até lá, a situação é conferida a cada 5 minutos.')
                ->warning()->persistent()->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('templates')->label('Modelos de mensagem')->icon('heroicon-o-document-text')
                ->url(MetaTemplateResource::getUrl())->visible(fn () => (bool) MetaSetting::current()->connected_at),
        ];
    }

    protected function getViewData(): array
    {
        return ['setting' => MetaSetting::current(), 'webhookUrl' => route('meta.webhook')];
    }
}
