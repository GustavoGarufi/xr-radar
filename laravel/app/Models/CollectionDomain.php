<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CollectionDomain extends Model
{
    protected $primaryKey = 'domain';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'paused' => 'boolean',
            'last_success_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'retry_after' => 'datetime',
            'next_due_at' => 'datetime',
        ];
    }
}
