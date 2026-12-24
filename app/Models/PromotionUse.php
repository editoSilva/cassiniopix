<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PromotionUse extends Model
{
    protected $fillable = ['promotion_id', 'user_id', 'transaction_id', 'deposit_amount', 'bonus_amount'];
}
