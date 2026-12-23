<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LevelCommission extends Model
{
    protected $fillable = [
        'user_id',
        'player_id',
        'order_id',
        'level',
        'percent',
        'house_result',
        'commission',
        'payment_id',
    ];
}
