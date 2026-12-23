<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LevelPayment extends Model
{
    protected $fillable = [
        'user_id',
        'paid_by',
        'amount',
    ];
}
