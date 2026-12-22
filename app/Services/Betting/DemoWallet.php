<?php

namespace App\Services\Betting;

use Illuminate\Validation\ValidationException;

/**
 * Saldo e apostas de demonstração, guardados só na sessão (centavos).
 * De propósito não usa App\Models\Wallet: dados fictícios nunca mexem em dinheiro real.
 */
class DemoWallet
{
    private const MAX_BETS = 30;

    public function balance(): int
    {
        return (int) session('betting_demo.balance', config('betting.demo_balance'));
    }

    public function debit(int $cents): void
    {
        if ($cents > $this->balance()) {
            throw ValidationException::withMessages(['stake' => 'Saldo de demonstração insuficiente.']);
        }

        session(['betting_demo.balance' => $this->balance() - $cents]);
    }

    public function credit(int $cents): void
    {
        session(['betting_demo.balance' => $this->balance() + $cents]);
    }

    public function bets(): array
    {
        return session('betting_demo.bets', []);
    }

    public function saveBet(array $bet): void
    {
        $bets = array_values(array_filter($this->bets(), fn ($item) => $item['id'] !== $bet['id']));
        array_unshift($bets, $bet);

        session(['betting_demo.bets' => array_slice($bets, 0, self::MAX_BETS)]);
    }

    public function reset(): void
    {
        session()->forget('betting_demo');
    }
}
