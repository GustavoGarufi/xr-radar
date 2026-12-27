<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiscoverySetting extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'active' => 'boolean',
        ];
    }
}
