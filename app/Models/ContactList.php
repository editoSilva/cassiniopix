<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Lista de contatos subida por planilha */
class ContactList extends Model
{
    protected $guarded = [];

    protected $casts = ['import' => 'array'];

    public function contacts(): HasMany
    {
        return $this->hasMany(Contact::class);
    }
}
