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
use Livewire\Attributes\Locked;

class WhatsappPage extends Page implements HasTable
{
    use InteractsWithForms, InteractsWithTable;

    protected static ?string $title = 'WhatsApp';

    protected static ?string $slug = 'whatsapp';

    protected static string $view = 'filament.pages.whatsapp-page';

    /** O QR Code expira: depois deste número de atualizações (5 em 5 segundos) a página para de pedir outro */
    private const MAX_POLLS = 36;

    public ?array $data = [];

    public string $instanceName = '';

    #[Locked]
    public ?string $connection = null;

    #[Locked]
    public ?string $qrCode = null;

    #[Locked]
    public bool $connecting = false;

    #[Locked]
    public int $polls = 0;

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public function mount(): void
    {
        // A chave é "hidden" no modelo: o campo abre vazio e só muda se for preenchido
        $setting = WhatsappSetting::current();
        $this->form->fill([
            ...$setting->attributesToArray(),
            'base_url' => $setting->credential('base_url'),
        ]);
        $this->instanceName = (string) $setting->instance;
    }

    public function form(Form $form): Form
    {
        $setting = WhatsappSetting::current();
        $inEnv = fn (string $field): bool => (bool) config("services.evolution.{$field}");

        return $form
            ->schema([
                Section::make('Conexão com a Evolution API')->description('Campos definidos no .env aparecem bloqueados.')->schema([
                    Toggle::make('enabled')->label('Ativar envio de mensagens')->columnSpanFull(),
                    TextInput::make('base_url')->label('URL da Evolution API')->placeholder('https://evolution.seudominio.com')
                        ->url()->maxLength(191)->disabled($inEnv('base_url')),
                    TextInput::make('api_key')->label('Chave global (apikey)')->password()->revealable()
                        ->disabled($inEnv('api_key'))
                        ->placeholder(match (true) {
                            $inEnv('api_key') => 'Definida no .env',
                            (bool) $setting->api_key => 'Já cadastrada. Preencha só para trocar',
                            default => 'Digite a chave',
                        })
                        ->dehydrated(fn ($state) => filled($state)),
                    Select::make('api_version')->label('Versão')->options(['v2' => 'v2', 'v1' => 'v1'])->required()->selectablePlaceholder(false),
                    TextInput::make('per_minute')->label('Mensagens por minuto')->integer()->minValue(1)->maxValue(20)->required()
                        ->helperText('Quanto mais alto, maior o risco de o WhatsApp bloquear o número.'),
                ])->columns(2),
                Section::make('Boas-vindas')->schema([
                    Toggle::make('welcome_enabled')->label('Enviar uma mensagem para quem acabou de se cadastrar'),
                    Textarea::make('welcome_template')->label('Mensagem')->rows(4)->required()->maxLength(1000)
                        ->helperText('Use {nome} e {site}. Cada número recebe uma única vez.'),
                ]),
                Section::make('Aviso de depósito confirmado')->schema([
                    Toggle::make('deposit_enabled')->label('Avisar o jogador quando o depósito for confirmado'),
                    Textarea::make('deposit_template')->label('Mensagem')->rows(4)->required()->maxLength(1000)
                        ->helperText('Use {nome} e {valor}. O bônus, se houver, é acrescentado no final.'),
                ]),
                Section::make('Autorização para promoções')->schema([
                    Toggle::make('invite_enabled')->label('Convidar nas boas-vindas e no aviso de depósito: "responda PROMO"')
                        ->helperText('A IA e as promoções só alcançam quem respondeu PROMO. Ligue depois de configurar o webhook.'),
                    Placeholder::make('webhook')->label('Webhook (evento MESSAGES_UPSERT)')
                        ->content(route('whatsapp.webhook', ['token' => $setting->webhook_token]))
                        ->helperText('É cadastrado sozinho quando a instância é criada por aqui. Com ele, quem responde PROMO passa a receber promoções e quem responde SAIR deixa de receber. Não divulgue este endereço.'),
                ]),
            ])
            ->statePath('data');
    }

    public function submit(): void
    {
        if ($this->persist()) {
            Notification::make()->title('Configurações salvas')->success()->send();
        }
    }

    private function persist(): bool
    {
        $setting = WhatsappSetting::current();
        $setting->fill($this->form->getState());

        if ($setting->enabled && !$setting->isConfigured()) {
            Notification::make()->title('Preencha a URL e a chave e crie a conexão antes de ativar')->danger()->send();
            return false;
        }

        $setting->save();
        $this->data['api_key'] = null;

        return true;
    }

