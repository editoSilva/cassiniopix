<?php

namespace App\Services\Meta;

use App\Models\MetaSetting;
use App\Models\MetaTemplate;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Graph API da Meta: conta do WhatsApp Business, modelos de mensagem e webhook */
class MetaClient
{
    private const URL = 'https://graph.facebook.com/v27.0';

    private const MAX_PAGES = 50;

    public function __construct(private readonly MetaSetting $setting)
    {
        if (!$setting->isConfigured()) {
            throw new RuntimeException('Conecte o app da Meta primeiro, na página WhatsApp oficial.');
        }
    }

    public function accountName(): string
    {
        return (string) ($this->call(fn ($http) => $http->get("/{$this->setting->waba_id}", ['fields' => 'id,name']))['name'] ?? '');
    }

    /** Liga a conta do WhatsApp ao app: sem isso a Meta não manda avisos dela */
    public function subscribeAccount(): void
    {
        $this->call(fn ($http) => $http->post("/{$this->setting->waba_id}/subscribed_apps"));
    }

    /** Cadastra o endereço de avisos no app. A Meta chama o endereço na hora para conferir. */
    public function setWebhook(string $url): void
    {
        $this->call(
            fn ($http) => $http->post("/{$this->setting->app_id}/subscriptions", [
                'object' => 'whatsapp_business_account',
                'callback_url' => $url,
                'verify_token' => $this->setting->verify_token,
                'fields' => 'message_template_status_update,messages',
            ]),
            "{$this->setting->app_id}|{$this->setting->app_secret}"
        );
    }

    public function templates(): array
    {
        $templates = [];
        $after = null;

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $data = $this->call(fn ($http) => $http->get("/{$this->setting->waba_id}/message_templates", array_filter([
                'fields' => 'id,name,language,category,status,components,rejected_reason',
                'limit' => 100,
                'after' => $after,
            ])));
            array_push($templates, ...($data['data'] ?? []));
            $after = isset($data['paging']['next']) ? ($data['paging']['cursors']['after'] ?? null) : null;
            if (!$after) {
                return $templates;
            }
        }

        // Uma lista incompleta faria os modelos que faltam parecerem apagados
        throw new RuntimeException('A conta tem modelos demais para ler de uma vez.');
    }

    /** @return array{id: string, status?: string, category?: string} */
    public function createTemplate(array $template): array
    {
        $data = $this->call(fn ($http) => $http->post("/{$this->setting->waba_id}/message_templates", $template));
        if (empty($data['id'])) {
            throw new RuntimeException('A Meta não confirmou o envio. Clique em "Atualizar da Meta" antes de tentar de novo.');
        }

        return $data;
    }

    public function updateTemplate(string $id, array $template): void
    {
        $this->call(fn ($http) => $http->post("/{$id}", $template));
    }

    public function deleteTemplate(string $id, string $name): void
    {
        $this->call(fn ($http) => $http->delete("/{$this->setting->waba_id}/message_templates?" . http_build_query(['hsm_id' => $id, 'name' => $name])));
    }

    /** @return array<string, string> id do número => número e nome */
    public function phoneNumbers(): array
    {
        $data = $this->call(fn ($http) => $http->get("/{$this->setting->waba_id}/phone_numbers", ['fields' => 'id,display_phone_number,verified_name']));

        return collect($data['data'] ?? [])
            ->mapWithKeys(fn ($item) => [(string) $item['id'] => trim(($item['display_phone_number'] ?? '') . ' ' . ($item['verified_name'] ?? ''))])->all();
    }

    /** @return string identificador da mensagem, usado nos avisos de entrega */
    public function sendTemplate(string $phoneNumberId, string $to, MetaTemplate $template, array $params): string
    {
        $content = ['name' => $template->name, 'language' => ['code' => $template->language]];
        if ($params) {
            $content['components'] = [['type' => 'body', 'parameters' => array_map(fn ($text) => ['type' => 'text', 'text' => $text], $params)]];
        }

        $data = $this->call(fn ($http) => $http->post("/{$phoneNumberId}/messages", [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $to,
            'type' => 'template',
            'template' => $content,
        ]));

        return $data['messages'][0]['id'] ?? throw new RuntimeException('A Meta não confirmou o envio.');
    }

    private function call(\Closure $request, ?string $token = null): array
    {
        try {
            $response = $request($this->http($token ?? $this->setting->access_token));
        } catch (ConnectionException) {
            throw new RuntimeException('A Meta não respondeu. Tente de novo em instantes.');
        }

        if ($response->successful()) {
            return $response->json() ?? [];
        }

        $error = $response->json('error') ?? [];
        $code = (int) ($error['code'] ?? 0);
        $detail = trim(($error['error_user_title'] ?? '') . ' ' . ($error['error_user_msg'] ?? '')) ?: ($error['message'] ?? "HTTP {$response->status()}");
        $hint = match (true) {
            $code === 190 => ' O token expirou ou é inválido: gere outro na Meta e refaça a conexão.',
            $code === 10 || ($code >= 200 && $code < 300) => ' O token não tem permissão: confira as permissões e se a conta do WhatsApp foi atribuída ao usuário do sistema.',
            default => '',
        };

        throw new RuntimeException(mb_substr("Meta: {$detail}", 0, 600) . $hint, $code);
    }

    private function http(string $token): PendingRequest
    {
        return Http::baseUrl(self::URL)->withToken($token)->acceptJson()->asJson()->connectTimeout(10)->timeout(30);
    }
}
