<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Chamadas trocadas com a PlayFiver e a DigitoPay, para acompanhar no painel (Log das integrações).
 */
class IntegrationLog extends Model
{
    public const UPDATED_AT = null;

    public const KEEP_DAYS = 7;

    private const MAX_LENGTH = 15000;

    private const SECRETS = ['agenttoken', 'secretkey', 'agent_secret', 'secret', 'token', 'accesstoken', 'password'];

    /** Dados pessoais: aparecem só o começo e o fim */
    private const PERSONAL = ['cpf', 'cnpj', 'cpfcnpj', 'document', 'documento', 'pixkey'];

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

    /**
     * Tudo o que um webhook recebeu. Se o corpo não veio num formato que o Laravel lê,
     * guarda o texto original, para dar para ver o que chegou.
     */
    public static function received(Request $request): array
    {
        $raw = $request->getContent();
        $decoded = json_decode($raw, true);

        if ($request->isJson() && is_array($decoded)) {
            return $request->query->all() + $decoded;
        }

        $isForm = in_array($request->getContentTypeFormat(), ['form', 'multipart'], true);
        if ($isForm || $raw === '') {
            return $request->all();
        }

        return $request->query->all() + [
            'content_type' => $request->header('Content-Type'),
            'corpo_original' => is_array($decoded) ? $decoded : self::maskRaw($raw),
        ];
    }

    private static function maskRaw(string $raw): string
    {
        $keys = implode('|', [...self::SECRETS, ...self::PERSONAL]);

        return preg_replace('/(' . $keys . ')(["\'\s:=>]+)[^"\'&,\s}<]+/i', '$1$2***', $raw) ?? '(ilegível)';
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
            } elseif (in_array(strtolower(str_replace('_', '', (string) $key)), self::PERSONAL, true) && is_scalar($value) && $value !== '') {
                $text = (string) $value;
                $data[$key] = mb_strlen($text) > 6 ? mb_substr($text, 0, 3) . '***' . mb_substr($text, -2) : '***';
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
