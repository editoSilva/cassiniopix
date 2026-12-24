<?php

namespace App\Filament\Pages;

use App\Models\DailyClosing;
use App\Services\Reports\DailyClosingService;
use Carbon\CarbonImmutable;
use Filament\Actions\Action as PageAction;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class DailyClosingsPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $title = 'Fechamento diário';

    protected static ?string $slug = 'fechamento-diario';

    protected static string $view = 'filament.reports.table-page';

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public function getSubheading(): ?string
    {
        return 'Todo dia, às 00:10, o dia anterior é fechado sozinho. O fechamento registra os números e não movimenta saldo nem paga comissões.';
    }

    protected function getHeaderActions(): array
    {
        return [
            PageAction::make('close')
                ->label('Fechar ou refazer um dia')
                ->icon('heroicon-o-calendar-days')
                ->modalDescription('Se o dia já foi fechado, os números são recalculados e substituídos.')
                ->form([
                    DatePicker::make('date')->label('Dia')->required()
                        ->default(now()->subDay()->toDateString())
                        ->maxDate(now()->subDay()->endOfDay()),
                ])
                ->action(function (array $data) {
                    try {
                        DailyClosingService::close(CarbonImmutable::parse($data['date']), auth()->id());
                        Notification::make()->title('Dia fechado')->success()->send();
                    } catch (\DomainException $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    }
                }),
        ];
    }

    public function table(Table $table): Table
    {
        $money = fn (string $key, string $label) => TextColumn::make($key)
            ->label($label)
            ->state(fn (DailyClosing $record) => $record->summary[$key] ?? 0)
            ->formatStateUsing(fn ($state) => \Helper::amountFormatDecimal($state))
            ->color(fn ($state) => $state < 0 ? 'danger' : null);

        return $table
            ->query(DailyClosing::query())
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')->label('Dia')->date('d/m/Y')->sortable(),
                $money('deposits_amount', 'Depósitos'),
                $money('withdrawals_amount', 'Saques'),
                $money('cash_flow', 'Fluxo de caixa'),
                $money('bets', 'Apostas'),
                $money('prizes', 'Prêmios'),
                $money('ggr', 'Lucro nos jogos'),
                TextColumn::make('players')->label('Jogadores')->state(fn (DailyClosing $record) => $record->summary['players'] ?? 0),
            ])
            ->actions([
                Action::make('details')
                    ->label('Detalhes')
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn (DailyClosing $record) => 'Fechamento de ' . $record->date->format('d/m/Y'))
                    ->modalContent(fn (DailyClosing $record) => view('filament.reports.closing', ['closing' => $record]))
                    ->modalWidth('7xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar'),
            ])
            ->emptyStateHeading('Nenhum dia fechado ainda');
    }
}
