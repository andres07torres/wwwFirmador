<?php

declare(strict_types=1);

namespace App\Service\Security;

/**
 * Validates external HTTP/HTTPS URLs to prevent SSRF against internal or loopback networks.
 */
final class ExternalUrlValidator
{
    public function assertSafePublicUrl(string $url): void
    {
        if (!filter_var($url, \FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('URL inválida.');
        }

        $parts = parse_url($url);
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));

        if (!in_array($scheme, ['http', 'https'], true) || '' === $host) {
            throw new \InvalidArgumentException('Solo se permiten URLs públicas HTTP o HTTPS.');
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0'], true) || str_ends_with($host, '.local')) {
            throw new \InvalidArgumentException('No se permiten direcciones internas o locales.');
        }

        if (false !== filter_var($host, \FILTER_VALIDATE_IP)) {
            $this->assertPublicIp($host);

            return;
        }

        $records = @dns_get_record($host, \DNS_A + \DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                $ip = $record['ip'] ?? $record['ipv6'] ?? null;
                if (is_string($ip)) {
                    $this->assertPublicIp($ip);
                }
            }
        }
    }

    private function assertPublicIp(string $ip): void
    {
        $valid = filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_NO_PRIV_RANGE | \FILTER_FLAG_NO_RES_RANGE);
        if (false === $valid) {
            throw new \InvalidArgumentException('No se permiten direcciones IP privadas o reservadas.');
        }
    }
}
