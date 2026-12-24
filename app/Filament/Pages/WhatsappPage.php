<?php

namespace App\Filament\Pages;

use App\Models\WhatsappMessage;
use App\Models\WhatsappSetting;
use App\Services\Whatsapp\EvolutionClient;
use App\Services\Whatsapp\WhatsappOutbox;
use Filament\Actions\Action;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Actions\BulkAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class WhatsappPage extends Page implements HasTable
{
    use InteractsWithForms, InteractsWithTable;

    protected static ?string $title = 'WhatsApp';

    protected static ?string $slug = 'whatsapp';

    protected static string $view = 'filament.pages.whatsapp-page';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public function mount(): void
    {
        // A chave é "hidden" no modelo: o campo abre vazio e só muda se for preenchido
        $this->form->fill(WhatsappSetting::current()->attributesToArray());
    }

    public function form(Form $form): Form
    {
        $setting = WhatsappSetting::current();

        return $form
            ->schema([
                Section::make('Conexão com a Evolution API')->schema([
                    Toggle::make('enabled')->label('Ativar envio de mensagens')->columnSpanFull(),
                    TextInput::make('base_url')->label('URL da Evolution API')->placeholder('https://evolution.seudominio.com')
                        ->url()->maxLength(191),
                    TextInput::make('instance')->label('Nome da instância')->maxLength(191),
                    TextInput::make('api_key')->label('Chave (apikey)')->password()->revealable()
                        ->placeholder($setting->api_key ? 'Já cadastrada. Preencha só para trocar' : 'Digite a chave')
                        ->dehydrated(fn ($state) => filled($state)),
                    Select::make('api_version')->label('Versão')->options(['v2' => 'v2', 'v1' => 'v1'])->required()->selectablePlaceholder(false),
                    TextInput::make('per_minute')->label('Mensagens por minuto')->integer()->minValue(1)->maxValue(20)->required()
                        ->helperText('Quanto mais alto, maior o risco de o WhatsApp bloquear o número.'),
                ])->columns(2),
                Section::make('Aviso de depósito confirmado')->schema([
                    Toggle::make('deposit_enabled')->label('Avisar o jogador quando o depósito for confirmado'),
                    Textarea::make('deposit_template')->label('Mensagem')->rows(4)->required()->maxLength(1000)
                        ->helperText('Use {nome} e {valor}. O bônus, se houver, é acrescentado no final.'),
                ]),
                Section::make('Autorização para promoções')->schema([
                    Toggle::make('invite_enabled')->label('Convidar no aviso de depósito: "responda PROMO"')
                        ->helperText('Ligue só depois de configurar o webhook abaixo.'),
                    Placeholder::make('webhook')->label('Webhook para cadastrar na instância, com o evento MESSAGES_UPSERT')
                        ->content(route('whatsapp.webhook', ['token' => $setting->webhook_token]))
                        ->helperText('Com ele, quem responde PROMO passa a receber promoções e quem responde SAIR deixa de receber. Não divulgue este endereço.'),
                ]),
            ])
            ->statePath('data');
    }

    public function submit(): void
    {
        $setting = WhatsappSetting::current();
        $setting->fill($this->form->getState());

        if ($setting->enabled && !$setting->isConfigured()) {
            Notification::make()->title('Preencha a URL, a chave e a instância para ativar')->danger()->send();
            return;
        }

        $setting->save();
        $this->data['api_key'] = null;
        Notification::make()->title('Configurações salvas')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')
                ->label('Testar conexão')
                ->icon('heroicon-o-signal')
                ->color('info')
                ->action(function () {
                    try {
                        $state = (new EvolutionClient(WhatsappSetting::current()))->state();
                        $state === 'open'
                            ? Notification::make()->title('WhatsApp conectado')->success()->send()
                            : Notification::make()->title('A Evolution respondeu, mas o WhatsApp não está conectado')
                                ->body("Estado: {$state}. Leia o QR Code na Evolution.")->warning()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Falha na conexão')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('test_message')
                ->label('Enviar teste')
                ->icon('heroicon-o-paper-airplane')
                ->color('gray')
                ->modalDescription('Envia agora uma mensagem de teste, com as configurações salvas.')
                ->form([TextInput::make('phone')->label('Telefone com DDD')->tel()->required()])
                ->action(function (array $data) {
                    try {
                        $phone = WhatsappOutbox::normalizePhone($data['phone'])
                            ?? throw new \RuntimeException('Telefone inválido. Use DDD e número.');
                        (new EvolutionClient(WhatsappSetting::current()))->send($phone, 'Mensagem de teste do painel.');
                        Notification::make()->title('Mensagem enviada')->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Não foi possível enviar')->body($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Mensagens')
            ->query(WhatsappMessage::query()->with('user'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Data')->dateTime('d/m/Y H:i'),
                TextColumn::make('user.name')->label('Jogador')->placeholder('-'),
                TextColumn::make('phone')->label('Telefone')->searchable(),
                TextColumn::make('kind')->label('Tipo')->formatStateUsing(fn (string $state) => WhatsappMessage::KINDS[$state] ?? $state),
                TextColumn::make('status')->label('Situação')->badge()
                    ->formatStateUsing(fn (string $state) => WhatsappMessage::STATUSES[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'sent' => 'success',
                        'failed' => 'danger',
                        'canceled' => 'gray',
                        default => 'warning',
                    }),
                TextColumn::make('error')->label('Motivo')->placeholder('-')->limit(60)->tooltip(fn ($state) => $state),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(WhatsappMessage::STATUSES),
                SelectFilter::make('kind')->label('Tipo')->options(WhatsappMessage::KINDS),
            ])
            ->bulkActions([
                BulkAction::make('retry')->label('Reenviar as que falharam')->icon('heroicon-o-arrow-path')
                    ->requiresConfirmation()
                    ->action(fn (Collection $records) => WhatsappMessage::whereKey($records->modelKeys())
                        ->where('status', 'failed')->update(['status' => 'pending', 'error' => null]))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('cancel')->label('Cancelar as que estão na fila')->icon('heroicon-o-x-mark')->color('danger')
                    ->requiresConfirmation()
                    ->action(fn (Collection $records) => WhatsappMessage::whereKey($records->modelKeys())
                        ->where('status', 'pending')->update(['status' => 'canceled', 'error' => 'Cancelada no painel']))
                    ->deselectRecordsAfterCompletion(),
            ])
            ->emptyStateHeading('Nenhuma mensagem ainda');
    }
}
