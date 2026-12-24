<?php

namespace App\Services\Whatsapp;

use App\Models\WhatsappSetting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Evolution API. A v1 aninha o conteúdo (textMessage, mediaMessage); a v2 envia direto.
 */
class EvolutionClient
{
    public function __construct(private readonly WhatsappSetting $setting)
    {
        if (!$setting->isConfigured()) {
            throw new RuntimeException('Preencha a URL, a chave e a instância da Evolution API.');
        }
    }

    /** Estado da conexão; "open" é conectada */
    public function state(): string
    {
        $response = $this->call(fn () => $this->http()->get('/instance/connectionState/' . rawurlencode($this->setting->instance)));

        return (string) ($response->json('instance.state') ?? 'desconhecido');
    }

    public function send(string $phone, string $text, ?string $imageUrl = null): void
    {
        $v1 = $this->setting->api_version === 'v1';

        if ($imageUrl) {
            $path = 'sendMedia';
            $content = [
                'mediatype' => 'image',
                'mimetype' => str_ends_with(strtolower($imageUrl), '.png') ? 'image/png' : 'image/jpeg',
                'fileName' => basename($imageUrl),
                'caption' => $text,
                'media' => $imageUrl,
            ];
            $payload = $v1 ? ['mediaMessage' => $content] : $content;
        } else {
            $path = 'sendText';
            $payload = $v1 ? ['textMessage' => ['text' => $text]] : ['text' => $text];
        }

        $this->call(fn () => $this->http()->post(
            "/message/{$path}/" . rawurlencode($this->setting->instance),
            ['number' => $phone] + $payload
        ));
    }

    private function call(\Closure $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException) {
            throw new RuntimeException('A Evolution API não respondeu.');
        }

        if ($response->successful()) {
            return $response;
        }

        $detail = $response->json('response.message') ?? $response->json('message') ?? '';
        $detail = is_string($detail) ? $detail : json_encode($detail, JSON_UNESCAPED_UNICODE);
        throw new RuntimeException(mb_substr("Evolution API: erro {$response->status()}. {$detail}", 0, 500));
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->setting->base_url, '/'))
            ->withHeaders(['apikey' => $this->setting->api_key])
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }
}
