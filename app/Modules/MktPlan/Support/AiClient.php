<?php

namespace App\Modules\MktPlan\Support;

use App\Modules\MktPlan\Models\AiCall;
use App\Modules\SeoCheck\Support\GeminiClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Gọi Gemini cho Plan Marketing. Dùng chung API key với Check SEO; model theo từng việc (AiSettings),
 * log riêng (mkt_ai_calls) và trần chi phí ngày riêng. Kết quả luôn là JSON theo schema.
 *
 * Ngữ cảnh $ctx: ['company_id' => …, 'plan_id' => …, 'user_id' => …] để ghi log.
 */
class AiClient
{
    public static function configured(): bool
    {
        return (bool) GeminiClient::apiKey();
    }

    public static function spentToday(): float
    {
        return AiCall::spentSince(now()->startOfDay());
    }

    /** Báo lỗi sớm nếu chưa có key hoặc đã hết ngân sách ngày. */
    public static function ensureReady(): void
    {
        if (! GeminiClient::apiKey()) {
            throw new RuntimeException('Chưa có API key của Gemini. Quản trị viên nhập ở Check SEO → Cấu hình AI.');
        }
        $budget = AiSettings::dailyBudget();
        $spent = self::spentToday();
        if ($spent >= $budget) {
            throw new RuntimeException(sprintf('Đã dùng hết ngân sách AI hôm nay của Plan Marketing (%.2f/%.2f USD). Tăng trần ở Cài đặt → Plan Marketing hoặc chờ sang ngày mai.', $spent, $budget));
        }
    }

    /**
     * @param  'write'|'structured'  $task
     * @param  array<string, mixed>  $schema  schema kiểu OpenAPI của Gemini (type viết hoa)
     * @return array<string, mixed>
     */
    public function json(string $purpose, string $task, string $system, string $prompt, array $schema, array $ctx = []): array
    {
        self::ensureReady();
        $model = AiSettings::model($task);
        $body = [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $prompt]]]],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => $schema,
                'temperature' => $task === 'write' ? 0.8 : 0.4,
            ],
        ];

        $log = new AiCall([
            'company_id' => $ctx['company_id'] ?? null,
            'plan_id' => $ctx['plan_id'] ?? null,
            'user_id' => $ctx['user_id'] ?? null,
            'purpose' => $purpose,
            'model' => $model,
            'prompt' => "[system]\n{$system}\n\n[user]\n{$prompt}",
        ]);
        $started = microtime(true);

        try {
            $response = Http::withHeaders(['x-goog-api-key' => GeminiClient::apiKey()])
                ->connectTimeout(10)->timeout((int) config('mktplan.gemini.timeout'))
                ->post(rtrim((string) config('seocheck.gemini.base_url', 'https://generativelanguage.googleapis.com'), '/')."/v1beta/models/{$model}:generateContent", $body);
        } catch (ConnectionException $e) {
            $this->fail($log, $started, 'Không kết nối được tới Gemini: '.$e->getMessage());
        }

        $log->duration_ms = (int) ((microtime(true) - $started) * 1000);
        $json = $response->json() ?? [];
        if (! $response->successful()) {
            $this->fail($log, $started, 'Gemini trả lỗi '.$response->status().': '.($json['error']['message'] ?? mb_strimwidth($response->body(), 0, 300, '…')));
        }

        $usage = $json['usageMetadata'] ?? [];
        $log->input_tokens = (int) ($usage['promptTokenCount'] ?? 0);
        $log->output_tokens = (int) ($usage['candidatesTokenCount'] ?? 0) + (int) ($usage['thoughtsTokenCount'] ?? 0);
        $price = AiSettings::price($model);
        $log->cost_usd = $price ? round(($log->input_tokens * $price['input'] + $log->output_tokens * $price['output']) / 1_000_000, 5) : null;

        $text = '';
        foreach ($json['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (isset($part['text']) && empty($part['thought'])) {
                $text .= $part['text'];
            }
        }
        $log->response = $text;

        $data = json_decode(self::stripFences($text), true);
        if (! is_array($data)) {
            $reason = $json['candidates'][0]['finishReason'] ?? ($json['promptFeedback']['blockReason'] ?? null);
            $log->status = 'error';
            $log->error = trim($text) === '' ? 'Gemini không trả về nội dung'.($reason ? " (lý do: {$reason})" : '').'.' : 'Gemini trả về kết quả không đúng định dạng.';
            $log->save();
            throw new RuntimeException($log->error.' Hãy thử lại.');
        }
        $log->save();

        return $data;
    }

    private static function stripFences(string $text): string
    {
        $text = trim($text);

        return preg_match('~^```(?:json)?\s*(.*?)\s*```$~s', $text, $m) ? $m[1] : $text;
    }

    private function fail(AiCall $log, float $started, string $message): never
    {
        $log->duration_ms = (int) ((microtime(true) - $started) * 1000);
        $log->status = 'error';
        $log->error = $message;
        $log->save();

        throw new RuntimeException($message);
    }
}