    /** Chamado quando a página termina de abrir, para uma Evolution fora do ar não travar a tela */
    public function loadConnection(): void
    {
        $setting = WhatsappSetting::current();
        if (!$setting->isConfigured()) {
            return;
        }

        try {
            $this->connection = (new EvolutionClient($setting))->state();
        } catch (\Throwable $e) {
            $this->connection = $e->getCode() === 404 ? 'missing' : 'error';
        }
    }

    /** Cria a instância, se ela ainda não existir, e mostra o QR Code */
    public function connect(): void
    {
        $this->validate(
            ['instanceName' => ['required', 'string', 'max:100']],
            ['instanceName.required' => 'Digite um nome para a conexão.', 'instanceName.max' => 'Use até 100 caracteres.'],
        );
        WhatsappSetting::current()->update(['instance' => trim($this->instanceName)]);
        if (!$this->persist()) {
            return;
        }

        try {
            $client = new EvolutionClient(WhatsappSetting::current());
            $this->loadConnection();

            if ($this->connection === 'open') {
                Notification::make()->title('Este WhatsApp já está conectado')->success()->send();
                return;
            }

            if ($this->connection === 'missing') {
                $this->qrCode = $client->create();
                $this->registerWebhook($client);
            } else {
                $this->qrCode = $client->connect();
            }
            $this->connection = 'connecting';
            $this->connecting = true;
            $this->polls = 0;
        } catch (\Throwable $e) {
            $this->stopConnecting();
            Notification::make()->title('Não foi possível conectar')->body($e->getMessage())->danger()->send();
        }
    }

    public function refreshQrCode(): void
    {
        if (!$this->connecting) {
            return;
        }

        try {
            $client = new EvolutionClient(WhatsappSetting::current());
            $this->connection = $client->state();

            if ($this->connection === 'open') {
                $this->stopConnecting();
                $enabled = WhatsappSetting::current()->enabled;
                Notification::make()->title('WhatsApp conectado')
                    ->body($enabled ? null : 'Falta ligar "Ativar envio de mensagens" e salvar.')->success()->send();
                return;
            }
            if (++$this->polls >= self::MAX_POLLS) {
                $this->stopConnecting();
                Notification::make()->title('O QR Code expirou')->body('Clique em "Conectar WhatsApp" para gerar outro.')->warning()->send();
                return;
            }

            $this->qrCode = $client->connect() ?? $this->qrCode;
        } catch (\Throwable $e) {
            $this->stopConnecting();
            Notification::make()->title('Falha ao atualizar o QR Code')->body($e->getMessage())->danger()->send();
        }
    }

    public function stopConnecting(): void
    {
        $this->connecting = false;
        $this->qrCode = null;
    }

    private function registerWebhook(EvolutionClient $client): void
    {
        $url = route('whatsapp.webhook', ['token' => WhatsappSetting::current()->webhook_token]);

        try {
            $client->setWebhook($url);
            in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1'], true)
                ? Notification::make()->title('Webhook cadastrado com endereço local')
                    ->body('A Evolution só alcança este site se ele estiver publicado. Em produção, confira o APP_URL.')->warning()->send()
                : Notification::make()->title('Webhook configurado')->success()->send();
        } catch (\Throwable $e) {
            Notification::make()->title('O webhook não foi configurado')->body($e->getMessage())->danger()->persistent()->send();
        }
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
                        $this->connection = $state = (new EvolutionClient(WhatsappSetting::current()))->state();
                        $state === 'open'
                            ? Notification::make()->title('WhatsApp conectado')->success()->send()
                            : Notification::make()->title('A Evolution respondeu, mas o WhatsApp não está conectado')
                                ->body("Estado: {$state}. Use o botão \"Conectar WhatsApp\".")->warning()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Falha na conexão')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('webhook')
                ->label('Configurar webhook')
                ->icon('heroicon-o-link')
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Só é preciso para uma instância que já existia. Se outro sistema usa o webhook desta instância, ele deixa de receber os avisos.')
                ->action(function () {
                    try {
                        $this->registerWebhook(new EvolutionClient(WhatsappSetting::current()));
                    } catch (\Throwable $e) {
                        Notification::make()->title('Não foi possível configurar')->body($e->getMessage())->danger()->send();
                    }
                }),
            Action::make('logout')
                ->label('Desconectar')
                ->icon('heroicon-o-arrow-right-on-rectangle')
                ->color('danger')
                ->visible(fn () => $this->connection === 'open')
                ->requiresConfirmation()
                ->modalDescription('O número sai desta instância. Para voltar a enviar, será preciso ler um novo QR Code.')
                ->action(function () {
                    try {
                        (new EvolutionClient(WhatsappSetting::current()))->logout();
                        $this->connection = 'close';
                        Notification::make()->title('WhatsApp desconectado')->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Não foi possível desconectar')->body($e->getMessage())->danger()->send();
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
