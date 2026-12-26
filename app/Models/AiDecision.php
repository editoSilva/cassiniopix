<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * O que a IA decidiu para um jogador em uma avaliação.
 */
class AiDecision extends Model
{
    public const ACTIONS = [
        'nenhuma' => 'Não enviar',
        'pix_pendente' => 'Pix não concluído',
        'primeiro_deposito' => 'Primeiro depósito',
        'voltar' => 'Voltar ao site',
        'saldo_parado' => 'Saldo parado',
        'promocao' => 'Promoção no ar',
    ];

    public const STATUSES = [
        'none' => 'Sem mensagem',
        'review' => 'Aguardando aprovação',
        'approved' => 'Aprovada',
        'discarded' => 'Descartada',
        'blocked' => 'Barrada',
    ];

    protected $guarded = [];

    protected $casts = ['signals' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(WhatsappMessage::class, 'whatsapp_message_id');
    }
}
