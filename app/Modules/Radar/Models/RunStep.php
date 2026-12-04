<?php

namespace App\Modules\Radar\Models;

use Illuminate\Database\Eloquent\Model;

class RunStep extends Model
{
    protected $table = 'radar_run_steps';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'meta' => 'array'];
    }
}
