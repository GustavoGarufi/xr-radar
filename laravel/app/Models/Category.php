<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Category extends Model
{
    protected $guarded = [];

    public function topics(): BelongsToMany
    {
        return $this->belongsToMany(Topic::class);
    }
}
