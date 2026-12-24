<?php

namespace App\Console\Commands;

use App\Models\DigitoPayPayment;
use App\Models\Transaction;
use App\Services\Gateways\DigitoPayException;
use App\Services\Gateways\DigitoPayService;
use Illuminate\Console\Command;

class DigitoPaySync extends Command
{
    protected $signature = 'digitopay:sync {--hours=48 : Idade máxima dos pendentes}';

    protected $description = 'Confere na DigitoPay os depósitos e saques pendentes, caso algum aviso tenha se perdido';

    public function handle(DigitoPayService $digitoPay): int
    {
        $since = now()->subHours((int) $this->option('hours'));
        $failures = 0;

        $deposits = Transaction::where('payment_method', DigitoPayService::PAYMENT_METHOD)
            ->where('status', 0)->where('created_at', '>=', $since)->get();
        $payments = DigitoPayPayment::where('status', DigitoPayPayment::PENDING)
            ->where('created_at', '>=', $since)->get();

        foreach ($deposits as $transaction) {
            try {
                $digitoPay->syncDeposit($transaction);
            } catch (DigitoPayException $e) {
                $failures++;
                $this->warn("Depósito {$transaction->id}: {$e->getMessage()}");
            }
        }

        foreach ($payments as $payment) {
            try {
                $digitoPay->syncWithdrawal($payment);
            } catch (DigitoPayException $e) {
                $failures++;
                $this->warn("Saque {$payment->withdrawal_id}: {$e->getMessage()}");
            }
        }

        $this->info("Conferidos: {$deposits->count()} depósitos e {$payments->count()} saques. Falhas: {$failures}.");

        return self::SUCCESS;
    }
}
