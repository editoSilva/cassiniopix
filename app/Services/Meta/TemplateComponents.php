<?php

namespace App\Services\Meta;

use App\Models\MetaTemplate;

/** Converte o formulário do painel no formato da Meta, e o contrário */
class TemplateComponents
{
    private const BUTTONS = ['QUICK_REPLY', 'URL', 'PHONE_NUMBER'];

    /** @return int[] números das variáveis {{1}}, {{2}}..., sem repetir */
    public static function variables(?string $body): array
    {
        preg_match_all('/\{\{(\d+)\}\}/', (string) $body, $matches);
        $numbers = array_values(array_unique(array_map('intval', $matches[1])));
        sort($numbers);

        return $numbers;
    }

    /** Erro que faria a Meta recusar o texto, ou null */
    public static function bodyError(string $body): ?string
    {
        $body = trim($body);
        $numbers = self::variables($body);

        return match (true) {
            (bool) preg_match('/[{}]/', preg_replace('/\{\{\d+\}\}/', '', $body)) => 'Escreva as variáveis assim: {{1}}, {{2}}.',
            $numbers !== ($numbers ? range(1, count($numbers)) : []) => 'Numere as variáveis em sequência, começando em {{1}}.',
            (bool) preg_match('/^\{\{\d+\}\}|\{\{\d+\}\}$/', $body) => 'O texto não pode começar nem terminar com uma variável.',
            default => null,
        };
    }

    public static function fromForm(array $data): array
    {
        $components = [];
        if (filled($data['header'] ?? null)) {
            $components[] = ['type' => 'HEADER', 'format' => 'TEXT', 'text' => trim($data['header'])];
        }

        $text = trim(str_replace("\r\n", "\n", $data['body']));
        $body = ['type' => 'BODY', 'text' => $text];
        if ($numbers = self::variables($text)) {
            $body['example'] = ['body_text' => [array_map(fn ($number) => trim((string) ($data["example_{$number}"] ?? '')), $numbers)]];
        }
        $components[] = $body;

        if (filled($data['footer'] ?? null)) {
            $components[] = ['type' => 'FOOTER', 'text' => trim($data['footer'])];
        }

        // A Meta exige que os botões do mesmo tipo de resposta fiquem juntos
        $buttons = collect($data['buttons'] ?? [])
            ->sortBy(fn ($button) => array_search($button['type'], self::BUTTONS, true))
            ->map(fn ($button) => ['type' => $button['type'], 'text' => trim($button['text'])] + match ($button['type']) {
                'URL' => ['url' => $button['url']],
                'PHONE_NUMBER' => ['phone_number' => '+' . preg_replace('/\D/', '', $button['phone_number'])],
                default => [],
            })->values()->all();
        if ($buttons) {
            $components[] = ['type' => 'BUTTONS', 'buttons' => $buttons];
        }

        return $components;
    }

    public static function toForm(MetaTemplate $template): array
    {
        $examples = [];
        foreach ($template->component('BODY')['example']['body_text'][0] ?? [] as $index => $value) {
            $examples['example_' . ($index + 1)] = $value;
        }

        return [
            'name' => $template->name,
            'language' => $template->language,
            'category' => $template->category,
            'header' => $template->component('HEADER')['text'] ?? null,
            'body' => $template->component('BODY')['text'] ?? '',
            'footer' => $template->component('FOOTER')['text'] ?? null,
            'buttons' => $template->component('BUTTONS')['buttons'] ?? [],
        ] + $examples;
    }

    /** Falso para o que este formulário não sabe montar, como imagem no topo: editar por aqui perderia essa parte */
    public static function isEditable(MetaTemplate $template): bool
    {
        $header = $template->component('HEADER');
        $buttons = $template->component('BUTTONS')['buttons'] ?? [];
        $types = array_map(fn ($item) => strtoupper($item['type'] ?? ''), $template->components);

        return !array_diff($types, ['HEADER', 'BODY', 'FOOTER', 'BUTTONS'])
            && isset(MetaTemplate::CATEGORIES[$template->category])
            && (!$header || (($header['format'] ?? '') === 'TEXT' && !str_contains($header['text'] ?? '', '{{')))
            && !preg_match('/\{\{(?!\d+\}\})/', $template->component('BODY')['text'] ?? '')
            && !array_filter($buttons, fn ($button) => !in_array($button['type'] ?? '', self::BUTTONS, true) || str_contains($button['url'] ?? '', '{{'));
    }
}
