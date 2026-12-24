<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cada envio de saque pela DigitoPay.
 */
class DigitoPayPayment extends Model
{
    use HasFactory;

    public const PENDING = 0;
    public const PAID = 1;
    public const FAILED = 2;

    protected $table = 'digito_pay_payments';

    protected $fillable = [
        'payment_id',
        'idempotency_key',
        'user_id',
        'withdrawal_id',
        'withdrawal_type',
        'pix_key',
        'pix_type',
        'amount',
        'observation',
        'status',
    ];

    protected $casts = ['status' => 'integer'];

    public static function typeOf(Model $withdrawal): string
    {
        return $withdrawal instanceof AffiliateWithdraw ? 'affiliate' : 'user';
    }

    /**
     * Último envio feito para o saque.
     */
    public static function latestFor(Model $withdrawal): ?self
    {
        return self::where('withdrawal_type', self::typeOf($withdrawal))
            ->where('withdrawal_id', $withdrawal->id)
            ->latest('id')
            ->first();
    }

    public function withdrawal(): Withdrawal|AffiliateWithdraw|null
    {
        return $this->withdrawal_type === 'affiliate'
            ? AffiliateWithdraw::lockForUpdate()->find($this->withdrawal_id)
            : Withdrawal::lockForUpdate()->find($this->withdrawal_id);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
