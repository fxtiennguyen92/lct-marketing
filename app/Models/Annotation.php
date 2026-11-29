<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Annotation extends Model
{
    protected $fillable = ['company_id', 'date', 'label', 'created_by'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
