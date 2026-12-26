<?php

namespace App\Services\Ai;

use App\Models\AiSetting;
use App\Models\IntegrationLog;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiClient
{
    private const URL = 'https://api.openai.com/v1';

    public function __construct(private readonly AiSetting $setting)
    {
        if (!$setting->api_key) {
            throw new RuntimeException('Cadastre a chave da OpenAI.');
        }
    }

    /** Confere a chave e se ela tem acesso ao modelo escolhido */
    public function test(): void
    {
        $models = collect($this->call('testar chave', 'get', '/models')->json('data'))->pluck('id');
        if (!$models->contains($this->setting->model)) {
            throw new RuntimeException("A chave funciona, mas não tem acesso ao modelo {$this->setting->model}.");
        }
    }

    /** Resposta no formato do JSON Schema informado */
    public function json(string $instructions, array $input, array $schema, ?string $reference = null): array
    {
        $response = $this->call('avaliar jogador', 'post', '/responses', [
            'model' => $this->setting->model,
            'store' => false,
            'reasoning' => ['effort' => 'low'],
            'max_output_tokens' => 2000,
            'input' => [
                ['role' => 'system', 'content' => $instructions],
                ['role' => 'user', 'content' => json_encode($input, JSON_UNESCAPED_UNICODE)],
            ],
            'text' => ['format' => ['type' => 'json_schema', 'name' => 'decisao', 'strict' => true, 'schema' => $schema]],
        ], $reference);

        $content = collect($response->json('output'))->where('type', 'message')->flatMap(fn ($item) => $item['content'] ?? []);
        $result = json_decode((string) data_get($content->firstWhere('type', 'output_text'), 'text'), true);
        if ($response->json('status') !== 'completed' || !is_array($result)) {
            throw new RuntimeException('A OpenAI não devolveu uma resposta completa.');
        }

        return $result;
    }

    private function call(string $event, string $method, string $path, array $body = [], ?string $reference = null): Response
    {
        $startedAt = microtime(true);
        try {
            $response = Http::withToken($this->setting->api_key)->acceptJson()->asJson()->timeout(60)
                ->{$method}(self::URL . $path, $body);
        } catch (ConnectionException) {
            IntegrationLog::record('OpenAI', $event, $startedAt, false, message: 'Sem resposta', request: $body, reference: $reference);
            throw new RuntimeException('A OpenAI não respondeu.');
        }

        $error = $response->successful() ? null : "OpenAI: erro {$response->status()}. " . $response->json('error.message');
        // A lista de modelos é grande e não ajuda no log
        $logged = $method === 'get' && !$error ? [] : (array) $response->json();
        IntegrationLog::record('OpenAI', $event, $startedAt, !$error, $response->status(), $error, $body, $logged, $reference);
        if ($error) {
            throw new RuntimeException(mb_substr($error, 0, 500));
        }

        return $response;
    }
}
