<?php

namespace App\Integrations;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * HTTP client dùng chung cho Google và Meta.
 *
 * - Trên web (người dùng đang chờ): hết hạn nhanh, không thử lại, để trang không bị treo
 *   quá giới hạn 30 giây của PHP.
 * - Trong queue/CLI (đồng bộ chạy nền): cho phép lâu hơn và gửi lại tối đa 3 lần khi mất kết nối.
 */
class HttpClient
{
    public static function make(): PendingRequest
    {
        $background = app()->runningInConsole();

        $request = Http::connectTimeout(10)
            ->timeout($background ? 120 : 20)
            ->retry($background ? 3 : 1, 1000, fn ($e) => $e instanceof ConnectionException, throw: false); // số lần gửi tối đa

        // Một số mạng (thường là Windows/máy local) có IPv6 lỗi làm kết nối tới Google bị treo
        if (config('integrations.force_ipv4')) {
            $request->withOptions(['force_ip_resolve' => 'v4']);
        }

        return $request;
    }

    /**
     * Gửi request và đổi lỗi mất kết nối thành thông báo dễ hiểu.
     *
     * @param  callable(PendingRequest): Response  $send
     */
    public static function send(callable $send, string $what): Response
    {
        try {
            return $send(self::make());
        } catch (RequestException $e) {
            // Khi có cấu hình thử lại, Laravel có thể ném lỗi HTTP thay vì trả về: trả response để nơi gọi
            // đổi sang thông báo dễ hiểu như mọi lỗi HTTP khác (không để trang bị lỗi 500)
            return $e->response;
        } catch (ConnectionException $e) {
            $reason = str_contains($e->getMessage(), 'timed out') || str_contains($e->getMessage(), 'Timeout')
                ? 'quá thời gian chờ'
                : 'mất kết nối';

            throw new IntegrationException("Không kết nối được tới {$what} ({$reason}). Kiểm tra mạng, tường lửa hoặc proxy của máy chủ. Chi tiết: ".mb_strimwidth($e->getMessage(), 0, 200, '…'));
        }
    }
}
