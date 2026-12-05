<?php

namespace App\Modules\Radar\Models;

use Illuminate\Database\Eloquent\Model;

class TrendPoint extends Model
{
    protected $table = 'radar_trend_points';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'value' => 'float'];
    }
}
