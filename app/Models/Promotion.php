<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Promotion extends Model
{
    public const AUDIENCES = [
        'all' => 'Todos que autorizaram',
        'depositors' => 'Quem já depositou',
        'no_deposit' => 'Quem nunca depositou',
        'inactive' => 'Quem não joga há 15 dias',
    ];

    protected $fillable = [
        'title',
        'message',
        'image',
        'active',
        'starts_at',
        'ends_at',
        'audience',
        'bonus_percent',
        'min_deposit',
        'max_bonus',
        'max_uses_per_user',
        'rollover',
    ];

    protected $casts = [
        'active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
    ];

    public function uses(): HasMany
    {
        return $this->hasMany(PromotionUse::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class);
    }
}
