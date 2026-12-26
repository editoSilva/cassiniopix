<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Chamadas trocadas com a PlayFiver e a DigitoPay, para acompanhar no painel (Log das integrações).
 */
class IntegrationLog extends Model
{
    public const UPDATED_AT = null;

    public const KEEP_DAYS = 7;

    private const MAX_LENGTH = 4000;

    private const SECRETS = ['agenttoken', 'secretkey', 'agent_secret', 'secret', 'token', 'accesstoken', 'password'];

    protected $guarded = [];

    protected $casts = ['ok' => 'boolean'];

    /**
     * Grava uma chamada. Nunca lança erro: o log não pode derrubar uma aposta ou um pagamento.
     *
     * @param float $startedAt microtime(true) do início da chamada
     */
    public static function record(
        string $provider,
        string $event,
        float $startedAt,
        bool $ok,
        ?int $status = null,
        ?string $message = null,
        array $request = [],
        array $response = [],
        ?string $reference = null,
        ?string $ip = null,
    ): void {
        try {
            self::create([
                'provider' => $provider,
                'event' => $event,
                'reference' => $reference === null ? null : Str::limit($reference, 180),
                'ok' => $ok,
                'http_status' => $status,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
                'message' => $message === null ? null : Str::limit(self::withoutQuery($message), 480),
                'request' => self::encode($request),
                'response' => self::encode($response),
                'ip' => $ip,
            ]);

            // Limpeza de vez em quando, sem depender do agendador do servidor
            if (random_int(1, 200) === 1) {
                self::where('created_at', '<', now()->subDays(self::KEEP_DAYS))->limit(5000)->delete();
            }
        } catch (\Throwable $e) {
            Log::error('Log das integrações: não foi possível gravar', ['erro' => Str::limit($e->getMessage(), 300)]);
        }
    }

    private static function encode(array $data): ?string
    {
        if ($data === []) {
            return null;
        }

        $json = json_encode(self::mask($data), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return Str::limit((string) $json, self::MAX_LENGTH);
    }

    private static function mask(array $data): array
    {
        foreach ($data as $key => $value) {
            if (in_array(strtolower((string) $key), self::SECRETS, true)) {
                $data[$key] = filled($value) ? '*** (enviado)' : '(vazio)';
            } elseif (is_array($value)) {
                $data[$key] = self::mask($value);
            } elseif (is_string($value)) {
                $data[$key] = self::withoutQuery($value);
            }
        }

        return $data;
    }

    /** O que vem depois do "?" numa URL pode ser chave ou sessão do jogador */
    private static function withoutQuery(string $text): string
    {
        return preg_replace('#(https?://[^\s?]+)\?\S*#', '$1?***', $text) ?? '';
    }
}
