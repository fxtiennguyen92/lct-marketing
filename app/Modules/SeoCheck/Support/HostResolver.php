<?php

namespace App\Modules\SeoCheck\Support;

/**
 * Phân giải tên miền ra danh sách IP (A và AAAA). Tách riêng để test thay bằng bản giả, không cần DNS thật.
 */
class HostResolver
{
    /** @return list<string> */
    public function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $ips = [];
        foreach (@gethostbynamel($host) ?: [] as $ip) {
            $ips[] = $ip;
        }
        foreach (@dns_get_record($host, DNS_AAAA) ?: [] as $record) {
            if (! empty($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }
}
