<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MetaCampaignResource\Pages;
use App\Models\ContactList;
use App\Models\MetaCampaign;
use App\Models\MetaSetting;
use App\Models\MetaTemplate;
use App\Services\Meta\CampaignSender;
use App\Services\Meta\MetaClient;
use App\Services\Meta\TemplateComponents;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\ActionsPosition;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;

class MetaCampaignResource extends Resource
{
    protected static ?string $model = MetaCampaign::class;

    protected static ?string $slug = 'disparos';

    protected static ?string $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?string $navigationLabel = 'Disparos em massa';

    protected static ?string $modelLabel = 'disparo';

    protected static ?string $pluralModelLabel = 'Disparos em massa';

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            TextInput::make('name')->label('Nome do disparo')->required()->maxLength(100),
            Select::make('contact_list_id')->label('Lista')->required()->searchable()
                ->options(fn () => ContactList::withCount('contacts')->latest('id')->get()
                    ->mapWithKeys(fn ($list) => [$list->id => "{$list->name} ({$list->contacts_count} contatos)"])),
            Select::make('phone_number_id')->label('Número que envia')->required()->options(fn () => self::phoneNumbers())
                ->helperText('Os números da conta conectada em WhatsApp oficial (Meta).'),
            TextInput::make('per_minute')->label('Mensagens por minuto')->integer()->minValue(1)->maxValue(60)->default(20)->required()
                ->helperText('Sai das 9h às 21h. Comece baixo: a Meta limita contas novas e pausa números com muitas denúncias.'),
            Select::make('meta_template_id')->label('Modelo aprovado')->required()->live()->columnSpanFull()
                ->options(fn () => MetaTemplate::where('status', 'APPROVED')->get()
                    ->filter(fn ($template) => TemplateComponents::isEditable($template))
                    ->mapWithKeys(fn ($template) => [$template->id => "{$template->name} ({$template->language})"])),
            Placeholder::make('preview')->label('Mensagem')->columnSpanFull()->visible(fn (Get $get) => (bool) $get('meta_template_id'))
                ->content(fn (Get $get) => ($template = MetaTemplate::find($get('meta_template_id')))
                    ? new HtmlString(view('filament.pages.meta-template-preview', ['template' => $template])->render()) : null),
            Group::make()->columns(2)->columnSpanFull()->schema(fn (Get $get) => array_merge(...array_map(fn (int $number) => [
                Select::make("source_{$number}")->label('{{' . $number . '}} vem de')->options(CampaignSender::SOURCES)->required()->live(),
                TextInput::make("text_{$number}")->label('Texto de {{' . $number . '}}')->required()->maxLength(200)
                    ->visible(fn (Get $get) => $get("source_{$number}") === 'fixo'),
            ], self::variables($get('meta_template_id'))) ?: [[]])),
        ])->columns(2);
    }

    /** @return int[] */
    public static function variables(mixed $templateId): array
    {
        return TemplateComponents::variables(MetaTemplate::find($templateId)?->component('BODY')['text'] ?? '');
    }

    private static function phoneNumbers(): array
    {
        try {
            $setting = MetaSetting::current();

            return Cache::remember("meta-numeros:{$setting->waba_id}", 300, fn () => (new MetaClient($setting))->phoneNumbers());
        } catch (\RuntimeException) {
            return [];
        }
    }

    public static function table(Table $table): Table
    {
        $count = fn (array $statuses) => fn (Builder $query) => $query->whereIn('status', $statuses);

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['template', 'contactList'])->withCount([
                'messages',
                'messages as pending_count' => $count(['pending', 'sending']),
                'messages as sent_count' => $count(['sent', 'delivered', 'read']),
                'messages as delivered_count' => $count(['delivered', 'read']),
                'messages as read_count' => $count(['read']),
                'messages as failed_count' => $count(['failed']),
                'messages as skipped_count' => $count(['skipped']),
            ]))
            ->defaultSort('id', 'desc')
            ->poll('15s')
            ->emptyStateHeading('Nenhum disparo')
            ->emptyStateDescription('Você precisa de um modelo aprovado e de uma lista de contatos.')
            ->columns([
                TextColumn::make('name')->label('Disparo')->searchable()->wrap()
                    ->description(fn (MetaCampaign $record) => ($record->template?->name ?? 'modelo apagado') . ' · ' . ($record->contactList?->name ?? 'lista apagada')),
                TextColumn::make('status')->label('Situação')->badge()
                    ->formatStateUsing(fn (string $state) => MetaCampaign::STATUSES[$state][0] ?? $state)
                    ->color(fn (string $state) => MetaCampaign::STATUSES[$state][1] ?? 'gray')
                    ->description(fn (MetaCampaign $record) => $record->status === 'paused' ? $record->note : null)->wrap(),
                TextColumn::make('messages_count')->label('Total'),
                TextColumn::make('pending_count')->label('Na fila'),
                TextColumn::make('sent_count')->label('Enviadas'),
                TextColumn::make('delivered_count')->label('Entregues'),
                TextColumn::make('read_count')->label('Lidas'),
                TextColumn::make('failed_count')->label('Falhas'),
                TextColumn::make('skipped_count')->label('Fora')->tooltip('Pediram para sair, conta bloqueada ou sem valor na planilha'),
                TextColumn::make('created_at')->label('Criado em')->dateTime('d/m/Y H:i')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                Action::make('problems')->label('Ver falhas')->icon('heroicon-o-exclamation-triangle')->color('gray')
                    ->visible(fn (MetaCampaign $record) => $record->failed_count + $record->skipped_count > 0)
                    ->modalHeading('Por que não chegou')
                    ->modalContent(fn (MetaCampaign $record) => view('filament.pages.line-list', [
                        'lines' => $record->messages()->whereIn('status', ['failed', 'skipped'])->selectRaw('error, COUNT(*) AS total')
                            ->groupBy('error')->orderByDesc('total')->limit(20)->get()->map(fn ($row) => "{$row->total} × {$row->error}"),
                    ]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Fechar'),
                self::changeStatus('pause', 'Pausar', 'heroicon-o-pause', 'warning', ['running'], 'paused'),
                self::changeStatus('resume', 'Continuar', 'heroicon-o-play', 'success', ['paused'], 'running'),
                self::changeStatus('cancel', 'Cancelar', 'heroicon-o-x-mark', 'danger', ['running', 'paused'], 'canceled')
                    ->requiresConfirmation()->modalDescription('Quem ainda está na fila não recebe. Não dá para desfazer.'),
            ], position: ActionsPosition::BeforeColumns);
    }

    private static function changeStatus(string $name, string $label, string $icon, string $color, array $from, string $to): Action
    {
        return Action::make($name)->label($label)->icon($icon)->color($color)
            ->visible(fn (MetaCampaign $record) => in_array($record->status, $from, true))
            ->action(fn (MetaCampaign $record) => MetaCampaign::whereKey($record->id)->whereIn('status', $from)->update(['status' => $to, 'note' => null]));
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMetaCampaigns::route('/')];
    }
}
