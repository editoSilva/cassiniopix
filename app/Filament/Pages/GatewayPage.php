<?php

namespace App\Filament\Pages;

use App\Models\Gateway;
use App\Services\Gateways\DigitoPayClient;
use App\Services\Gateways\DigitoPayException;
use Filament\Actions\Action;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Jackiedo\DotenvEditor\Facades\DotenvEditor;

class GatewayPage extends Page
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static string $view = 'filament.pages.gateway-page';

    public ?array $data = [];
    public Gateway $setting;

    /**
     * @dev @victormsalatiel
     * @return bool
     */
    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    /**
     * @return void
     */
    public function mount(): void
    {
        $gateway = Gateway::first();
        if(!empty($gateway)) {
            $this->setting = $gateway;
            $data = $this->setting->toArray();
            if(!$gateway->digitoPayIsConfigured()) {
                $data['digitopay_cliente_id'] = $data['digitopay_cliente_secret'] = null;
            }
            $this->form->fill($data);
        } else {
            $this->form->fill();
        }
    }

    /**
     * @param Form $form
     * @return Form
     */
    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('DigitoPay (gateway principal)')
                    ->description('Todos os depósitos e saques por Pix passam por ele. Endereço de aviso (webhook): ' . route('digitopay.callback'))
                    ->schema([
                        TextInput::make('digitopay_cliente_id')
                            ->label('Client ID')
                            ->placeholder('Digite o client ID')
                            ->requiredWith('digitopay_cliente_secret')
                            ->maxLength(191)
                            ->columnSpanFull(),
                        TextInput::make('digitopay_cliente_secret')
                            ->label('Client Secret')
                            ->placeholder('Digite o client secret')
                            ->password()
                            ->revealable()
                            ->requiredWith('digitopay_cliente_id')
                            ->maxLength(191)
                            ->columnSpanFull(),
                    ]),
                Section::make('SilverPay / SuitPay (desativado)')
                    ->description('Gateway antigo. Estas chaves não são mais usadas.')
                    ->collapsed()
                    ->schema([
                        TextInput::make('suitpay_uri')
                            ->label('Client URI')
                            ->placeholder('Digite a url da api')
                            ->maxLength(191)
                            ->columnSpanFull(),
                        TextInput::make('suitpay_cliente_id')
                            ->label('Client ID')
                            ->placeholder('Digite o client ID')
                            ->maxLength(191)
                            ->columnSpanFull(),
                        TextInput::make('suitpay_cliente_secret')
                            ->label('Client Secret')
                            ->placeholder('Digite o client secret')
                            ->maxLength(191)
                            ->columnSpanFull(),
                    ])
            ])
            ->statePath('data');
    }


    /**
     * @return void
     */
    public function submit(): void
    {
        try {
            if(env('APP_DEMO')) {
                Notification::make()
                    ->title('Atenção')
                    ->body('Você não pode realizar está alteração na versão demo')
                    ->danger()
                    ->send();
                return;
            }

            $data = $this->form->getState();
            $data['digitopay_uri'] = config('digitopay.base_url');

            $setting = Gateway::first();
            if(!empty($setting)) {
                if($setting->update($data)) {
                    Notification::make()
                        ->title('Chaves Alteradas')
                        ->body('Suas chaves foram alteradas com sucesso!')
                        ->success()
                        ->send();
                }
            } else {
                if(Gateway::create($data)) {
                    Notification::make()
                        ->title('Chaves Criadas')
                        ->body('Suas chaves foram criadas com sucesso!')
                        ->success()
                        ->send();
                }
            }


        } catch (Halt $exception) {
            Notification::make()
                ->title('Erro ao alterar dados!')
                ->body('Erro ao alterar dados!')
                ->danger()
                ->send();
        }
    }

    /**
     * @return array
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('test_digitopay')
                ->label('Testar conexão')
                ->icon('heroicon-o-signal')
                ->color('info')
                ->action(function (DigitoPayClient $client) {
                    try {
                        $client->testLogin();
                        Notification::make()->title('DigitoPay conectada')->body('As chaves salvas foram aceitas.')->success()->send();
                    } catch (DigitoPayException $e) {
                        Notification::make()->title('Falha na conexão')->body($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}