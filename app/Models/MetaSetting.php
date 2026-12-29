<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** App da Meta e conta do WhatsApp Business ligados ao painel */
class MetaSetting extends Model
{
    protected $guarded = [];

    protected $hidden = ['app_secret', 'access_token', 'verify_token'];

    protected $casts = [
        'app_secret' => 'encrypted',
        'access_token' => 'encrypted',
        'connected_at' => 'datetime',
        'webhook_at' => 'datetime',
        'last_event_at' => 'datetime',
        'synced_at' => 'datetime',
    ];

    public static function current(): self
    {
        return self::first() ?? self::create(['verify_token' => Str::random(48)])->refresh();
    }

    public function isConfigured(): bool
    {
        return $this->app_id && $this->app_secret && $this->waba_id && $this->access_token;
    }
}
