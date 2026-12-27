<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuotaCooldown extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['cool_until' => 'datetime'];
    }
}
