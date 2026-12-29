<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccountIdentityRegistry extends Model
{
    protected $table = 'account_identity_registry';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'verified_at' => 'datetime',
        ];
    }
}
