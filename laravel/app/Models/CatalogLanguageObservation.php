<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CatalogLanguageObservation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'observed_on' => 'date',
            'project_count' => 'integer',
            'visible_count' => 'integer',
            'contributing_project_count' => 'integer',
            'new_cohort_count' => 'integer',
            'historical_cohort_count' => 'integer',
        ];
    }
}
