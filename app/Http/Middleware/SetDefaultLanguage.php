<?php

namespace App\Http\Middleware;

use App\Support\SiteLanguage;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

class SetDefaultLanguage
{
    /** Os painéis são só em português */
    private const PANELS = ['dash', 'dash/*', 'affiliate', 'affiliate/*', 'livewire/*'];

    public function handle(Request $request, Closure $next)
    {
        if ($request->is(...self::PANELS)) {
            return $next($request);
        }

        if ($request->isMethod('GET') && !$request->is('api/*') && ($redirect = $this->chooseLanguage($request))) {
            return $redirect;
        }

        app()->setLocale(SiteLanguage::ALL[SiteLanguage::current($request)]['locale']);

        return $next($request);
    }

    /** /es/pagina?code=X ou /pagina?code=X&lang=es: salva o idioma e abre /pagina?code=X */
    private function chooseLanguage(Request $request)
    {
        $path = $request->path();
        $query = $request->query();

        if (preg_match('#^(' . implode('|', array_keys(SiteLanguage::ALL)) . ')(?:/+(.*))?$#', $path, $match)) {
            $code = $match[1];
            $path = $match[2] ?? '';
        } elseif (!($code = SiteLanguage::normalize($query['lang'] ?? null))) {
            return null;
        }
        unset($query['lang']);

        return redirect()
            ->to(url('/' . ltrim($path, '/')) . ($query ? '?' . http_build_query($query) : ''))
            ->withCookie(Cookie::create(SiteLanguage::COOKIE, $code, now()->addYear(), '/', null, $request->isSecure(), false));
    }
}
