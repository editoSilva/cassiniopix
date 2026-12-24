<?php

namespace App\Services\Gateways;

use App\Models\Gateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Chamadas HTTP à API da DigitoPay. Contrato: https://api.progate.tech/api-docs
 */
class DigitoPayClient
{
    /**
     * @return array{id: string, pixCopiaECola: string}
     */
    public function deposit(array $payload): array
    {
        $data = $this->send('post', '/api/deposit', $payload);

        if (empty($data['id']) || empty($data['pixCopiaECola'])) {
            throw new DigitoPayException('A DigitoPay não devolveu o código Pix.');
        }

        return $data;
    }

    public function withdraw(array $payload): array
    {
        $data = $this->send('post', '/api/withdraw', $payload);

        if (empty($data['id'])) {
            throw new DigitoPayException('A DigitoPay não devolveu o identificador do saque.', false);
        }

        return $data;
    }

    /**
     * @param array $query id ou idempotencyKey
     */
    public function transaction(array $query): array
    {
        $data = $this->send('get', '/api/getTransaction', $query);

        if (empty($data['id']) || empty($data['status'])) {
            throw new DigitoPayException('Transação não encontrada na DigitoPay.', false);
        }

        return $data;
    }

    /**
     * Confere se as chaves salvas são aceitas, sem movimentar dinheiro.
     */
    public function testLogin(): void
    {
        $this->token(true);
    }

    private function send(string $method, string $path, array $data): array
    {
        try {
            $response = $this->http()->withToken($this->token())->$method($path, $data);

            if ($response->status() === 401) {
                $response = $this->http()->withToken($this->token(true))->$method($path, $data);
            }
        } catch (ConnectionException $e) {
            Log::error('DigitoPay: sem resposta', ['path' => $path, 'erro' => $e->getMessage()]);
            throw new DigitoPayException('A DigitoPay não respondeu.', false);
        }

        $body = $response->json();
        $body = is_array($body) ? $body : [];

        if ($response->successful() && ($body['success'] ?? true) !== false) {
            return $body;
        }

        $message = $this->errorMessage($body);
        Log::error('DigitoPay: pedido recusado', ['path' => $path, 'http' => $response->status(), 'mensagem' => $message]);

        throw new DigitoPayException($message, $response->successful() || $response->clientError());
    }

    private function token(bool $renew = false): string
    {
        $gateway = Gateway::first();
        if (!$gateway?->digitoPayIsConfigured()) {
            throw new DigitoPayException('As chaves da DigitoPay não estão cadastradas no painel.');
        }

        $credentials = [
            'clientId' => $gateway->getAttributes()['digitopay_cliente_id'],
            'secret' => $gateway->getAttributes()['digitopay_cliente_secret'],
        ];
        $cacheKey = 'digitopay-token-' . hash('sha256', implode('|', $credentials));

        if (!$renew && ($token = Cache::get($cacheKey))) {
            return $token;
        }

        // Nada foi pedido ainda, então qualquer falha aqui é uma recusa segura
        try {
            $response = $this->http()->post('/api/token/api', $credentials);
        } catch (ConnectionException $e) {
            Log::error('DigitoPay: sem resposta no login', ['erro' => $e->getMessage()]);
            throw new DigitoPayException('A DigitoPay não respondeu.');
        }

        $token = $response->json('accessToken');
        if (!$response->successful() || !is_string($token) || $token === '') {
            Log::error('DigitoPay: login recusado', ['http' => $response->status(), 'mensagem' => $response->json('mensagem')]);
            throw new DigitoPayException('A DigitoPay recusou as chaves cadastradas no painel.');
        }

        // A unidade de "expiration" não é documentada; um prazo curto e a renovação no 401 bastam
        Cache::put($cacheKey, $token, now()->addMinutes(4));

        return $token;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(config('digitopay.base_url'))
            ->acceptJson()
            ->asJson()
            ->timeout(config('digitopay.timeout'));
    }

    private function errorMessage(array $body): string
    {
        $message = $body['mensagem'] ?? $body['message'] ?? $body['errors'][0]['errorMessage'] ?? null;

        return is_string($message) && $message !== '' ? $message : 'A DigitoPay recusou o pedido.';
    }
}
