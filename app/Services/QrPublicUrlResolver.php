<?php

namespace App\Services;

use RuntimeException;

class QrPublicUrlResolver
{
    public function baseUrl(): string
    {
        $hostnameFile = config('services.qr.public_hostname_file');

        if (is_string($hostnameFile) && is_file($hostnameFile)) {
            $hostname = @file_get_contents($hostnameFile);
            $hostname = is_string($hostname) ? trim($hostname) : '';

            if (! $this->isQuickTunnelHostname($hostname)) {
                throw new RuntimeException('The current public QR hostname is invalid.');
            }

            return 'https://'.$hostname;
        }

        $configuredUrl = rtrim((string) config('app.url'), '/');
        $configuredHost = parse_url($configuredUrl, PHP_URL_HOST);

        if ($this->isQuickTunnelHostname(is_string($configuredHost) ? $configuredHost : '')) {
            throw new RuntimeException('No current Cloudflare Quick Tunnel hostname is available.');
        }

        $scheme = parse_url($configuredUrl, PHP_URL_SCHEME);

        if (filter_var($configuredUrl, FILTER_VALIDATE_URL) === false
            || ! in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('A valid public application URL must be configured before QR codes can be generated.');
        }

        return $configuredUrl;
    }

    private function isQuickTunnelHostname(string $hostname): bool
    {
        return preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.trycloudflare\.com\z/i', $hostname) === 1;
    }
}
