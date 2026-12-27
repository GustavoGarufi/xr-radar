<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CollectionRun extends Model
{
    protected $guarded = [];

    public $incrementing = false;

    protected $keyType = 'string';

    protected function casts(): array
    {
        return [
            'as_of' => 'datetime',
            'capped' => 'boolean',
            'partial_coverage' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'deadline_at' => 'datetime',
        ];
    }

    public function units(): HasMany
    {
        return $this->hasMany(CollectionUnit::class, 'run_id');
    }
}
