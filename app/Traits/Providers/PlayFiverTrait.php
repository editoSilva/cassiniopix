<?php

namespace App\Traits\Providers;

use App\Helpers\Core as Helper;
use App\Models\Game;
use App\Models\GamesKey;
use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Affiliates\TeamLevels;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Integração PlayFiver (API v2). Contrato: openapi.json na raiz do projeto.
 * As chaves e o RTP ficam na tabela games_keys e são editados no painel (página API).
 */
trait PlayFiverTrait
{
    /**
     * Abre o jogo e devolve a URL, ou null se a PlayFiver recusar.
     */
    protected static function playFiverLaunch(Game $game, User $user): ?string
    {
        $keys = GamesKey::first();

        if (empty($keys?->playfiver_token) || empty($keys->playfiver_secret)) {
            Log::error('PlayFiver: Agent Token ou Agent Secret não cadastrados no painel (página API)');
            return null;
        }

        $wallet = $user->wallet()->first();
        if (empty($wallet) || empty($game->provider)) {
            Log::error('PlayFiver: jogo sem provedor ou usuário sem carteira', ['game' => $game->id, 'user' => $user->id]);
            return null;
        }

        Log::info('PlayFiver: abrindo jogo', ['game' => $game->id]);

        $payload = [
            'agentToken' => $keys->playfiver_token,
            'secretKey' => $keys->playfiver_secret,
            'user_code' => $user->email,
            'game_code' => $game->game_id,
            'provider' => $game->provider->code,
            'game_original' => (bool) $game->original,
            'user_balance' => self::playFiverBalance($wallet),
            'lang' => 'pt',
        ];

        $rtp = (int) $keys->playfiver_rtp;
        if ($rtp >= 1 && $rtp <= 95) {
            $payload['user_rtp'] = $rtp;
        }

        try {
            // A whitelist de IP da PlayFiver é por IPv4
            $response = Http::withOptions(['force_ip_resolve' => 'v4'])
                ->connectTimeout(5)
                ->timeout(20)
                ->acceptJson()
                ->post(rtrim(config('services.playfiver.url'), '/') . '/api/v2/game_launch', $payload);
        } catch (\Throwable $e) {
            Log::error('PlayFiver: falha de conexão ao abrir jogo', ['game' => $game->id, 'erro' => $e->getMessage()]);
            return null;
        }

        $url = $response->json('launch_url');
        if (!$response->successful() || empty($url)) {
            Log::error('PlayFiver: jogo recusado', [
                'game' => $game->id,
                'http' => $response->status(),
                'msg' => $response->json('msg') ?? $response->json('message'),
            ]);
            return null;
        }

        return $url;
    }

    protected static function webhookPlayFiverAPI(Request $request): JsonResponse
    {
        try {
            $type = strtolower((string) $request->input('type'));

            // O webhook de saldo não documenta agent_secret; se vier, tem que bater.
            $needsSecret = $type !== 'balance' || $request->has('agent_secret');
            if ($needsSecret && !self::playFiverSecretIsValid($request)) {
                Log::warning('PlayFiver: webhook com agent_secret inválido', ['ip' => $request->ip(), 'type' => $type]);
                return self::playFiverReply('INVALID_AGENT', 0, 403);
            }

            $user = User::where('email', (string) $request->input('user_code'))->first();
            $wallet = $user?->wallet()->first();
            if (empty($wallet)) {
                return self::playFiverReply('INVALID_USER', 0, 404);
            }

            if ($type === 'balance') {
                return self::playFiverReply('', self::playFiverBalance($wallet));
            }

            if (!in_array($type, ['winbet', 'refund'], true)) {
                return self::playFiverReply('INVALID_TYPE', 0, 422);
            }

            $details = $request->input((string) $request->input('game_type'));
            if (!self::playFiverDetailsAreValid($details)) {
                Log::warning('PlayFiver: webhook com dados incompletos', ['type' => $type]);
                return self::playFiverReply('INVALID_REQUEST', 0, 422);
            }

            return DB::transaction(function () use ($type, $user, $wallet, $details) {
                // Trava a carteira: apostas simultâneas do mesmo jogador entram em fila
                $wallet = Wallet::whereKey($wallet->id)->lockForUpdate()->first();

                return $type === 'refund'
                    ? self::playFiverRefund($user, $wallet, $details)
                    : self::playFiverWinBet($user, $wallet, $details);
            });
        } catch (\Throwable $e) {
            report($e);
            return self::playFiverReply('ERROR_INTERNAL', 0, 500);
        }
    }

