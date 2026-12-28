<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiscoveryPartition extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'range_start' => 'date',
            'range_end' => 'date',
        ];
    }
}
