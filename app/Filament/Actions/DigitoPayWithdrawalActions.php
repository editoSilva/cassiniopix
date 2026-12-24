<?php

namespace App\Filament\Actions;

use App\Models\AffiliateWithdraw;
use App\Models\DigitoPayPayment;
use App\Models\Withdrawal;
use App\Services\Gateways\DigitoPayException;
use App\Services\Gateways\DigitoPayService;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action;

/**
 * Botões de saque usados nas telas de saques de jogadores e de afiliados.
 */
class DigitoPayWithdrawalActions
{
    public static function make(): array
    {
        return [
            Action::make('deny_payment')
                ->label('Cancelar')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->visible(fn (Withdrawal|AffiliateWithdraw $record): bool => self::isOpen($record))
                ->requiresConfirmation()
                ->modalHeading('Cancelar saque')
                ->modalDescription(fn (Withdrawal|AffiliateWithdraw $record): string => 'O valor de ' . \Helper::amountFormatDecimal($record->amount) . ' volta para a carteira do usuário.')
                ->action(fn (Withdrawal|AffiliateWithdraw $record) => self::run(function (DigitoPayService $digitoPay) use ($record) {
                    $digitoPay->cancelWithdrawal($record);
                    return 'Saque cancelado e valor devolvido.';
                })),

            Action::make('approve_payment')
                ->label('Fazer pagamento')
                ->icon('heroicon-o-banknotes')
                ->color('success')
                ->visible(fn (Withdrawal|AffiliateWithdraw $record): bool => self::isOpen($record))
                ->requiresConfirmation()
                ->modalHeading('Pagar saque pela DigitoPay')
                ->modalDescription(fn (Withdrawal|AffiliateWithdraw $record): string => 'Enviar um Pix de ' . \Helper::amountFormatDecimal($record->amount) . ' para a chave ' . $record->pix_key . '?')
                ->action(fn (Withdrawal|AffiliateWithdraw $record) => self::run(fn (DigitoPayService $digitoPay) => $digitoPay->payWithdrawal($record))),

            Action::make('consult_payment')
                ->label('Consultar DigitoPay')
                ->icon('heroicon-o-arrow-path')
                ->color('info')
                ->visible(fn (Withdrawal|AffiliateWithdraw $record): bool => self::isSent($record))
                ->action(fn (Withdrawal|AffiliateWithdraw $record) => self::run(function (DigitoPayService $digitoPay) use ($record) {
                    $payment = $digitoPay->syncWithdrawal(DigitoPayPayment::latestFor($record));

                    return match ($payment->status) {
                        DigitoPayPayment::PAID => 'Pix confirmado.',
                        DigitoPayPayment::FAILED => 'O Pix não foi realizado. Você pode enviar de novo ou cancelar o saque.',
                        default => 'A DigitoPay ainda está processando o Pix.',
                    };
                })),

            Action::make('release_payment')
                ->label('Liberar novo envio')
                ->icon('heroicon-o-lock-open')
                ->color('warning')
                ->visible(fn (Withdrawal|AffiliateWithdraw $record): bool => self::isSent($record) && !DigitoPayPayment::latestFor($record)->payment_id)
                ->requiresConfirmation()
                ->modalHeading('Liberar novo envio')
                ->modalDescription('A DigitoPay não confirmou se recebeu este saque. Confira no painel da DigitoPay que o Pix NÃO consta lá: se ele tiver sido feito, um novo envio paga em dobro.')
                ->action(fn (Withdrawal|AffiliateWithdraw $record) => self::run(function (DigitoPayService $digitoPay) use ($record) {
                    $digitoPay->releaseWithdrawal($record);
                    return 'Saque liberado.';
                })),
        ];
    }

    private static function isOpen(Withdrawal|AffiliateWithdraw $record): bool
    {
        if (!auth()->user()->hasRole('admin') || (int) $record->status !== 0) {
            return false;
        }

        return in_array(DigitoPayPayment::latestFor($record)?->status, [null, DigitoPayPayment::FAILED], true);
    }

    private static function isSent(Withdrawal|AffiliateWithdraw $record): bool
    {
        return auth()->user()->hasRole('admin')
            && (int) $record->status === 0
            && DigitoPayPayment::latestFor($record)?->status === DigitoPayPayment::PENDING;
    }

    private static function run(callable $callback): void
    {
        if (env('APP_DEMO')) {
            Notification::make()->title('Atenção')->body('Você não pode realizar esta alteração na versão demo')->danger()->send();
            return;
        }

        try {
            Notification::make()->title('Saque')->body($callback(app(DigitoPayService::class)))->success()->send();
        } catch (DigitoPayException $e) {
            Notification::make()->title('Erro no saque')->body($e->getMessage())->danger()->persistent()->send();
        }
    }
}
