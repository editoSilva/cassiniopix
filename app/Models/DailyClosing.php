<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyClosing extends Model
{
    protected $fillable = ['date', 'summary', 'levels', 'games', 'closed_by'];

    protected $casts = [
        'date' => 'date:Y-m-d',
        'summary' => 'array',
        'levels' => 'array',
        'games' => 'array',
    ];
}
