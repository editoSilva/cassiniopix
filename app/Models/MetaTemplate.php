<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Modelo de mensagem do WhatsApp, como está na Meta */
class MetaTemplate extends Model
{
    public const CATEGORIES = [
        'MARKETING' => 'Marketing (promoções e novidades)',
        'UTILITY' => 'Utilidade (aviso sobre algo que o cliente fez)',
    ];

    public const LANGUAGES = ['pt_BR' => 'Português (Brasil)', 'en_US' => 'Inglês (EUA)', 'es' => 'Espanhol'];

    /** Situação => [rótulo, cor] */
    public const STATUSES = [
        'PENDING' => ['Em análise', 'warning'],
        'IN_APPEAL' => ['Em recurso', 'warning'],
        'APPROVED' => ['Aprovado', 'success'],
        'REINSTATED' => ['Aprovado', 'success'],
        'REJECTED' => ['Recusado', 'danger'],
        'PAUSED' => ['Pausado', 'danger'],
        'DISABLED' => ['Desativado', 'danger'],
        'LOCKED' => ['Bloqueado', 'danger'],
        'FLAGGED' => ['Qualidade baixa', 'danger'],
        'LIMIT_EXCEEDED' => ['Limite atingido', 'danger'],
        'PENDING_DELETION' => ['Sendo apagado', 'gray'],
        'DELETED' => ['Apagado', 'gray'],
        'ARCHIVED' => ['Arquivado', 'gray'],
    ];

    public const REASONS = [
        'ABUSIVE_CONTENT' => 'Conteúdo abusivo ou contra as políticas',
        'CATEGORY_NOT_AVAILABLE' => 'Categoria indisponível',
        'INCORRECT_CATEGORY' => 'Categoria errada para este texto',
        'INVALID_FORMAT' => 'Formato inválido',
        'PROMOTIONAL' => 'Texto promocional fora da categoria Marketing',
        'SCAM' => 'Identificado como possível golpe',
        'TAG_CONTENT_MISMATCH' => 'O texto não combina com a categoria ou o idioma',
    ];

    protected $guarded = [];

    protected $casts = ['components' => 'array', 'reviewed_at' => 'datetime'];

    public static function statusLabel(string $status): string
    {
        return self::STATUSES[$status][0] ?? $status;
    }

    public static function statusColor(string $status): string
    {
        return self::STATUSES[$status][1] ?? 'gray';
    }

    public function component(string $type): ?array
    {
        return collect($this->components)->first(fn ($item) => strtoupper($item['type'] ?? '') === $type);
    }

    public function reasonLabel(): ?string
    {
        return $this->reason ? (self::REASONS[$this->reason] ?? $this->reason) : null;
    }
}
