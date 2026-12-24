<?php

namespace App\Models\Concerns;

/**
 * Grava quando o depósito ou saque foi pago. Os relatórios usam essa data, e não a de criação:
 * um Pix gerado às 23h58 e pago às 0h05 pertence ao dia seguinte.
 */
trait HasPaidAt
{
    protected static function bootHasPaidAt(): void
    {
        static::saving(function ($model) {
            if ((int) $model->status === 1) {
                $model->paid_at ??= now();
            } elseif ($model->isDirty('status')) {
                $model->paid_at = null;
            }
        });
    }
}
