<?php

namespace App\Modules\Radar\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;

class RawItem extends Model
{
    protected $table = 'radar_raw_items';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array', 'collected_at' => 'datetime', 'collected_date' => 'date', 'metric' => 'float'];
    }

    public function industry(): BelongsTo
    {
        return $this->belongsTo(Industry::class);
    }

    /** Lấy giá trị trong payload theo đường dẫn dấu chấm, đổi mảng thành chuỗi để hiện trong bảng. */
    public function field(string $path): mixed
    {
        $value = Arr::get($this->payload ?? [], $path);
        if (is_bool($value)) {
            return $value ? 'Có' : '';
        }
        if (is_array($value)) {
            return implode(', ', array_map(fn ($v) => is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_UNICODE), $value));
        }

        return $value;
    }
}
