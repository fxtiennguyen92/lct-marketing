<?php

namespace App\Modules\Progress\Models;

use Illuminate\Database\Eloquent\Model;

class ProgressMapping extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['labels' => 'array', 'mapping' => 'array', 'notes' => 'array', 'confirmed' => 'boolean'];
    }

    public function sheets()
    {
        return ProgressSheet::where('source_id', $this->source_id)->where('signature', $this->signature)->orderBy('id');
    }
}
