<?php

namespace App\Modules\MktPlan\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Persona extends Model
{
    protected $table = 'mkt_personas';

    protected $guarded = ['id', 'brief_id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'targeting' => 'array', 'is_primary' => 'boolean'];
    }

    public function brief(): BelongsTo
    {
        return $this->belongsTo(Brief::class);
    }
}
