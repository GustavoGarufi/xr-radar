<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ObservationLanguageSnapshot extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'bytes' => 'integer',
            'position' => 'integer',
        ];
    }

    public function observation(): BelongsTo
    {
        return $this->belongsTo(Observation::class);
    }
}
