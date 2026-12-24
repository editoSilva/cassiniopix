<?php

namespace App\Filament\Pages;
use App\Models\GamesKey;
use Filament\Actions\Action;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Exceptions\Halt;
use Illuminate\Support\Facades\Artisan;

class GamesKeyPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static string $view = 'filament.pages.games-key-page';

    protected static ?string $title = 'API';

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public ?array $data = [];
    public ?GamesKey $setting;

    public function mount(): void
    {
        $gamesKey = GamesKey::first();
        if (!empty($gamesKey)) {
            $this->setting = $gamesKey;
            $this->form->fill($this->setting->only(['playfiver_code', 'playfiver_rtp', 'clones_enabled', 'originals_enabled', 'ggr_limit', 'ggr_limit_period']));
        } else {
            $this->form->fill(['clones_enabled' => true, 'originals_enabled' => true, 'ggr_limit_period' => 'daily']);
        }
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('API')
                    ->description('Chaves do seu agente na PlayFiver. O token e o secret atuais não são exibidos: deixe em branco para manter.')
                    ->schema([
                        TextInput::make('playfiver_code')
                            ->label('Agent Code')
                            ->placeholder('Digite aqui o código do agente')
                            ->maxLength(191),
                        TextInput::make('playfiver_token')
                            ->label('Agent Token')
                            ->placeholder(fn () => GamesKey::first()?->playfiver_token ? 'Já cadastrado' : 'Digite aqui o token do agente')
                            ->password()
                            ->autocomplete('new-password')
                            ->dehydrateStateUsing(fn (?string $state) => trim((string) $state))
                            ->dehydrated(fn (?string $state) => filled($state))
                            ->maxLength(191),
                        TextInput::make('playfiver_secret')
                            ->label('Agent Secret')
                            ->placeholder(fn () => GamesKey::first()?->playfiver_secret ? 'Já cadastrado' : 'Digite aqui o secret do agente')
                            ->password()
                            ->autocomplete('new-password')
                            ->dehydrateStateUsing(fn (?string $state) => trim((string) $state))
                            ->dehydrated(fn (?string $state) => filled($state))
                            ->maxLength(191),
                        TextInput::make('playfiver_rtp')
                            ->label('RTP dos usuários (10 a 95)')
                            ->placeholder('Digite o RTP dos usuários, de 10 a 95')
                            ->rules(['required', 'integer', 'between:10,95', 'regex:/^\d+$/']),
                    ])->columns(2),
                Section::make('Tipos de jogos no site')
                    ->description('Desligar esconde os jogos e impede que sejam abertos. O status de cada jogo não muda, então ao ligar de novo tudo volta como estava.')
                    ->schema([
                        Toggle::make('clones_enabled')
                            ->label('Jogos clones')
                            ->helperText('Usam a "Carteira PlayFiver (Slots)". São cópias não licenciadas: confirme com seu jurídico.'),
                        Toggle::make('originals_enabled')
                            ->label('Jogos oficiais')
                            ->helperText('Provedores "OFICIAL". Usam as carteiras oficiais, cada uma com crédito próprio.'),
                    ])->columns(2),
                Section::make('Controle de GGR')
                    ->description('GGR é o total apostado menos os prêmios pagos, somando todos os jogos da PlayFiver, inclusive apostas com bônus e contas de influencer. Ao atingir o limite, o Dashboard mostra um aviso: nenhum jogo é bloqueado.')
                    ->schema([
                        TextInput::make('ggr_limit')
                            ->label('Limite de GGR')
                            ->prefix('R$')
                            ->placeholder('Sem limite')
                            ->helperText('Deixe em branco para não ter limite.')
                            ->numeric()
                            ->minValue(0.01)
                            ->maxValue(999999999),
                        Select::make('ggr_limit_period')
                            ->label('Período')
                            ->options(['daily' => 'Diário (zera à meia-noite)', 'monthly' => 'Mensal (zera no dia 1º)'])
                            ->selectablePlaceholder(false)
                            ->required(),
                    ])->columns(2),
            ])
            ->statePath('data');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sync')
                ->label('Buscar jogos na PlayFiver')
                ->icon('heroicon-o-arrow-path')
                ->requiresConfirmation()
                ->modalDescription('Atualiza os jogos cadastrados e, se os clones estiverem ligados, adiciona os clones novos. Jogos que saíram do catálogo são desativados. Salve as opções antes. Pode levar alguns minutos.')
                ->action(function () {
                    set_time_limit(300);
                    $ok = Artisan::call('playfiver:sync') === 0;
                    Notification::make()
                        ->title($ok ? 'Jogos atualizados' : 'Não foi possível buscar os jogos')
                        ->body(trim(Artisan::output()))
                        ->status($ok ? 'success' : 'danger')
                        ->send();
                }),
        ];
    }

    public function submit(): void
    {
        try {
            if (env('APP_DEMO')) {
                Notification::make()
                    ->title('Atenção')
                    ->body('Você não pode realizar esta alteração na versão demo')
                    ->danger()
                    ->send();
                return;
            }

            $data = $this->form->getState();
            $setting = GamesKey::first();
            if (!empty($setting)) {
                if ($setting->update($data)) {
                    Notification::make()
                        ->title('Chaves Alteradas')
                        ->body('Suas chaves foram alteradas com sucesso!')
                        ->success()
                        ->send();
                }
            } else {
                if (GamesKey::create($data)) {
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
}
