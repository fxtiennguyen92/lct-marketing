<?php

use App\Modules\Progress\ProgressServiceProvider;
use App\Modules\Radar\RadarServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    RadarServiceProvider::class,
    ProgressServiceProvider::class,
];
