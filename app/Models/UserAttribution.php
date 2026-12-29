<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Campanha (UTM) que trouxe o jogador */
class UserAttribution extends Model
{
    protected $guarded = [];

    protected $casts = ['clicked_at' => 'datetime'];
}
