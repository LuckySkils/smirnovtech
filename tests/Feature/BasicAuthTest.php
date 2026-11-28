<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class BasicAuthTest extends TestCase
{
    private function enableWith(string $user, string $password): void
    {
        config([
            'basic_auth.enabled' => true,
            'basic_auth.user' => $user,
            'basic_auth.password' => $password,
        ]);
    }

    private function basic(string $user, string $password): array
    {
        return ['Authorization' => 'Basic '.base64_encode($user.':'.$password)];
    }

    public function test_disabled_allows_access_without_credentials(): void
    {
        config(['basic_auth.enabled' => false, 'basic_auth.user' => '', 'basic_auth.password' => '']);

        $this->get('/')->assertOk();
    }

    public function test_enabled_with_empty_credentials_denies_everyone(): void
    {
        Log::spy();
        $this->enableWith('', '');

        $this->get('/')->assertUnauthorized()->assertHeader('WWW-Authenticate');
        $this->get('/', $this->basic('', ''))->assertUnauthorized();
        $this->get('/', $this->basic('any', 'thing'))->assertUnauthorized();

        Log::shouldHaveReceived('warning')->with('basic auth enabled but credentials not set');
    }

    public function test_enabled_with_only_user_set_denies_everyone(): void
    {
        $this->enableWith('admin', '');

        $this->get('/', $this->basic('admin', ''))->assertUnauthorized();
    }

    public function test_enabled_without_credentials_returns_401_with_challenge(): void
    {
        $this->enableWith('admin', 'secret');

        $response = $this->get('/');

        $response->assertUnauthorized();
        $this->assertStringStartsWith('Basic realm=', $response->headers->get('WWW-Authenticate'));
    }

    public function test_enabled_with_wrong_credentials_returns_401(): void
    {
        $this->enableWith('admin', 'secret');

        $this->get('/', $this->basic('admin', 'wrong'))->assertUnauthorized()->assertHeader('WWW-Authenticate');
        $this->get('/', $this->basic('other', 'secret'))->assertUnauthorized();
    }

    public function test_enabled_with_valid_credentials_returns_200(): void
    {
        $this->enableWith('admin', 'secret');

        $this->get('/', $this->basic('admin', 'secret'))->assertOk();
    }
}
