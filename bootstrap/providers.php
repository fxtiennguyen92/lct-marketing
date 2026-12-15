<?php

use App\Modules\MktPlan\MktPlanServiceProvider;
use App\Modules\Progress\ProgressServiceProvider;
use App\Modules\Radar\RadarServiceProvider;
use App\Modules\SeoCheck\SeoCheckServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    RadarServiceProvider::class,
    ProgressServiceProvider::class,
    SeoCheckServiceProvider::class,
    MktPlanServiceProvider::class,
];
