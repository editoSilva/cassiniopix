<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Models\User;
use App\Services\Affiliates\TeamLevels;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class LevelCommissionsPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Chefes, Gerentes, Subs e Promotores';

    protected static ?string $slug = 'comissoes-niveis';

    protected static string $view = 'filament.pages.level-commissions-page';

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public function getSubheading(): ?string
    {
        return 'O fechamento passa o valor em aberto para o saldo de comissões da pessoa, que então pode pedir o saque.';
    }

    public function table(Table $table): Table
    {
        $setting = Setting::first();

        return $table
            ->query(
                User::query()
                    ->whereNotNull('team_level')
                    ->with('teamParent')
                    ->withSum(['levelCommissions as open_commission' => fn ($query) => $query->whereNull('payment_id')], 'commission')
                    ->withSum('levelPayments as paid_commission', 'amount')
            )
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->description(fn (User $record): string => $record->email)
                    ->searchable(['name', 'email']),
                TextColumn::make('team_level')
                    ->label('Nível')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => TeamLevels::LEVELS[$state] ?? $state)
                    ->sortable(),
                TextColumn::make('teamParent.name')
                    ->label('Superior')
                    ->placeholder('-'),
                TextColumn::make('percent')
                    ->label('Comissão')
                    ->state(fn (User $record): string => TeamLevels::percentOf($record, $setting) . '%')
                    ->description(fn (User $record): string => $record->team_percent === null ? 'Global' : 'Pessoal'),
                TextColumn::make('open_commission')
                    ->label('Em aberto')
                    ->default(0)
                    ->money('BRL')
                    ->color(fn ($state): string => $state < 0 ? 'danger' : 'success')
                    ->sortable(),
                TextColumn::make('paid_commission')
                    ->label('Já fechado')
                    ->default(0)
                    ->money('BRL')
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('team_level')
                    ->label('Nível')
                    ->options(TeamLevels::LEVELS),
            ])
            ->actions([
                Action::make('pay')
                    ->label('Fechar comissão')
                    ->icon('heroicon-o-banknotes')
                    ->color('success')
                    ->visible(fn (User $record): bool => $record->open_commission >= 0.01)
                    ->requiresConfirmation()
                    ->modalDescription('O valor em aberto vai para o saldo de comissões desta pessoa. Prêmios pagos depois disso entram no próximo fechamento.')
                    ->action(function (User $record) {
                        try {
                            $amount = TeamLevels::pay($record, auth()->id());
                        } catch (\DomainException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                            return;
                        }

                        $amount > 0
                            ? Notification::make()->title('Comissão fechada: ' . \Helper::amountFormatDecimal($amount))->success()->send()
                            : Notification::make()->title('Não há valor em aberto para fechar')->warning()->send();
                    }),
            ])
            ->emptyStateHeading('Ninguém na equipe ainda')
            ->emptyStateDescription('Em Usuários, edite a pessoa e escolha o nível: Chefe, Gerente, Sub ou Promotor.');
    }
}
