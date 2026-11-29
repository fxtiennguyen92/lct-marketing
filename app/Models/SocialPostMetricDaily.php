<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SocialPostMetricDaily extends Model
{
    protected $table = 'social_post_metrics_daily';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'fetched_at' => 'datetime'];
    }
}
