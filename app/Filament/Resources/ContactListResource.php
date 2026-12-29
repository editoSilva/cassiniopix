<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContactListResource\Pages;
use App\Models\ContactList;
use App\Services\Whatsapp\ContactSheet;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\View;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ContactListResource extends Resource
{
    protected static ?string $model = ContactList::class;

    protected static ?string $slug = 'listas-contatos';

    protected static ?string $navigationIcon = 'heroicon-o-table-cells';

    protected static ?string $navigationLabel = 'Listas de contatos';

    protected static ?string $modelLabel = 'lista';

    protected static ?string $pluralModelLabel = 'Listas de contatos';

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            View::make('filament.pages.contact-sheet-example'),
            TextInput::make('name')->label('Nome da lista')->required()->maxLength(100),
            FileUpload::make('file')->label('Planilha (.xlsx ou .csv)')->required()->storeFiles(false)->maxSize(10240)
                ->rule(fn () => fn (string $attribute, $value, \Closure $fail) => in_array(strtolower($value->getClientOriginalExtension()), ['xlsx', 'csv'], true)
                    ? null : $fail('Use um arquivo .xlsx ou .csv. Se for .xls, abra no Excel e salve como .xlsx.'))
                ->helperText('Até ' . number_format(ContactSheet::MAX_ROWS, 0, ',', '.') . ' contatos e 10 MB. Só a primeira aba é lida.'),
            TextInput::make('consent_source')->label('Como estas pessoas autorizaram receber mensagens?')->required()->maxLength(190)
                ->placeholder('Ex.: marcaram a opção no cadastro do site, em dezembro de 2026')
                ->helperText('Fica registrado na lista. A LGPD e a Meta exigem essa autorização.'),
            Checkbox::make('consent')->label('Confirmo que todos são maiores de 18 anos e autorizaram receber mensagens desta empresa no WhatsApp')
                ->accepted()->validationMessages(['accepted' => 'Confirme a autorização para subir a lista.'])->dehydrated(false),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('contacts'))
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Nenhuma lista')
            ->emptyStateDescription('Baixe a planilha modelo, preencha e clique em Subir lista.')
            ->columns([
                TextColumn::make('name')->label('Lista')->searchable()->wrap(),
                TextColumn::make('contacts_count')->label('Contatos')->numeric(0, ',', '.'),
                TextColumn::make('repeated')->label('Repetidos')->state(fn (ContactList $record) => $record->import['repeated'] ?? 0),
                TextColumn::make('invalid')->label('Inválidos')->state(fn (ContactList $record) => $record->import['invalid'] ?? 0),
                TextColumn::make('consent_source')->label('Autorização')->wrap()->toggleable(),
                TextColumn::make('created_at')->label('Subida em')->dateTime('d/m/Y H:i'),
            ])
            ->actions([
                Action::make('errors')->label('Ver inválidos')->icon('heroicon-o-exclamation-triangle')->color('warning')
                    ->visible(fn (ContactList $record) => !empty($record->import['errors']))
                    ->modalHeading('Linhas que ficaram de fora')->modalDescription('As 20 primeiras. Corrija na planilha e suba de novo.')
                    ->modalContent(fn (ContactList $record) => view('filament.pages.line-list', ['lines' => $record->import['errors']]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Fechar'),
                DeleteAction::make()->modalDescription('Os contatos desta lista são apagados. Os disparos já criados continuam.'),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManageContactLists::route('/')];
    }
}
