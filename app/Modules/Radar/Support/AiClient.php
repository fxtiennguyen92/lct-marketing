<?php

namespace App\Modules\Radar\Support;

use App\Models\Setting;
use App\Modules\Radar\Models\AiCall;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Gọi Claude trực tiếp từ web cho các thao tác tương tác (viết lại ý tưởng, trang Thử nghiệm).
 * Việc chạy theo lô hằng ngày do radar làm, không qua đây.
 *
 * Mọi lời gọi được ghi vào radar_ai_calls (prompt, kết quả, token, chi phí) để admin xem.
 */
class AiClient
{
    public const SETTING_KEY = 'radar.anthropic_key';

    public static function apiKey(): ?string
    {
        return Setting::get(self::SETTING_KEY) ?: config('radar.ai.api_key');
    }

    public static function configured(): bool
    {
        return (bool) self::apiKey();
    }

    public static function model(string $tier): string
    {
        return (string) config("radar.ai.models.{$tier}");
    }

    /**
     * Gọi Claude, bắt buộc trả kết quả qua một "tool" có JSON schema → luôn nhận được JSON đúng cấu trúc.
     *
     * @param  array<string, mixed>  $schema  JSON schema của kết quả
     * @return array<string, mixed>
     */
    public function structured(string $purpose, string $tier, string $system, string $prompt, string $toolName, array $schema, ?int $companyId = null, int $maxTokens = 4000): array
    {
        $key = self::apiKey();
        if (! $key) {
            throw new RuntimeException('Chưa có API key của Anthropic. Nhập ở Radar → Cấu hình.');
        }

        $model = self::model($tier);
        $body = [
            'model' => $model,
            'max_tokens' => $maxTokens,
            'system' => $system,
            'messages' => [['role' => 'user', 'content' => $prompt]],
            'tools' => [['name' => $toolName, 'description' => 'Trả kết quả theo đúng cấu trúc.', 'input_schema' => $schema]],
            'tool_choice' => ['type' => 'tool', 'name' => $toolName],
        ];

        $call = new AiCall([
            'origin' => 'web',
            'purpose' => $purpose,
            'model' => $model,
            'company_id' => $companyId,
            'prompt' => "[system]\n{$system}\n\n[user]\n{$prompt}",
            'called_at' => now(),
        ]);
        $started = microtime(true);

        try {
            $response = Http::withHeaders([
                'x-api-key' => $key,
                'anthropic-version' => '2023-06-01',
            ])->connectTimeout(10)->timeout(90)
                ->post(rtrim((string) config('radar.ai.base_url'), '/').'/v1/messages', $body);
        } catch (ConnectionException $e) {
            $this->fail($call, $started, 'Không kết nối được tới Anthropic: '.$e->getMessage());
        }

        $call->duration_ms = (int) ((microtime(true) - $started) * 1000);
        $json = $response->json() ?? [];

        if (! $response->successful()) {
            $this->fail($call, $started, 'Anthropic trả lỗi '.$response->status().': '.($json['error']['message'] ?? mb_strimwidth($response->body(), 0, 300, '…')));
        }

        $usage = $json['usage'] ?? [];
        $call->fill([
            'input_tokens' => (int) ($usage['input_tokens'] ?? 0),
            'output_tokens' => (int) ($usage['output_tokens'] ?? 0),
            'cache_read_tokens' => (int) ($usage['cache_read_input_tokens'] ?? 0),
            'cache_write_tokens' => (int) ($usage['cache_creation_input_tokens'] ?? 0),
        ]);
        $call->cost_usd = self::cost($model, $call->input_tokens, $call->output_tokens, $call->cache_read_tokens, $call->cache_write_tokens);

        $result = collect($json['content'] ?? [])->firstWhere('type', 'tool_use')['input'] ?? null;
        $call->response = json_encode($result ?? $json, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

        if (! is_array($result)) {
            $call->status = 'error';
            $call->error = 'Không nhận được kết quả có cấu trúc.';
            $call->save();
            throw new RuntimeException($call->error);
        }

        $call->save();

        return $result;
    }

    /** Chi phí USD theo bảng giá trong config('radar.ai.prices'); null nếu chưa khai báo giá. */
    public static function cost(string $model, int $input, int $output, int $cacheRead = 0, int $cacheWrite = 0): ?float
    {
        $price = config("radar.ai.prices.{$model}");
        if (! is_array($price) || ! isset($price['input'], $price['output'])) {
            return null;
        }
        $cacheReadPrice = $price['cache_read'] ?? $price['input'] * 0.1;
        $cacheWritePrice = $price['cache_write'] ?? $price['input'] * 1.25;

        return round(($input * $price['input'] + $output * $price['output'] + $cacheRead * $cacheReadPrice + $cacheWrite * $cacheWritePrice) / 1_000_000, 5);
    }

    private function fail(AiCall $call, float $started, string $message): never
    {
        $call->duration_ms = (int) ((microtime(true) - $started) * 1000);
        $call->status = 'error';
        $call->error = $message;
        $call->save();

        throw new RuntimeException($message);
    }
}
