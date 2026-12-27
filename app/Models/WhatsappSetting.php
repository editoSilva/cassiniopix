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
        'welcome_enabled',
        'welcome_template',
    ];

    protected $hidden = ['api_key', 'webhook_token'];

    protected $casts = [
        'enabled' => 'boolean',
        'deposit_enabled' => 'boolean',
        'invite_enabled' => 'boolean',
        'welcome_enabled' => 'boolean',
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
            'welcome_template' => 'Olá, {nome}! Sua conta na {site} foi criada com sucesso. Proibido para menores de 18 anos. Jogue com responsabilidade.',
        ]);
        $setting->webhook_token = Str::random(48);
        $setting->save();

        return $setting->refresh();
    }

    /** O .env tem prioridade sobre o que foi salvo no painel */
    public function credential(string $field): ?string
    {
        return config("services.evolution.{$field}") ?: $this->{$field};
    }

    public function isConfigured(): bool
    {
        return $this->credential('base_url') && $this->credential('api_key') && $this->instance;
    }
}
