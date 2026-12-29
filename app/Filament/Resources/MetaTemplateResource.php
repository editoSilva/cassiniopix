<?php

namespace App\Filament\Resources;

use App\Filament\Resources\MetaTemplateResource\Pages;
use App\Models\MetaTemplate;
use App\Services\Meta\TemplateComponents;
use App\Services\Meta\TemplateManager;
use Filament\Forms\Components\Group;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class MetaTemplateResource extends Resource
{
    protected static ?string $model = MetaTemplate::class;

    protected static ?string $slug = 'modelos-whatsapp';

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?string $navigationLabel = 'Modelos de mensagem';

    protected static ?string $modelLabel = 'modelo';

    protected static ?string $pluralModelLabel = 'Modelos de mensagem';

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public static function form(Form $form): Form
    {
        $noVariable = fn () => fn (string $attribute, $value, \Closure $fail) => preg_match('/[{}]/', (string) $value)
            ? $fail('As variáveis só podem ser usadas no texto.') : null;

        return $form->schema([
            Section::make()->schema([
                TextInput::make('name')->label('Nome do modelo')->required()->maxLength(100)->disabledOn('edit')
                    ->placeholder('confirmacao_cadastro')->regex('/^[a-z0-9_]+$/')
                    ->validationMessages(['regex' => 'Use só letras minúsculas sem acento, números e _.'])
                    ->helperText('Só você vê. Letras minúsculas, números e _.'),
                Select::make('language')->label('Idioma')->options(MetaTemplate::LANGUAGES)->default('pt_BR')->required()
                    ->disabledOn('edit')->getOptionLabelUsing(fn ($value) => MetaTemplate::LANGUAGES[$value] ?? $value),
                Select::make('category')->label('Categoria')->options(MetaTemplate::CATEGORIES)->default('MARKETING')->required()
                    ->helperText('A Meta pode recusar ou trocar a categoria se o texto não combinar.')->columnSpanFull(),
            ])->columns(2),
            Section::make('Mensagem')->schema([
                TextInput::make('header')->label('Título (opcional)')->maxLength(60)->rule($noVariable),
                Textarea::make('body')->label('Texto')->required()->rows(6)->maxLength(1024)->live(onBlur: true)
                    ->helperText('Para trocar por pessoa, use {{1}}, {{2}}. Ex.: Olá, {{1}}! Seu cadastro foi confirmado.')
                    ->rule(fn () => fn (string $attribute, $value, \Closure $fail) => ($error = TemplateComponents::bodyError((string) $value)) ? $fail($error) : null),
                Group::make()->columns(2)
                    ->schema(fn (Get $get) => array_map(
                        fn (int $number) => TextInput::make("example_{$number}")->label('Exemplo para {{' . $number . '}}')->required()->maxLength(200)
                            ->helperText('A Meta usa para analisar. Não coloque dados de clientes.'),
                        array_slice(TemplateComponents::variables($get('body')), 0, 20)
                    )),
                TextInput::make('footer')->label('Rodapé (opcional)')->maxLength(60)->placeholder('Para não receber mais, responda SAIR')->rule($noVariable),
            ]),
            Section::make('Botões (opcional)')->schema([
                Repeater::make('buttons')->hiddenLabel()->defaultItems(0)->maxItems(10)->reorderable(false)->addActionLabel('Adicionar botão')
                    ->rule(fn () => function (string $attribute, $value, \Closure $fail) {
                        $types = array_count_values(array_filter(array_column((array) $value, 'type')));
                        if (($types['URL'] ?? 0) > 2 || ($types['PHONE_NUMBER'] ?? 0) > 1) {
                            $fail('Use no máximo 2 botões de link e 1 de ligação.');
                        }
                    })
                    ->schema([
                        Select::make('type')->label('Tipo')->required()->live()->default('URL')->selectablePlaceholder(false)
                            ->options(['URL' => 'Abrir link', 'QUICK_REPLY' => 'Resposta rápida', 'PHONE_NUMBER' => 'Ligar']),
                        TextInput::make('text')->label('Texto do botão')->required()->maxLength(40)->rule($noVariable),
                        TextInput::make('url')->label('Link')->required()->url()->maxLength(2000)->rule($noVariable)
                            ->visible(fn (Get $get) => $get('type') === 'URL')
                            ->helperText('Aceita link com UTM.'),
                        TextInput::make('phone_number')->label('Telefone com DDI')->placeholder('+55 11 90000-0000')->required()
                            ->rule('regex:/^\+?[\d\s().-]{10,25}$/')->visible(fn (Get $get) => $get('type') === 'PHONE_NUMBER'),
                    ])->columns(3),
            ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('30s')
            ->emptyStateHeading('Nenhum modelo')
            ->emptyStateDescription('Conecte o app da Meta e crie o primeiro modelo.')
            ->columns([
                TextColumn::make('name')->label('Nome')->searchable()->wrap(),
                TextColumn::make('category')->label('Categoria')
                    ->formatStateUsing(fn (string $state) => ['MARKETING' => 'Marketing', 'UTILITY' => 'Utilidade', 'AUTHENTICATION' => 'Autenticação'][$state] ?? $state),
                TextColumn::make('language')->label('Idioma')->toggleable(),
                TextColumn::make('status')->label('Situação')->badge()
                    ->formatStateUsing(fn (string $state) => MetaTemplate::statusLabel($state))
                    ->color(fn (string $state) => MetaTemplate::statusColor($state)),
                TextColumn::make('reason')->label('Motivo')->wrap()->placeholder('-')
                    ->formatStateUsing(fn (MetaTemplate $record) => $record->reasonLabel()),
                TextColumn::make('created_at')->label('Adicionado')->dateTime('d/m/Y H:i')->toggleable(),
                TextColumn::make('reviewed_at')->label('Última resposta')->dateTime('d/m/Y H:i')->placeholder('-'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Situação')->options(array_map(
                    fn ($status) => $status[0],
                    array_intersect_key(MetaTemplate::STATUSES, array_flip(['PENDING', 'APPROVED', 'REJECTED', 'PAUSED', 'DISABLED']))
                )),
            ])
            ->actions([
                Action::make('preview')->label('Ver')->icon('heroicon-o-eye')->color('gray')
                    ->modalHeading(fn (MetaTemplate $record) => $record->name)
                    ->modalContent(fn (MetaTemplate $record) => view('filament.pages.meta-template-preview', ['template' => $record]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Fechar'),
                EditAction::make()->label('Corrigir e reenviar')->modalHeading('Corrigir modelo')
                    ->visible(fn (MetaTemplate $record) => in_array($record->status, ['REJECTED', 'PAUSED'], true) && TemplateComponents::isEditable($record))
                    ->modalSubmitActionLabel('Enviar para análise')
                    ->successNotificationTitle('Modelo reenviado para a Meta')
                    ->mutateRecordDataUsing(fn (array $data, MetaTemplate $record) => TemplateComponents::toForm($record))
                    ->using(function (MetaTemplate $record, array $data, EditAction $action) {
                        self::attempt($action, fn () => TemplateManager::resubmit($record, $data));

                        return $record;
                    }),
                DeleteAction::make()
                    ->modalDescription('O modelo é apagado também na Meta. Se ele já foi aprovado, o nome fica bloqueado por 30 dias.')
                    ->using(function (MetaTemplate $record, DeleteAction $action) {
                        self::attempt($action, fn () => TemplateManager::delete($record));

                        return true;
                    }),
            ]);
    }

    /** Se a Meta recusar, mostra o motivo e mantém o formulário aberto com o que foi digitado */
    public static function attempt($action, \Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (\RuntimeException $e) {
            Notification::make()->title('A Meta não aceitou')->body($e->getMessage())->danger()->persistent()->send();
            $action->halt();
        }
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageMetaTemplates::route('/')];
    }
}
