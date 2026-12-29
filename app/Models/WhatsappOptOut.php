<?php

namespace App\Models;

use App\Services\Whatsapp\WhatsappOutbox;
use Illuminate\Database\Eloquent\Model;

/** Quem pediu para não receber mais. Vale para qualquer lista, mesmo que o número seja subido de novo. */
class WhatsappOptOut extends Model
{
    protected $guarded = [];

    public static function key(?string $phone): ?string
    {
        $phone = WhatsappOutbox::normalizePhone($phone);

        return $phone ? substr($phone, 2, 2) . substr($phone, -8) : null;
    }

    public static function set(string $phone, bool $out): void
    {
        if (!$key = self::key($phone)) {
            return;
        }
        $out ? self::firstOrCreate(['phone_key' => $key]) : self::where('phone_key', $key)->delete();
    }

    public static function has(string $phone): bool
    {
        return self::where('phone_key', self::key($phone))->exists();
    }
}
