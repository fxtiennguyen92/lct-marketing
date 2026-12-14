<?php

namespace App\Modules\SeoCheck\Support;

use RuntimeException;

/** Link không được phép tải: sai giao thức/cổng, không phân giải được, hoặc trỏ vào mạng nội bộ. */
class UnsafeUrlException extends RuntimeException {}
