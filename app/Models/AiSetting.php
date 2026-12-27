<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiSetting extends Model
{
    public const MODELS = [
        'gpt-6-luna' => 'GPT-6 Luna (mais barato)',
        'gpt-6.1-terra' => 'GPT-6.1 Terra (intermediário)',
        'gpt-6.2-sol' => 'GPT-6.2 Sol (mais caro)',
    ];

    protected $fillable = [
        'enabled',
        'auto_send',
        'api_key',
        'model',
        'daily_limit',
        'cooldown_days',
        'loss_limit',
        'instructions',
    ];

    protected $hidden = ['api_key'];

    protected $casts = [
        'enabled' => 'boolean',
        'auto_send' => 'boolean',
        'api_key' => 'encrypted',
        'loss_limit' => 'float',
    ];

    /** O .env tem prioridade sobre o que foi salvo no painel */
    public function key(): ?string
    {
        return config('services.openai.api_key') ?: $this->api_key;
    }

    public static function current(): self
    {
        return self::first() ?? self::create()->refresh();
    }
}
