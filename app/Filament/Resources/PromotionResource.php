<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PromotionResource\Pages;
use App\Models\Promotion;
use App\Models\WhatsappSetting;
use App\Services\Whatsapp\WhatsappOutbox;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PromotionResource extends Resource
{
    protected static ?string $model = Promotion::class;

    protected static ?string $navigationIcon = 'heroicon-o-gift';

    protected static ?string $navigationLabel = 'Promoções';

    protected static ?string $modelLabel = 'promoção';

    protected static ?string $pluralModelLabel = 'Promoções';

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public static function form(Form $form): Form
    {
        $hasBonus = fn (Get $get): bool => (float) $get('bonus_percent') > 0;

        return $form->schema([
            Section::make('Promoção')->schema([
                TextInput::make('title')->label('Título')->required()->maxLength(191)->columnSpanFull(),
                Textarea::make('message')->label('Mensagem do WhatsApp')->required()->rows(4)->maxLength(900)->columnSpanFull()
                    ->helperText('Use {nome} para o primeiro nome. A instrução para sair (SAIR) é acrescentada no final.'),
                FileUpload::make('image')->label('Imagem')->disk('public')->image()
                    ->acceptedFileTypes(['image/jpeg', 'image/png'])->maxSize(4096)->columnSpanFull(),
                Select::make('audience')->label('Quem recebe a mensagem')->options(Promotion::AUDIENCES)->default('all')->required()
                    ->helperText('Sempre limitado a quem autorizou promoções.'),
                Toggle::make('active')->label('Ativa')->inline(false),
                DateTimePicker::make('starts_at')->label('Início')->seconds(false)->required()->default(now()),
                DateTimePicker::make('ends_at')->label('Fim')->seconds(false)->required()->after('starts_at'),
            ])->columns(2),
            Section::make('Bônus no depósito')
                ->description('Vale para qualquer jogador que gerar um Pix no período, mesmo sem receber a mensagem. Não acumula com o bônus de primeiro depósito. A Lei 14.790/2023 restringe bônus em apostas: confirme com seu jurídico.')
                ->schema([
                    TextInput::make('bonus_percent')->label('Bônus (%)')->numeric()->minValue(0)->maxValue(500)->default(0)->required()->live(onBlur: true)
                        ->helperText('Deixe 0 para só divulgar.'),
                    TextInput::make('min_deposit')->label('Depósito mínimo')->prefix('R$')->numeric()->minValue(0)->default(0)->required()->visible($hasBonus),
                    TextInput::make('max_bonus')->label('Bônus máximo por depósito')->prefix('R$')->numeric()->minValue(0.01)->required()->visible($hasBonus),
                    TextInput::make('max_uses_per_user')->label('Vezes por jogador')->integer()->minValue(1)->default(1)->required()->visible($hasBonus),
                    TextInput::make('rollover')->label('Rollover (vezes o bônus)')->numeric()->minValue(0)->maxValue(100)
                        ->default(10)->required()->visible($hasBonus)
                        ->helperText('10 = apostar 10 vezes o bônus para liberar o saque.'),
                ])->columns(3),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withCount(['uses', 'messages as sent_count' => fn ($messages) => $messages->where('status', 'sent')])
                ->withSum('uses', 'bonus_amount'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')->label('Título')->searchable(),
                IconColumn::make('active')->label('Ativa')->boolean(),
                TextColumn::make('starts_at')->label('Início')->dateTime('d/m/Y H:i')->placeholder('-'),
                TextColumn::make('ends_at')->label('Fim')->dateTime('d/m/Y H:i')->placeholder('-'),
                TextColumn::make('bonus_percent')->label('Bônus')->formatStateUsing(fn ($state) => $state > 0 ? (float) $state . '%' : 'Só divulgação'),
                TextColumn::make('uses_count')->label('Usos'),
                TextColumn::make('uses_sum_bonus_amount')->label('Bônus pago')->default(0)
                    ->formatStateUsing(fn ($state) => \Helper::amountFormatDecimal($state)),
                TextColumn::make('sent_count')->label('WhatsApp enviados'),
            ])
            ->actions([
                Action::make('send')
                    ->label('Enviar no WhatsApp')
                    ->icon('heroicon-o-paper-airplane')
                    ->color('success')
                    ->visible(fn (Promotion $record) => $record->active && !$record->ends_at?->isPast())
                    ->requiresConfirmation()
                    ->modalDescription(fn (Promotion $record) => WhatsappOutbox::recipients($record)->count()
                        . ' jogadores autorizaram e estão neste público. Quem já recebeu esta promoção não recebe de novo. O envio é gradual, das 9h às 21h.')
                    ->action(function (Promotion $record) {
                        if (!WhatsappSetting::current()->enabled) {
                            Notification::make()->title('Ative o envio na página WhatsApp primeiro')->danger()->send();
                            return;
                        }
                        $queued = WhatsappOutbox::promotion($record);
                        $queued
                            ? Notification::make()->title("{$queued} mensagens na fila")->success()->send()
                            : Notification::make()->title('Ninguém novo para receber')->warning()->send();
                    }),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ManagePromotions::route('/')];
    }
}