    private static function playFiverWinBet(User $user, Wallet $wallet, array $details): JsonResponse
    {
        $bet = round((float) $details['bet'], 2);
        $win = round((float) $details['win'], 2);
        $roundId = (string) $details['round_id'];
        $txnId = (string) $details['txn_id'];

        // Mesmo aviso reenviado: responde o saldo sem movimentar de novo
        $hash = hash('sha256', implode('|', ['play_fiver', $user->id, $roundId, $txnId, $details['txn_type'] ?? '']));
        if (Order::where('user_id', $user->id)->where('hash', $hash)->exists()) {
            return self::playFiverReply('', self::playFiverBalance($wallet));
        }

        if ($bet > self::playFiverBalance($wallet)) {
            return self::playFiverReply('INSUFFICIENT_USER_FUNDS', self::playFiverBalance($wallet), 400);
        }

        if ($bet == 0 && $win == 0) {
            return self::playFiverReply('', self::playFiverBalance($wallet));
        }

        if ($bet > 0) {
            $source = self::playFiverDebit($wallet, $bet);
        } else {
            // Ganho avulso (ex.: ao vivo): volta para a carteira que pagou a aposta da rodada
            $source = Order::where('user_id', $user->id)
                ->where('round_id', $roundId)
                ->where('type', 'bet')
                ->value('type_money') ?? 'balance';
        }

        $type = $win > 0 ? 'win' : 'bet';

        $order = Order::create([
            'user_id' => $user->id,
            'session_id' => $roundId,
            'transaction_id' => $txnId,
            'game' => (string) $details['game_code'],
            'game_uuid' => (string) $details['game_code'],
            'type' => $type,
            'type_money' => $source,
            'amount' => $win > 0 ? $win : $bet,
            'bet_amount' => $bet,
            'win_amount' => $win,
            'providers' => 'play_fiver',
            'refunded' => 0,
            'round_id' => $roundId,
            'status' => 1,
            'hash' => $hash,
        ]);

        // Credita o ganho, aplica rollover e comissão de afiliado
        Helper::generateGameHistory($user->id, $type, $win, $bet, $source, $txnId);

        // Chefe, Gerente e Sub: percentual do lucro da casa na rodada
        TeamLevels::record($user, $order, $bet - $win);

        return self::playFiverReply('', self::playFiverBalance($wallet->fresh()));
    }

    private static function playFiverRefund(User $user, Wallet $wallet, array $details): JsonResponse
    {
        $orders = Order::where('user_id', $user->id)
            ->where('round_id', (string) $details['round_id'])
            ->orderBy('id')
            ->get();

        if ($orders->isEmpty()) {
            Log::warning('PlayFiver: reembolso de rodada desconhecida', ['round_id' => $details['round_id']]);
            return self::playFiverReply('INVALID_USER', 0, 404);
        }

        // O reembolso repete o round_id; o txn_id pode ser o da aposta ou um novo
        $order = $orders->firstWhere('transaction_id', (string) $details['txn_id'])
            ?? $orders->first(fn ($o) => !$o->refunded && $o->getRawOriginal('type') === 'bet')
            ?? $orders->first(fn ($o) => !$o->refunded);

        if (empty($order) || $order->refunded) {
            return self::playFiverReply('', self::playFiverBalance($wallet));
        }

        // O valor devolvido vem em "win"; sem ele, devolve a aposta
        $amount = round((float) ($details['win'] > 0 ? $details['win'] : $details['bet']), 2);

        $order->update(['refunded' => 1]);
        $wallet->increment($order->type_money, $amount);
        TeamLevels::refund($order, $amount);

        return self::playFiverReply('', self::playFiverBalance($wallet->fresh()));
    }

    /**
     * Debita a aposta e devolve a carteira usada. Prefere uma carteira que cubra
     * o valor inteiro (bônus, depósito, saque); senão, combina as três nessa ordem.
     */
    private static function playFiverDebit(Wallet $wallet, float $bet): string
    {
        $columns = ['balance_bonus', 'balance', 'balance_withdrawal'];

        foreach ($columns as $column) {
            if ((float) $wallet->$column >= $bet) {
                $wallet->decrement($column, $bet);
                return $column;
            }
        }

        $remaining = $bet;
        foreach ($columns as $column) {
            $part = round(min((float) $wallet->$column, $remaining), 2);
            if ($part > 0) {
                $wallet->decrement($column, $part);
                $remaining = round($remaining - $part, 2);
            }
        }

        return 'balance';
    }

    private static function playFiverDetailsAreValid($details): bool
    {
        if (!is_array($details)) {
            return false;
        }

        foreach (['round_id', 'txn_id', 'game_code'] as $field) {
            if (!isset($details[$field]) || !is_scalar($details[$field]) || (string) $details[$field] === '') {
                return false;
            }
        }

        foreach (['bet', 'win'] as $field) {
            if (!isset($details[$field]) || !is_numeric($details[$field]) || $details[$field] < 0) {
                return false;
            }
        }

        return true;
    }

    private static function playFiverSecretIsValid(Request $request): bool
    {
        $secret = (string) GamesKey::first()?->playfiver_secret;
        $received = $request->input('agent_secret');

        return $secret !== '' && is_string($received) && hash_equals($secret, $received);
    }

    private static function playFiverBalance(Wallet $wallet): float
    {
        return round((float) $wallet->balance + (float) $wallet->balance_bonus + (float) $wallet->balance_withdrawal, 2);
    }

    private static function playFiverReply(string $msg, float $balance, int $status = 200): JsonResponse
    {
        return response()->json(['msg' => $msg, 'balance' => $balance], $status);
    }
}
