<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Disparo de um modelo aprovado para uma lista */
class MetaCampaign extends Model
{
    /** Situação => [rótulo, cor] */
    public const STATUSES = [
        'running' => ['Enviando', 'info'],
        'paused' => ['Pausado', 'warning'],
        'finished' => ['Concluído', 'success'],
        'canceled' => ['Cancelado', 'gray'],
    ];

    protected $guarded = [];

    public function template(): BelongsTo
    {
        return $this->belongsTo(MetaTemplate::class, 'meta_template_id');
    }

    public function contactList(): BelongsTo
    {
        return $this->belongsTo(ContactList::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MetaMessage::class);
    }
}
