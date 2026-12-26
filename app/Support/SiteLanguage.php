<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Idiomas do site. O link /es, /en ou /pt (ou ?lang=es em qualquer página) escolhe o idioma,
 * que fica salvo num cookie. Os textos estão em public/assets/lang.
 */
class SiteLanguage
{
    public const COOKIE = 'site_lang';

    public const DEFAULT = 'pt';

    /** código do link => idioma do Laravel, nome e bandeira */
    public const ALL = [
        'pt' => ['locale' => 'pt_BR', 'name' => 'Português', 'flag' => 'br'],
        'en' => ['locale' => 'en', 'name' => 'English', 'flag' => 'us'],
        'es' => ['locale' => 'es', 'name' => 'Español', 'flag' => 'es'],
    ];

    /** Aceita também pt-BR, pt_BR, en-US, es-MX... */
    public static function normalize(mixed $code): ?string
    {
        $code = is_string($code) ? strtolower(substr($code, 0, 2)) : '';

        return isset(self::ALL[$code]) ? $code : null;
    }

    public static function current(Request $request): string
    {
        return self::normalize($request->cookies->get(self::COOKIE)) ?? self::DEFAULT;
    }

    /** Link para uma página do site já no idioma. Aceita caminho ou endereço completo do site. */
    public static function link(string $code, string $page = '/'): string
    {
        $parts = parse_url(trim($page)) ?: [];
        $path = trim($parts['path'] ?? '', '/');
        $path = preg_replace('#^(' . implode('|', array_keys(self::ALL)) . ')(/|$)#', '', $path);

        parse_str($parts['query'] ?? '', $query);
        unset($query['lang']);

        return url($code . ($path === '' ? '' : '/' . $path)) . ($query ? '?' . http_build_query($query) : '');
    }
}
