<?php

namespace App\Modules\SeoCheck\Support;

use App\Models\Setting;
use App\Modules\SeoCheck\Models\SeoCheckAiCall;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Gọi Gemini (generateContent). Mọi lần gọi được ghi vào seo_check_ai_calls (prompt, token, số truy vấn, chi phí)
 * và bị chặn khi tổng chi phí trong ngày vượt trần.
 */
class GeminiClient
{
    public const KEY_SETTING = 'seocheck.gemini_key';

    public const BUDGET_SETTING = 'seocheck.daily_budget';

    public static function apiKey(): ?string
    {
        // GEMINI_API_KEY= (để trống trong .env) trả về chuỗi rỗng: coi như chưa có key
        return Setting::get(self::KEY_SETTING) ?: (config('seocheck.gemini.api_key') ?: null);
    }

    public static function configured(): bool
    {
        return (bool) self::apiKey();
    }

    public static function dailyBudget(): float
    {
        $value = Setting::get(self::BUDGET_SETTING);

        return is_numeric($value) ? (float) $value : (float) config('seocheck.gemini.daily_budget_usd');
    }

    public static function spentToday(): float
    {
        return SeoCheckAiCall::spentSince(now()->startOfDay());
    }

    public static function model(string $tier): string
    {
        return (string) config("seocheck.gemini.models.{$tier}");
    }

    /**
     * Kết quả JSON theo schema (structured output).
     *
     * @param  array<string, mixed>  $schema  schema kiểu OpenAPI của Gemini (type viết hoa: OBJECT, STRING…)
     * @return array<string, mixed>
     */
    public function json(string $purpose, string $tier, string $system, string $prompt, array $schema, ?int $checkId = null, ?int $userId = null): array
    {
        $body = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => ['responseMimeType' => 'application/json', 'responseSchema' => $schema, 'temperature' => 0.4],
        ];
        [$text] = $this->call($purpose, self::model($tier), $system, $prompt, $body, $checkId, $userId);

        $data = json_decode(self::stripFences($text), true);
        if (! is_array($data)) {
            throw new RuntimeException('Gemini trả về kết quả không đúng định dạng. Hãy thử lại.');
        }

        return $data;
    }

    /**
     * Câu trả lời có tìm kiếm Google (grounding).
     *
     * @return array{text: string, sources: list<array{uri: string, title: string}>, queries: list<string>}
     */
    public function grounded(string $purpose, string $tier, string $prompt, ?int $checkId = null, ?int $userId = null): array
    {
        $body = [
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'tools' => [['google_search' => (object) []]],
        ];
        [$text, $json] = $this->call($purpose, self::model($tier), null, $prompt, $body, $checkId, $userId);

        $meta = $json['candidates'][0]['groundingMetadata'] ?? [];
        $sources = [];
        foreach ($meta['groundingChunks'] ?? [] as $chunk) {
            if (isset($chunk['web']['uri']) || isset($chunk['web']['title'])) {
                $sources[] = ['uri' => (string) ($chunk['web']['uri'] ?? ''), 'title' => (string) ($chunk['web']['title'] ?? '')];
            }
        }

        return ['text' => $text, 'sources' => $sources, 'queries' => array_values(array_filter((array) ($meta['webSearchQueries'] ?? []), 'is_string'))];
    }

    /** Báo lỗi sớm (trước khi tải trang) nếu chưa có key hoặc đã hết ngân sách ngày. */
    public static function ensureReady(): void
    {
        if (! self::apiKey()) {
            throw new RuntimeException('Chưa có API key của Gemini. Quản trị viên nhập ở Quản trị → Check SEO → Cấu hình AI.');
        }
        $budget = self::dailyBudget();
        $spent = self::spentToday();
        if ($spent >= $budget) {
            throw new RuntimeException(sprintf('Đã dùng hết ngân sách AI hôm nay (%.2f/%.2f USD). Tăng trần ở trang Cấu hình AI hoặc chờ sang ngày mai.', $spent, $budget));
        }
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function call(string $purpose, string $model, ?string $system, string $prompt, array $body, ?int $checkId, ?int $userId): array
    {
        self::ensureReady();
        $key = self::apiKey();

        $log = new SeoCheckAiCall([
            'seo_check_id' => $checkId,
            'user_id' => $userId,
            'purpose' => $purpose,
            'model' => $model,
            'prompt' => ($system ? "[system]\n{$system}\n\n[user]\n" : '').$prompt,
        ]);
        $started = microtime(true);

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $key])
                ->connectTimeout(10)->timeout((int) config('seocheck.gemini.timeout'))
                ->post(rtrim((string) config('seocheck.gemini.base_url'), '/')."/v1beta/models/{$model}:generateContent", $body);
        } catch (ConnectionException $e) {
            $this->fail($log, $started, 'Không kết nối được tới Gemini: '.$e->getMessage());
        }

        $log->duration_ms = (int) ((microtime(true) - $started) * 1000);
        $json = $response->json() ?? [];
        if (! $response->successful()) {
            $this->fail($log, $started, 'Gemini trả lỗi '.$response->status().': '.($json['error']['message'] ?? mb_strimwidth($response->body(), 0, 300, '…')));
        }

        $usage = $json['usageMetadata'] ?? [];
        $queries = count((array) ($json['candidates'][0]['groundingMetadata']['webSearchQueries'] ?? []));
        $log->input_tokens = (int) ($usage['promptTokenCount'] ?? 0);
        $log->output_tokens = (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0);
        $log->search_queries = $queries;
        $log->cost_usd = self::cost($model, $log->input_tokens, $log->output_tokens, $queries);

        $text = '';
        foreach ($json['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (isset($part['text']) && empty($part['thought'])) {
                $text .= $part['text'];
            }
        }
        $log->response = $text !== '' ? $text : json_encode($json, JSON_UNESCAPED_UNICODE);

        if (trim($text) === '') {
            $reason = $json['candidates'][0]['finishReason'] ?? ($json['promptFeedback']['blockReason'] ?? 'không rõ');
            $log->status = 'error';
            $log->error = "Gemini không trả về nội dung (lý do: {$reason}).";
            $log->save();
            throw new RuntimeException($log->error);
        }

        $log->save();

        return [$text, $json];
    }

    public static function cost(string $model, int $input, int $output, int $queries = 0): ?float
    {
        // Không dùng config("…prices.{$model}") vì tên model có dấu chấm
        $price = config('seocheck.gemini.prices', [])[$model] ?? null;
        $search = $queries * (float) config('seocheck.gemini.search_price_per_1000') / 1000;
        if (! is_array($price)) {
            return $queries ? round($search, 5) : null;
        }

        return round(($input * $price['input'] + $output * $price['output']) / 1_000_000 + $search, 5);
    }

    private static function stripFences(string $text): string
    {
        $text = trim($text);
        if (preg_match('~^```(?:json)?\s*(.*?)\s*```$~s', $text, $m)) {
            return $m[1];
        }

        return $text;
    }

    private function fail(SeoCheckAiCall $log, float $started, string $message): never
    {
        $log->duration_ms = (int) ((microtime(true) - $started) * 1000);
        $log->status = 'error';
        $log->error = $message;
        $log->save();

        throw new RuntimeException($message);
    }
}
