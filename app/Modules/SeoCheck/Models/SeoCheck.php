<?php

namespace App\Modules\SeoCheck\Models;

use App\Modules\SeoCheck\Support\Check;
use Illuminate\Database\Eloquent\Model;

/**
 * Một lượt kiểm tra. results = ['steps' => [tên bước => ['status' => done|error, 'checks' => [...]]], 'meta' => [...]]
 *
 * @property array<string, mixed>|null $results
 * @property list<string> $steps
 */
class SeoCheck extends Model
{
    public const PENDING = 'pending';

    public const DONE = 'done';

    /** Lượt này được dùng lại (kết quả cũ trong vòng cache_hours giờ), không phải vừa tạo */
    public bool $wasReused = false;

    protected $fillable = ['uuid', 'url', 'url_hash', 'host', 'mode', 'status', 'steps', 'results', 'score', 'ip_hash', 'user_id', 'finished_at'];

    protected function casts(): array
    {
        return ['steps' => 'array', 'results' => 'array', 'finished_at' => 'datetime'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public static function hashUrl(string $url): string
    {
        return hash('sha256', $url);
    }

    public function isDone(): bool
    {
        return $this->status === self::DONE;
    }

    public function stepDone(string $step): bool
    {
        return isset($this->results['steps'][$step]);
    }

    /** @return list<string> */
    public function pendingSteps(): array
    {
        return array_values(array_filter($this->steps, fn ($s) => ! $this->stepDone($s)));
    }

    /** @return array<string, mixed> */
    public function meta(): array
    {
        return $this->results['meta'] ?? [];
    }

    /** @return list<array<string, mixed>> */
    public function checks(): array
    {
        $all = [];
        foreach ($this->steps as $step) {
            foreach ($this->results['steps'][$step]['checks'] ?? [] as $check) {
                $all[] = $check;
            }
        }

        return $all;
    }

    /** @return array<string, int> số tiêu chí theo trạng thái */
    public function counts(): array
    {
        $counts = [Check::FAIL => 0, Check::WARN => 0, Check::PASS => 0, Check::INFO => 0];
        foreach ($this->checks() as $check) {
            $counts[$check['status']] = ($counts[$check['status']] ?? 0) + 1;
        }

        return $counts;
    }
}
