<?php

namespace App\Support;

use App\Models\User;
use App\Models\UserAttribution;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * UTMs do link de entrada. Ficam num cookie até o cadastro; vale o último link com UTM aberto.
 */
class Utm
{
    public const COOKIE = 'site_utm';

    public const DAYS = 30;

    public const FIELDS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];

    /** Cookie com as UTMs do endereço aberto, ou null se ele não tem nenhuma */
    public static function cookie(Request $request): ?Cookie
    {
        $values = self::clean($request->query());
        if (!$values) {
            return null;
        }

        $values['landing_page'] = mb_substr('/' . ltrim($request->path(), '/'), 0, 191);
        $values['clicked_at'] = now()->timestamp;

        return Cookie::create(self::COOKIE, json_encode($values), now()->addDays(self::DAYS), '/', null, $request->isSecure(), true);
    }

    /** Grava a origem do jogador recém-cadastrado. Uma falha aqui não pode impedir o cadastro. */
    public static function attach(User $user, Request $request): void
    {
        try {
            $data = json_decode((string) $request->cookies->get(self::COOKIE), true);
            $values = is_array($data) ? self::clean($data) : [];
            if (!$values) {
                return;
            }

            // O cookie vem do navegador: nada dele é usado sem conferir
            $page = $data['landing_page'] ?? null;
            $clicked = $data['clicked_at'] ?? null;
            $isRecent = is_int($clicked) && $clicked <= now()->timestamp && $clicked >= now()->subDays(self::DAYS + 1)->timestamp;

            UserAttribution::firstOrCreate(['user_id' => $user->id], $values + [
                'landing_page' => is_string($page) ? mb_substr(mb_scrub($page), 0, 191) : null,
                'clicked_at' => $isRecent ? now()->setTimestamp($clicked) : null,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Link do site com as UTMs. Mantém o que o link já tinha, como o código do afiliado. */
    public static function link(string $page, array $utms): string
    {
        $parts = parse_url(trim($page)) ?: [];
        parse_str($parts['query'] ?? '', $query);
        $query = array_merge($query, self::clean($utms));

        return url(ltrim($parts['path'] ?? '', '/')) . ($query ? '?' . http_build_query($query) : '');
    }

    /** @return array<string, string> só as UTMs preenchidas */
    private static function clean(array $input): array
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $value = $input[$field] ?? null;
            if (!is_string($value)) {
                continue;
            }
            $value = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', mb_scrub($value)));
            if ($value !== '') {
                $values[$field] = mb_substr($value, 0, 150);
            }
        }

        return $values;
    }
}
