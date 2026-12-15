<?php

namespace App\Modules\MktPlan\Models;

use Illuminate\Database\Eloquent\Model;

/** Đơn giá sản xuất nội dung (VND), giá thấp – cao. */
class RateCard extends Model
{
    protected $table = 'mkt_rate_cards';

    protected $guarded = ['id'];

    public function isPriced(): bool
    {
        return $this->price_low !== null && $this->price_high !== null;
    }
}
