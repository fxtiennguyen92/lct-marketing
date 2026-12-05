<?php

namespace App\Modules\Radar\Http\Middleware;

use App\Modules\Radar\Support\Signature;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Chỉ nhận request do radar ký bằng RADAR_SECRET. */
class VerifyRadarSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('radar.secret');
        abort_if(! config('radar.enabled') || $secret === '', 404);

        $endpoint = '/'.ltrim(Str::after('/'.$request->path(), '/radar-api'), '/');
        $ok = Signature::verify(
            $secret,
            (string) $request->header('X-Radar-Timestamp', ''),
            $request->method(),
            $endpoint,
            $request->getContent(),
            (string) $request->header('X-Radar-Signature', ''),
            (int) config('radar.signature_tolerance', 300),
        );

        if (! $ok) {
            return response()->json(['ok' => false, 'error' => 'Chữ ký không hợp lệ hoặc lệch giờ. Kiểm tra RADAR_SECRET và đồng hồ máy chạy radar.'], 401);
        }

        return $next($request);
    }
}
