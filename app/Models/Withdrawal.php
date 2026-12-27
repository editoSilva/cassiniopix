<?php

namespace App\Models;

use App\Models\Concerns\HasPaidAt;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class
Withdrawal extends Model
{
    use HasFactory, HasPaidAt;

    public const PIX_TYPES = ['document', 'email', 'phoneNumber', 'randomKey'];

    public static function pixKeyRules(mixed $type): array
    {
        return match ($type) {
            'document' => ['required', 'string', 'cpf_ou_cnpj'],
            'email' => ['required', 'string', 'email', 'max:191'],
            default => ['required', 'string', 'max:191'],
        };
    }

    /**
     * The database table used by the model.
     *
     * @var string
     */
    protected $table = 'withdrawals';
    protected $appends = ['dateHumanReadable', 'createdAt'];

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'payment_id',
        'external_id',
        'user_id',
        'amount',
        'type',
        'bank_info',
        'type',
        'proof',
        'pix_key',
        'pix_type',
        'currency',
        'symbol',
        'status',

    ];


    /**
     * @return mixed
     */
    public function getCreatedAtAttribute()
    {
        return Carbon::parse($this->attributes['created_at']);
    }

    /**
     * @return mixed
     */
    public function getDateHumanReadableAttribute()
    {
        return Carbon::parse($this->created_at)->diffForHumans();
    }

    /**
     * @return BelongsTo
     */
    public function user() : BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
