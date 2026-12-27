<?php

namespace App\Filament\Pages;

use App\Models\AiDecision;
use App\Models\AiSetting;
use App\Services\Ai\OpenAiClient;
use App\Services\Ai\PlayerAdvisor;
use App\Services\Whatsapp\WhatsappOutbox;
use Filament\Actions\Action as PageAction;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class AiPage extends Page implements HasTable
{
    use InteractsWithForms, InteractsWithTable;

    protected static ?string $title = 'IA de relacionamento';

    protected static ?string $slug = 'ia';

    protected static string $view = 'filament.pages.ai-page';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public function getSubheading(): ?string
    {
        return 'De hora em hora, das 9h às 20h, a IA avalia quem autorizou promoções e decide quem precisa de uma mensagem.';
    }

    public function mount(): void
    {
        $this->form->fill(AiSetting::current()->attributesToArray());
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Configuração')->schema([
                    Toggle::make('enabled')->label('Ativar a IA'),
                    Toggle::make('auto_send')->label('Enviar sem aprovação')
                        ->helperText('Desligado, cada mensagem espera sua aprovação na lista abaixo.'),
                    TextInput::make('api_key')->label('Chave da OpenAI')->password()->revealable()
                        ->disabled((bool) config('services.openai.api_key'))
                        ->placeholder(match (true) {
                            (bool) config('services.openai.api_key') => 'Definida no .env',
                            (bool) AiSetting::current()->api_key => 'Já cadastrada. Preencha só para trocar',
                            default => 'sk-...',
                        })
                        ->dehydrated(fn ($state) => filled($state)),
                    Select::make('model')->label('Modelo')->options(AiSetting::MODELS)->required()->selectablePlaceholder(false),
                    TextInput::make('daily_limit')->label('Avaliações por dia')->integer()->minValue(1)->maxValue(200)->required()
                        ->helperText('Limita o custo. São até 15 por hora.'),
                    TextInput::make('cooldown_days')->label('Dias entre avaliações do mesmo jogador')->integer()->minValue(3)->maxValue(90)->required()
                        ->helperText('Também conta a partir da última promoção que ele recebeu.'),
                    TextInput::make('loss_limit')->label('Não estimular quem perdeu, em 30 dias')->prefix('R$')->numeric()->minValue(1)->required()
                        ->helperText('Compara depósitos menos saques. Quem faz 5 ou mais depósitos no mesmo dia também fica de fora.'),
                    Textarea::make('instructions')->label('Orientações extras para a IA')->rows(3)->maxLength(1500)->columnSpanFull()
                        ->placeholder('Ex.: use um tom descontraído e cite o atendimento pelo chat do site.'),
                ])->columns(2),
            ])
            ->statePath('data');
    }

    public function submit(): void
    {
        $setting = AiSetting::current();
        $setting->fill($this->form->getState());
        if ($setting->enabled && !$setting->key()) {
            Notification::make()->title('Cadastre a chave da OpenAI para ativar')->danger()->send();
            return;
        }

        $setting->save();
        $this->data['api_key'] = null;
        Notification::make()->title('Configurações salvas')->success()->send();
    }

    protected function getHeaderActions(): array
    {
        return [
            PageAction::make('test')
                ->label('Testar chave')
                ->icon('heroicon-o-signal')
                ->color('info')
                ->action(function () {
                    try {
                        (new OpenAiClient(AiSetting::current()))->test();
                        Notification::make()->title('OpenAI conectada')->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Falha na OpenAI')->body($e->getMessage())->danger()->send();
                    }
                }),
            PageAction::make('run')
                ->label('Avaliar agora')
                ->icon('heroicon-o-play')
                ->requiresConfirmation()
                ->modalDescription(fn () => 'Avalia até 5 jogadores agora. ' . (AiSetting::current()->auto_send
                    ? 'As mensagens aprovadas pela IA vão direto para a fila de envio.'
                    : 'Nada é enviado sem a sua aprovação.'))
                ->action(function (PlayerAdvisor $advisor) {
                    try {
                        $done = $advisor->run(5);
                        Notification::make()->title($done ? "{$done} jogadores avaliados" : 'Ninguém para avaliar agora')->success()->send();
                    } catch (\Throwable $e) {
                        Notification::make()->title('Não foi possível avaliar')->body($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }

    /** @return array<string, string|int> */
    public function results(): array
    {
        $since = now()->subDays(30);
        $sent = DB::table('ai_decisions')
            ->join('whatsapp_messages', 'whatsapp_messages.id', '=', 'ai_decisions.whatsapp_message_id')
            ->where('whatsapp_messages.status', 'sent')
            ->where('whatsapp_messages.sent_at', '>=', $since);
        $deposits = (clone $sent)
            ->join('deposits', 'deposits.user_id', '=', 'ai_decisions.user_id')
            ->where('deposits.status', 1)
            ->whereColumn('deposits.paid_at', '>=', 'whatsapp_messages.sent_at')
            ->whereRaw('deposits.paid_at < whatsapp_messages.sent_at + INTERVAL 3 DAY')
            ->selectRaw('COUNT(DISTINCT ai_decisions.id) quantity, COALESCE(SUM(deposits.amount), 0) total')
            ->first();

        return [
            'Jogadores avaliados' => AiDecision::where('created_at', '>=', $since)->count(),
            'Mensagens enviadas' => $sent->count(),
            'Depositaram em até 3 dias' => (int) $deposits->quantity,
            'Valor desses depósitos' => \Helper::amountFormatDecimal($deposits->total),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Decisões da IA')
            ->query(AiDecision::query()->with(['user', 'message']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('Data')->dateTime('d/m/Y H:i'),
                TextColumn::make('user.email')->label('Jogador')->placeholder('-')->searchable(),
                TextColumn::make('action')->label('Decisão')->formatStateUsing(fn (string $state) => AiDecision::ACTIONS[$state] ?? $state),
                TextColumn::make('reason')->label('Motivo')->wrap()->limit(160),
                TextColumn::make('body')->label('Mensagem')->placeholder('-')->wrap()->limit(200),
                TextColumn::make('status')->label('Situação')->badge()
                    ->formatStateUsing(fn (string $state) => AiDecision::STATUSES[$state] ?? $state)
                    ->description(fn (AiDecision $record) => $record->note ?? $record->message?->error)
                    ->color(fn (string $state) => match ($state) {
                        'approved' => 'success',
                        'review' => 'warning',
                        'blocked' => 'danger',
                        default => 'gray',
                    }),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(AiDecision::STATUSES),
                SelectFilter::make('action')->label('Decisão')->options(AiDecision::ACTIONS),
            ])
            ->actions([
                Action::make('approve')
                    ->label('Aprovar')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->visible(fn (AiDecision $record) => $record->status === 'review')
                    ->fillForm(fn (AiDecision $record) => ['body' => $record->body])
                    ->form([
                        Textarea::make('body')->label('Mensagem')->rows(5)->required()->maxLength(500)
                            ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                                if (!PlayerAdvisor::isAllowed((string) $value)) {
                                    $fail('Sem números, valores, links, promessa de ganho ou urgência.');
                                }
                            })
                            ->helperText('O endereço do site, o aviso de maiores de 18 anos e a instrução SAIR são acrescentados no final.'),
                    ])
                    ->action(function (AiDecision $record, array $data) {
                        if ($obstacle = PlayerAdvisor::obstacle($record)) {
                            $record->update(['status' => 'discarded', 'note' => $obstacle]);
                            Notification::make()->title('Mensagem descartada')->body($obstacle)->warning()->send();
                            return;
                        }
                        $record->update(['body' => $data['body']]);
                        WhatsappOutbox::advice($record);
                        Notification::make()->title('Mensagem na fila')->success()->send();
                    }),
                Action::make('discard')
                    ->label('Descartar')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->visible(fn (AiDecision $record) => $record->status === 'review')
                    ->action(fn (AiDecision $record) => $record->update(['status' => 'discarded', 'note' => 'Descartada no painel'])),
            ])
            ->emptyStateHeading('Nenhuma avaliação ainda');
    }
}
