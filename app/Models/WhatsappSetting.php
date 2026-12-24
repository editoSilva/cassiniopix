<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class WhatsappSetting extends Model
{
    protected $fillable = [
        'enabled',
        'base_url',
        'api_key',
        'instance',
        'api_version',
        'per_minute',
        'deposit_enabled',
        'deposit_template',
        'invite_enabled',
    ];

    protected $hidden = ['api_key', 'webhook_token'];

    protected $casts = [
        'enabled' => 'boolean',
        'deposit_enabled' => 'boolean',
        'invite_enabled' => 'boolean',
        'api_key' => 'encrypted',
    ];

    public static function current(): self
    {
        $setting = self::first();
        if ($setting) {
            return $setting;
        }

        $setting = new self([
            'deposit_template' => "Olá, {nome}! Seu depósito de {valor} foi confirmado e já está na sua conta.",
        ]);
        $setting->webhook_token = Str::random(48);
        $setting->save();

        return $setting->refresh();
    }

    public function isConfigured(): bool
    {
        return $this->base_url && $this->api_key && $this->instance;
    }
}
