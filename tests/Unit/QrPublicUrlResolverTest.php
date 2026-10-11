<?php

namespace Tests\Unit;

use App\Models\Member;
use App\Models\QrCode;
use App\Services\QrCodeService;
use App\Services\QrPublicUrlResolver;
use RuntimeException;
use Tests\TestCase;

class QrPublicUrlResolverTest extends TestCase
{
    private string $hostnameFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hostnameFile = tempnam(sys_get_temp_dir(), 'unity-sacco-qr-host-');
        config(['services.qr.public_hostname_file' => $this->hostnameFile]);
    }

    protected function tearDown(): void
    {
        if (is_file($this->hostnameFile)) {
            unlink($this->hostnameFile);
        }

        parent::tearDown();
    }

    public function test_current_quick_tunnel_hostname_overrides_stale_app_url_for_new_qr_urls(): void
    {
        file_put_contents($this->hostnameFile, "fresh-tunnel.trycloudflare.com\n");
        config([
            'app.url' => 'https://expired-tunnel.trycloudflare.com',
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        ]);

        $member = new Member();
        $member->setAttribute('id', 42);
        $token = hash_hmac('sha256', 'unity-sacco-member:42', str_repeat('k', 32));
        $qr = new QrCode();
        $qr->setAttribute('token_hash', hash('sha256', $token));
        $qr->setAttribute('revoked_at', null);
        $member->setRelation('qrCode', $qr);

        $url = app(QrCodeService::class)->verificationUrlFor($member);
        $parts = parse_url($url);

        $this->assertSame('https', $parts['scheme'] ?? null);
        $this->assertSame('fresh-tunnel.trycloudflare.com', $parts['host'] ?? null);
        $this->assertMatchesRegularExpression('~\A/verify/[a-f0-9]{64}\z~', $parts['path'] ?? '');
    }

    public function test_stale_quick_tunnel_app_url_is_rejected_when_no_current_hostname_file_exists(): void
    {
        unlink($this->hostnameFile);
        config(['app.url' => 'https://expired-tunnel.trycloudflare.com']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No current Cloudflare Quick Tunnel hostname is available.');

        app(QrPublicUrlResolver::class)->baseUrl();
    }

    public function test_invalid_hostname_file_is_rejected_instead_of_falling_back(): void
    {
        file_put_contents($this->hostnameFile, "https://example.com/verify/token\n");
        config(['app.url' => 'https://members.example.test']);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The current public QR hostname is invalid.');

        app(QrPublicUrlResolver::class)->baseUrl();
    }

    public function test_non_quick_tunnel_app_url_remains_the_fallback(): void
    {
        unlink($this->hostnameFile);
        config(['app.url' => 'https://members.example.test/']);

        $this->assertSame('https://members.example.test', app(QrPublicUrlResolver::class)->baseUrl());
    }
}
