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
            throw new RuntimeException('Preencha a URL e a chave da Evolution API e crie a conexão.');
        }
    }

    /** Estado da conexão; "open" é conectada */
    public function state(): string
    {
        $response = $this->call(fn () => $this->http()->get('/instance/connectionState/' . rawurlencode($this->setting->instance)));

        return (string) ($response->json('instance.state') ?? 'desconhecido');
    }

    /**
     * Cria a instância na Evolution.
     *
     * @return string|null QR Code (data URI), se já veio na resposta
     */
    public function create(): ?string
    {
        return $this->qrCode($this->call(fn () => $this->http()->post('/instance/create', [
            'instanceName' => $this->setting->instance,
            'integration' => 'WHATSAPP-BAILEYS',
            'qrcode' => true,
        ])));
    }

    /** QR Code atual, ou null enquanto a Evolution não gera um */
    public function connect(): ?string
    {
        return $this->qrCode($this->call(fn () => $this->http()->get('/instance/connect/' . rawurlencode($this->setting->instance))));
    }

    public function logout(): void
    {
        $this->call(fn () => $this->http()->delete('/instance/logout/' . rawurlencode($this->setting->instance)));
    }

    /** Faz a Evolution avisar o site quando chega uma mensagem. Substitui o webhook atual da instância. */
    public function setWebhook(string $url): void
    {
        $events = ['MESSAGES_UPSERT'];
        $payload = $this->setting->api_version === 'v1'
            ? ['enabled' => true, 'url' => $url, 'webhook_by_events' => false, 'webhook_base64' => false, 'events' => $events]
            : ['webhook' => ['enabled' => true, 'url' => $url, 'byEvents' => false, 'base64' => false, 'events' => $events]];

        $this->call(fn () => $this->http()->post('/webhook/set/' . rawurlencode($this->setting->instance), $payload));
    }

    private function qrCode(Response $response): ?string
    {
        $image = $response->json('base64') ?? $response->json('qrcode.base64');

        return is_string($image) && preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]+$#', $image) ? $image : null;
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
        throw new RuntimeException(mb_substr("Evolution API: erro {$response->status()}. {$detail}", 0, 500), $response->status());
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim($this->setting->credential('base_url'), '/'))
            ->withHeaders(['apikey' => $this->setting->credential('api_key')])
            ->acceptJson()
            ->asJson()
            ->timeout(30);
    }
}
