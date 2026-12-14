<?php

namespace Tests\Feature\SeoCheck;

use App\Modules\SeoCheck\Support\HostResolver;

/** Phân giải tên miền giả cho test: mặc định mọi tên miền ra một IP công khai, có thể gán IP riêng. */
class FakeResolver extends HostResolver
{
    /** @param  array<string, list<string>>  $map */
    public function __construct(public array $map = []) {}

    public function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        return $this->map[$host] ?? ['93.184.216.34'];
    }
}
