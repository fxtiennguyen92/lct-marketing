<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MetricDaily extends Model
{
    protected $table = 'metrics_daily';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'value' => 'float',
            'is_final' => 'boolean',
            'fetched_at' => 'datetime',
        ];
    }
}
