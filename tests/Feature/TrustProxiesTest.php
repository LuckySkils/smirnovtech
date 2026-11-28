<?php

namespace Tests\Feature;

use Tests\TestCase;

/** За HTTPS-прокси ассеты и редиректы должны строиться как https:// (X-Forwarded-Proto). */
class TrustProxiesTest extends TestCase
{
    private const HTTPS = ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'demo.example.com', 'X-Forwarded-Port' => '443'];

    public function test_redirect_after_post_keeps_https_behind_proxy(): void
    {
        $this->withHeaders(self::HTTPS)->post('/reset')
            ->assertRedirect('https://demo.example.com');
    }

    public function test_request_is_seen_as_secure_behind_proxy(): void
    {
        $this->withHeaders(self::HTTPS)->get('/');

        $this->assertTrue(request()->isSecure());
        $this->assertSame('https://demo.example.com', url('/'));
    }
}
