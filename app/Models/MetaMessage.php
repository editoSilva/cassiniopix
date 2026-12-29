<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MetaMessage extends Model
{
    /** Já aceitas pela Meta, na ordem em que acontecem */
    public const DELIVERY = ['sent', 'delivered', 'read'];

    protected $guarded = [];

    protected $casts = ['params' => 'array', 'sent_at' => 'datetime'];
}
