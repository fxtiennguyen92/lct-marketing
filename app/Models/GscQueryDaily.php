<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GscQueryDaily extends Model
{
    protected $table = 'gsc_queries_daily';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'ctr' => 'float',
            'position' => 'float',
            'is_final' => 'boolean',
        ];
    }
}
