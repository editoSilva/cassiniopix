<?php

namespace App\Services\Gateways;

use App\Helpers\Core as Helper;
use App\Models\AffiliateHistory;
use App\Models\AffiliateWithdraw;
use App\Models\Deposit;
use App\Models\DigitoPayPayment;
use App\Models\Setting;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use App\Models\Withdrawal;
use App\Notifications\NewDepositNotification;
use App\Services\Promotions\DepositBonus;
use App\Services\Whatsapp\WhatsappOutbox;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DigitoPayService
{
    public const PAYMENT_METHOD = 'digitopay';

    public function __construct(private readonly DigitoPayClient $client)
    {
    }

    // ------------------------------------------------------------------
    // Depósito
    // ------------------------------------------------------------------

    /**
     * Gera a cobrança Pix e grava o depósito como pendente.
     *
     * @return array{idTransaction: string, qrcode: string}
     */
    public function createDeposit(User $user, float $amount, string $document): array
    {
        $wallet = Wallet::where('user_id', $user->id)->firstOrFail();
        $key = (string) Str::uuid();

        $charge = $this->client->deposit([
            'dueDate' => now()->addDay()->toIso8601String(),
            'paymentOptions' => [config('digitopay.payment_option')],
            'person' => [
                'cpf' => Helper::soNumero($document),
                'name' => $this->fullName($user),
            ],
            'value' => $amount,
            'callbackUrl' => route('digitopay.callback'),
            'idempotencyKey' => $key,
        ]);

        DB::transaction(function () use ($user, $wallet, $amount, $charge, $key) {
            Transaction::create([
                'payment_id' => $charge['id'],
                'external_id' => $key,
                'user_id' => $user->id,
                'payment_method' => self::PAYMENT_METHOD,
                'price' => $amount,
                'currency' => Setting::first()->currency_code,
                'status' => 0,
            ]);

            Deposit::create([
                'payment_id' => $charge['id'],
                'external_id' => $key,
                'user_id' => $user->id,
                'amount' => $amount,
                'type' => 'pix',
                'currency' => $wallet->currency,
                'symbol' => $wallet->symbol,
                'status' => 0,
            ]);
        });

        return ['idTransaction' => $charge['id'], 'qrcode' => $charge['pixCopiaECola']];
    }

    /**
     * Consulta a DigitoPay e, se o Pix foi pago, credita o jogador (uma única vez).
     */
    public function syncDeposit(Transaction $transaction): void
    {
        if ((int) $transaction->status !== 0) {
            return;
        }

        $remote = $this->client->transaction(['id' => $transaction->payment_id]);

        if ($this->outcome($remote['status']) !== DigitoPayPayment::PAID) {
            return;
        }

        $sameId = strcasecmp((string) $remote['id'], (string) $transaction->payment_id) === 0;
        $sameValue = round((float) ($remote['requestedValue'] ?? 0), 2) === round((float) $transaction->price, 2);
        if (!$sameId || !$sameValue) {
            Log::critical('DigitoPay: depósito pago com dados diferentes do pedido, não creditado', [
                'transaction' => $transaction->id,
                'esperado' => $transaction->price,
                'recebido' => $remote['requestedValue'] ?? null,
            ]);
            return;
        }

        if ($this->creditDeposit($transaction->id)) {
            $this->notifyAdmins($transaction);
            $this->notifyPlayer($transaction);
        }
    }

    /**
     * Mesmas regras de bônus, rollover, VIP e CPA que o site já usava nos depósitos.
     */
    private function creditDeposit(int $transactionId): bool
    {
        return DB::transaction(function () use ($transactionId) {
            $transaction = Transaction::lockForUpdate()->find($transactionId);
            if (empty($transaction) || (int) $transaction->status !== 0) {
                return false;
            }

            $user = User::findOrFail($transaction->user_id);
            $wallet = Wallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $setting = Setting::first();
            $price = (float) $transaction->price;

            // Bônus do primeiro e do segundo depósito pago
            $bonusPercent = match (Transaction::where('user_id', $user->id)->where('status', 1)->count()) {
                0 => $setting->initial_bonus,
                1 => $setting->second_deposit_bonus,
                default => 0,
            };
            $bonus = round(Helper::porcentagem_xn($bonusPercent, $price), 2);
            if ($bonus > 0) {
                $wallet->increment('balance_bonus', $bonus);
                // Soma ao rollover que o jogador ainda deve do bônus anterior
                $wallet->increment('balance_bonus_rollover', round($bonus * $setting->rollover, 2));
            }

            $wallet->update(['balance_deposit_rollover' => $price * intval($setting->rollover_deposit)]);
            Helper::payBonusVip($wallet, $price);
            $wallet->increment('balance', $price);

            // O bônus de primeiro ou segundo depósito não acumula com promoção
            if ($bonus <= 0) {
                DepositBonus::apply($transaction, $wallet);
            }

            $transaction->update(['status' => 1]);
            Deposit::where('payment_id', $transaction->payment_id)->where('status', 0)->update(['status' => 1, 'paid_at' => now()]);

            $this->payCpa($user, $price);

            return true;
        });
    }

    private function payCpa(User $user, float $price): void
    {
        $history = AffiliateHistory::where('user_id', $user->id)
            ->where('commission_type', 'cpa')
            ->where('status', 0)
            ->lockForUpdate()
            ->first();
        $sponsor = $history ? User::find($user->inviter) : null;
        if (empty($sponsor)) {
            return;
        }

        if ($history->deposited_amount < $sponsor->affiliate_baseline && $price < $sponsor->affiliate_baseline) {
            $history->update(['deposited_amount' => $price]);
            return;
        }

        $wallet = Wallet::where('user_id', $history->inviter)->lockForUpdate()->first();
        if (!empty($wallet)) {
            $wallet->increment('refer_rewards', $sponsor->affiliate_cpa);
            $history->update(['status' => 1, 'commission_paid' => $sponsor->affiliate_cpa]);
        }
    }

    private function notifyPlayer(Transaction $transaction): void
    {
        try {
            WhatsappOutbox::depositConfirmed($transaction);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function notifyAdmins(Transaction $transaction): void
    {
        // O saldo já foi creditado: um erro de e-mail não pode derrubar a resposta ao gateway
        try {
            $name = User::find($transaction->user_id)?->name;
            foreach (User::where('role_id', 0)->get() as $admin) {
                $admin->notify(new NewDepositNotification($name, $transaction->price));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // ------------------------------------------------------------------
    // Saque
    // ------------------------------------------------------------------

    /**
     * Envia o saque. Ele só é marcado como pago quando a DigitoPay confirma.
     */
    public function payWithdrawal(Withdrawal|AffiliateWithdraw $withdrawal): string
    {
        // Impede que dois cliques enviem o mesmo Pix duas vezes
        $lock = Cache::lock('digitopay-saque-' . DigitoPayPayment::typeOf($withdrawal) . '-' . $withdrawal->id, 120);
        if (!$lock->get()) {
            throw new DigitoPayException('Este saque já está sendo enviado.');
        }

        try {
            $payment = $this->openPayment($withdrawal);

            try {
                $sent = $this->client->withdraw([
                    'paymentOptions' => [config('digitopay.payment_option')],
                    'person' => $this->receiver($payment),
                    'value' => (float) $payment->amount,
                    'callbackUrl' => route('digitopay.callback'),
                    'idempotencyKey' => $payment->idempotency_key,
                ]);
            } catch (DigitoPayException $e) {
                $payment->update([
                    'observation' => $e->getMessage(),
                    'status' => $e->rejected ? DigitoPayPayment::FAILED : DigitoPayPayment::PENDING,
                ]);

                if ($e->rejected) {
                    throw $e;
                }

                throw new DigitoPayException($e->getMessage() . ' O envio ficou indefinido: use "Consultar DigitoPay" antes de tentar de novo.', false);
            }

            $payment->update(['payment_id' => $sent['id']]);

            return 'Saque enviado. Ele será marcado como pago quando a DigitoPay confirmar.';
        } finally {
            $lock->release();
        }
    }

    /**
     * Consulta o envio e atualiza o saque.
     */
    public function syncWithdrawal(DigitoPayPayment $payment): DigitoPayPayment
    {
        $remote = $this->client->transaction(
            $payment->payment_id ? ['id' => $payment->payment_id] : ['idempotencyKey' => $payment->idempotency_key]
        );

        $expected = $payment->payment_id ?: $payment->idempotency_key;
        $received = $payment->payment_id ? $remote['id'] : ($remote['idempotencyKey'] ?? '');
        if (strcasecmp((string) $expected, (string) $received) !== 0) {
            throw new DigitoPayException('A DigitoPay devolveu outra transação.', false);
        }

        $outcome = $this->outcome($remote['status']);

        return DB::transaction(function () use ($payment, $remote, $outcome) {
            $payment = DigitoPayPayment::lockForUpdate()->findOrFail($payment->id);
            $payment->payment_id = $remote['id'];

            if ($outcome === DigitoPayPayment::PAID && $payment->status !== DigitoPayPayment::PAID) {
                $payment->status = DigitoPayPayment::PAID;
                $withdrawal = $payment->withdrawal();

                if ($withdrawal && (int) $withdrawal->status === 0) {
                    $withdrawal->update(['status' => 1]);
                } else {
                    Log::critical('DigitoPay: Pix pago para um saque que não estava pendente', ['payment' => $payment->id]);
                }
            }

            if ($outcome === DigitoPayPayment::FAILED && $payment->status === DigitoPayPayment::PENDING) {
                $payment->status = DigitoPayPayment::FAILED;
                $payment->observation = 'DigitoPay: ' . $remote['status'];
            }

            $payment->save();

            return $payment;
        });
    }

    /**
     * Encerra um envio indefinido, depois que o admin conferiu que ele não existe na DigitoPay.
     */
    public function releaseWithdrawal(Withdrawal|AffiliateWithdraw $withdrawal): void
    {
        $payment = DigitoPayPayment::latestFor($withdrawal);

        if ($payment?->status !== DigitoPayPayment::PENDING || $payment->payment_id) {
            throw new DigitoPayException('Este saque não tem envio indefinido.');
        }

        $payment->update(['status' => DigitoPayPayment::FAILED, 'observation' => 'Liberado manualmente']);
    }

    /**
     * Cancela o saque e devolve o valor à carteira de onde ele saiu.
     */
    public function cancelWithdrawal(Withdrawal|AffiliateWithdraw $withdrawal): void
    {
        DB::transaction(function () use ($withdrawal) {
            $withdrawal = $this->lockPending($withdrawal);
            $affiliate = $withdrawal instanceof AffiliateWithdraw;

            $wallet = Wallet::where('user_id', $withdrawal->user_id)
                ->when(!$affiliate && $withdrawal->currency, fn ($query) => $query->where('currency', $withdrawal->currency))
                ->lockForUpdate()
                ->first();
            if (empty($wallet)) {
                throw new DigitoPayException('A carteira do usuário não foi encontrada.');
            }

            $wallet->increment($affiliate ? 'refer_rewards' : 'balance_withdrawal', $withdrawal->amount);
            $withdrawal->update(['status' => 2]);
        });
    }

    private function openPayment(Withdrawal|AffiliateWithdraw $withdrawal): DigitoPayPayment
    {
        return DB::transaction(function () use ($withdrawal) {
            $withdrawal = $this->lockPending($withdrawal);

            if (empty($withdrawal->pix_key) || empty($withdrawal->pix_type)) {
                throw new DigitoPayException('Este saque não tem chave Pix.');
            }

            $payment = new DigitoPayPayment([
                'idempotency_key' => (string) Str::uuid(),
                'user_id' => $withdrawal->user_id,
                'withdrawal_id' => $withdrawal->id,
                'withdrawal_type' => DigitoPayPayment::typeOf($withdrawal),
                'pix_key' => $withdrawal->pix_key,
                'pix_type' => $withdrawal->pix_type,
                'amount' => $withdrawal->amount,
                'status' => DigitoPayPayment::PENDING,
            ]);

            $this->receiver($payment); // valida os dados antes de gravar o envio
            $payment->save();

            return $payment;
        });
    }

    /**
     * Trava o saque e garante que ele está pendente e sem envio em andamento.
     */
    private function lockPending(Withdrawal|AffiliateWithdraw $withdrawal): Withdrawal|AffiliateWithdraw
    {
        $withdrawal = $withdrawal::lockForUpdate()->findOrFail($withdrawal->id);

        if ((int) $withdrawal->status !== 0) {
            throw new DigitoPayException('Este saque já foi pago ou cancelado.');
        }

        $status = DigitoPayPayment::latestFor($withdrawal)?->status;
        if ($status !== null && $status !== DigitoPayPayment::FAILED) {
            throw new DigitoPayException('Este saque já foi enviado à DigitoPay.');
        }

        return $withdrawal;
    }

    private function receiver(DigitoPayPayment $payment): array
    {
        $user = User::findOrFail($payment->user_id);
        $document = Helper::soNumero((string) $user->cpf);
        if ($document === '') {
            throw new DigitoPayException('O usuário não tem CPF cadastrado.');
        }

        $key = trim($payment->pix_key);
        $type = $payment->pix_type;

        if ($type === 'document') {
            $key = Helper::soNumero($key);
            $type = strlen($key) === 14 ? 'cnpj' : 'cpf';
        } elseif ($type === 'phoneNumber') {
            $digits = Helper::soNumero($key);
            $key = '+' . (strlen($digits) > 11 ? $digits : '55' . $digits);
        }

        $remoteType = config("digitopay.pix_key_types.{$type}");
        if (empty($remoteType)) {
            throw new DigitoPayException('O tipo da chave Pix deste saque não é aceito.');
        }

        return [
            'pixKeyTypes' => $remoteType,
            'pixKey' => $key,
            'name' => $this->fullName($user),
            'cpf' => $document,
        ];
    }

    // ------------------------------------------------------------------

    /**
     * Trata o aviso da DigitoPay. O aviso não é assinado, então dele só se usa o
     * identificador: a situação real é sempre consultada na API.
     */
    public function handleCallback(?string $id, ?string $idempotencyKey): void
    {
        if ($id) {
            $transaction = Transaction::where('payment_method', self::PAYMENT_METHOD)->where('payment_id', $id)->first();
            if ($transaction) {
                $this->syncDeposit($transaction);
                return;
            }
        }

        $payment = $id ? DigitoPayPayment::where('payment_id', $id)->first() : null;
        $payment ??= $idempotencyKey ? DigitoPayPayment::where('idempotency_key', $idempotencyKey)->first() : null;

        if ($payment) {
            $this->syncWithdrawal($payment);
            return;
        }

        Log::warning('DigitoPay: aviso de transação desconhecida', ['id' => $id]);
    }

    private function outcome(string $status): int
    {
        $status = mb_strtoupper(trim($status));

        if (in_array($status, config('digitopay.paid_statuses'), true)) {
            return DigitoPayPayment::PAID;
        }
        if (in_array($status, config('digitopay.failed_statuses'), true)) {
            return DigitoPayPayment::FAILED;
        }

        Log::info('DigitoPay: status mantido como pendente', ['status' => $status]);

        return DigitoPayPayment::PENDING;
    }

    private function fullName(User $user): string
    {
        return trim($user->name . ' ' . $user->last_name);
    }
}
