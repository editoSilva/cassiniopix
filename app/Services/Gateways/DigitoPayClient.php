<?php

namespace App\Services\Gateways;

use App\Models\Gateway;
use App\Models\IntegrationLog;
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
        $startedAt = microtime(true);
        try {
            $response = $this->http()->withToken($this->token())->$method($path, $data);

            if ($response->status() === 401) {
                $response = $this->http()->withToken($this->token(true))->$method($path, $data);
            }
        } catch (ConnectionException $e) {
            Log::error('DigitoPay: sem resposta', ['path' => $path, 'erro' => $e->getMessage()]);
            $this->log($path, $startedAt, false, null, $e->getMessage(), $data);
            throw new DigitoPayException('A DigitoPay não respondeu.', false);
        }

        $body = $response->json();
        $body = is_array($body) ? $body : [];

        if ($response->successful() && ($body['success'] ?? true) !== false) {
            $this->log($path, $startedAt, true, $response->status(), null, $data, $body);
            return $body;
        }

        $message = $this->errorMessage($body);
        $this->log($path, $startedAt, false, $response->status(), $message, $data, $body);
        Log::error('DigitoPay: pedido recusado', ['path' => $path, 'http' => $response->status(), 'mensagem' => $message]);

        throw new DigitoPayException($message, $response->successful() || $response->clientError());
    }

    private function token(bool $renew = false): string
    {
        $gateway = Gateway::first();
        if (!$gateway?->digitoPayIsConfigured()) {
            $this->log('/api/token/api', microtime(true), false, null, 'Chaves não cadastradas no painel');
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

        $startedAt = microtime(true);
        // Nada foi pedido ainda, então qualquer falha aqui é uma recusa segura
        try {
            $response = $this->http()->post('/api/token/api', $credentials);
        } catch (ConnectionException $e) {
            Log::error('DigitoPay: sem resposta no login', ['erro' => $e->getMessage()]);
            $this->log('/api/token/api', $startedAt, false, null, $e->getMessage());
            throw new DigitoPayException('A DigitoPay não respondeu.');
        }

        $token = $response->json('accessToken');
        if (!$response->successful() || !is_string($token) || $token === '') {
            Log::error('DigitoPay: login recusado', ['http' => $response->status(), 'mensagem' => $response->json('mensagem')]);
            $this->log('/api/token/api', $startedAt, false, $response->status(), 'Chaves recusadas');
            throw new DigitoPayException('A DigitoPay recusou as chaves cadastradas no painel.');
        }

        $this->log('/api/token/api', $startedAt, true, $response->status(), 'Chaves aceitas');

        // A unidade de "expiration" não é documentada; um prazo curto e a renovação no 401 bastam
        Cache::put($cacheKey, $token, now()->addMinutes(4));

        return $token;
    }

    /** Só campos sem dado pessoal: nome, CPF, chave Pix e código copia e cola ficam de fora */
    private function log(string $path, float $startedAt, bool $ok, ?int $status, ?string $message, array $request = [], array $response = []): void
    {
        $event = ['/api/token/api' => 'Login', '/api/deposit' => 'Gerar Pix', '/api/withdraw' => 'Enviar saque', '/api/getTransaction' => 'Consultar transação'][$path] ?? $path;
        $fields = array_flip(['id', 'idempotencyKey', 'value', 'status', 'success', 'mensagem', 'message']);
        $request = array_intersect_key($request, $fields);
        $response = array_intersect_key($response, $fields);
        $reference = $response['id'] ?? $request['id'] ?? $request['idempotencyKey'] ?? null;

        IntegrationLog::record('DigitoPay', $event, $startedAt, $ok, $status, $message, $request, $response, is_scalar($reference) ? (string) $reference : null);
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
