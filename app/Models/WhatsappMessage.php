<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WhatsappMessage extends Model
{
    public const KINDS = [
        'deposit' => 'Depósito',
        'promotion' => 'Promoção',
        'system' => 'Resposta automática',
    ];

    public const STATUSES = [
        'pending' => 'Na fila',
        'sending' => 'Enviando',
        'sent' => 'Enviada',
        'failed' => 'Falhou',
        'canceled' => 'Cancelada',
    ];

    protected $fillable = [
        'user_id',
        'promotion_id',
        'kind',
        'phone',
        'body',
        'image',
        'status',
        'error',
        'dedupe_key',
        'sent_at',
    ];

    protected $casts = ['sent_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
