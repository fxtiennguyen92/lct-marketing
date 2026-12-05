<?php

namespace App\Modules\Progress\Models;

use App\Modules\Progress\Support\Cells;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgressSheet extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['included' => 'boolean', 'two_row_header' => 'boolean', 'outside_default_range' => 'boolean'];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(ProgressSource::class, 'source_id');
    }

    public function mapping(): ?ProgressMapping
    {
        return $this->signature ? ProgressMapping::where('source_id', $this->source_id)->where('signature', $this->signature)->first() : null;
    }

    /** Ô chứa STT, ví dụ "B3". */
    public function headerCell(): ?string
    {
        return $this->header_row ? Cells::columnLetter($this->header_col - 1).$this->header_row : null;
    }
}
