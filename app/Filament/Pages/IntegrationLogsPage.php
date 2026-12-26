<?php

namespace App\Filament\Pages;

use App\Models\IntegrationLog;
use App\Services\Gateways\DigitoPayClient;
use App\Services\Gateways\DigitoPayException;
use App\Traits\Providers\PlayFiverTrait;
use Filament\Actions\Action as PageAction;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Tables\Actions\Action;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class IntegrationLogsPage extends Page implements HasTable
{
    use InteractsWithTable, PlayFiverTrait;

    protected static ?string $title = 'Log das integrações';

    protected static ?string $slug = 'log-integracoes';

    protected static string $view = 'filament.reports.table-page';

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole('admin');
    }

    public function getSubheading(): ?string
    {
        return 'Chamadas e webhooks da PlayFiver (jogos), da DigitoPay (Pix) e da OpenAI (mensagens), atualizados a cada 5 segundos. As chaves ficam ocultas e os registros são apagados depois de ' . IntegrationLog::KEEP_DAYS . ' dias.';
    }

    protected function getHeaderActions(): array
    {
        return [
            PageAction::make('test_playfiver')
                ->label('Testar PlayFiver')
                ->icon('heroicon-o-signal')
                ->color('info')
                ->action(function () {
                    $error = self::playFiverTest();
                    Notification::make()
                        ->title($error === null ? 'PlayFiver conectada' : 'Falha na PlayFiver')
                        ->body($error ?? 'As chaves foram aceitas. Abra o registro para ver o saldo das carteiras.')
                        ->status($error === null ? 'success' : 'danger')
                        ->send();
                }),
            PageAction::make('test_digitopay')
                ->label('Testar DigitoPay')
                ->icon('heroicon-o-signal')
                ->color('info')
                ->action(function (DigitoPayClient $client) {
                    try {
                        $client->testLogin();
                        Notification::make()->title('DigitoPay conectada')->body('As chaves salvas foram aceitas.')->success()->send();
                    } catch (DigitoPayException $e) {
                        Notification::make()->title('Falha na DigitoPay')->body($e->getMessage())->danger()->send();
                    }
                }),
            PageAction::make('clear')
                ->label('Limpar log')
                ->icon('heroicon-o-trash')
                ->color('gray')
                ->requiresConfirmation()
                ->modalDescription('Apaga só estes registros. Apostas, depósitos e saques não são afetados.')
                ->action(function () {
                    IntegrationLog::query()->delete();
                    Notification::make()->title('Log apagado')->success()->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(IntegrationLog::query())
            ->defaultSort('id', 'desc')
            ->poll('5s')
            ->columns([
                TextColumn::make('created_at')->label('Quando')->dateTime('d/m H:i:s'),
                IconColumn::make('ok')->label('OK')->boolean(),
                TextColumn::make('provider')->label('Integração')->badge(),
                TextColumn::make('event')->label('Chamada')->searchable(),
                TextColumn::make('reference')->label('Jogador ou transação')->searchable()->limit(40),
                TextColumn::make('http_status')->label('HTTP')->placeholder('sem resposta'),
                TextColumn::make('duration_ms')->label('Tempo')->suffix(' ms')->sortable()
                    ->color(fn (int $state) => $state >= 2000 ? 'danger' : ($state >= 500 ? 'warning' : null)),
                TextColumn::make('message')->label('Mensagem')->searchable()->limit(60)->wrap(),
            ])
            ->filters([
                SelectFilter::make('provider')->label('Integração')->options(['PlayFiver' => 'PlayFiver', 'DigitoPay' => 'DigitoPay', 'OpenAI' => 'OpenAI']),
                // Só os webhooks gravam o IP de quem chamou
                TernaryFilter::make('ip')->label('Tipo')->placeholder('Todos')
                    ->trueLabel('Webhooks recebidos')->falseLabel('Chamadas enviadas')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('ip'),
                        false: fn (Builder $query) => $query->whereNull('ip'),
                    ),
                TernaryFilter::make('ok')->label('Resultado')->placeholder('Todos')->trueLabel('Só os que deram certo')->falseLabel('Só os erros'),
            ])
            ->actions([
                Action::make('details')
                    ->label('Detalhes')
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn (IntegrationLog $record) => $record->provider . ': ' . $record->event)
                    ->modalContent(fn (IntegrationLog $record) => view('filament.reports.integration-log', ['log' => $record]))
                    ->modalWidth('4xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fechar'),
            ])
            ->emptyStateHeading('Nenhuma chamada registrada')
            ->emptyStateDescription('Use os botões de teste acima ou abra um jogo no site.');
    }
}
