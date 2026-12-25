<?php

namespace App\Services\Betting;

use App\Models\Setting;

class Modules
{
    /** Modalidades ligadas no painel. Enquanto nada foi salvo lá, vale o BETTING_MODULES do .env. */
    public static function enabled(): array
    {
        $slugs = Setting::first()?->betting_modules ?? config('betting.enabled');

        return array_intersect_key(config('betting.modules'), array_flip($slugs));
    }

    public static function isEnabled(string $module): bool
    {
        return isset(self::enabled()[$module]);
    }
}
