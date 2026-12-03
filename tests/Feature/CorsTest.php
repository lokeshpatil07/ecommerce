<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CorsTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_options_preflight_returns_cors_headers(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'Content-Type, Authorization, X-Requested-With',
        ])->options('/api/v1/auth/login');

        $response->assertStatus(204);
        $this->assertTrue($response->headers->has('Access-Control-Allow-Origin'));
        $this->assertEquals('*', $response->headers->get('Access-Control-Allow-Origin'));
        $this->assertTrue($response->headers->has('Access-Control-Allow-Methods'));
    }

    public function test_admin_api_options_preflight_succeeds(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Access-Control-Request-Method' => 'PATCH',
            'Access-Control-Request-Headers' => 'Content-Type, Authorization',
        ])->options('/api/v1/admin/homepage/sections/sec_01j7q3r9z1x8');

        $response->assertStatus(204);
        $this->assertTrue($response->headers->has('Access-Control-Allow-Origin'));
    }

    public function test_api_get_request_returns_cors_headers(): void
    {
        Category::create([
            'name' => 'Rings',
            'slug' => 'rings',
            'is_active' => true,
        ]);

        $response = $this->withHeaders([
            'Origin' => 'http://localhost:3000',
        ])->getJson('/api/v1/categories');

        $response->assertOk();
        $this->assertTrue($response->headers->has('Access-Control-Allow-Origin'));
        $this->assertEquals('*', $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_api_post_request_returns_cors_headers(): void
    {
        $response = $this->withHeaders([
            'Origin' => 'http://localhost:5173',
        ])->postJson('/api/v1/coupons/validate', [
            'code' => 'INVALID',
            'subtotal' => 1000,
        ]);

        $this->assertTrue($response->headers->has('Access-Control-Allow-Origin'));
        $this->assertEquals('*', $response->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_production_cors_patterns_allow_all_localhost_ports_and_block_untrusted_origins(): void
    {
        $patterns = config('cors.allowed_origins_patterns');
        $cors = new \Fruitcake\Cors\CorsService([
            'allowed_origins' => ['https://sonaraa.in', 'https://www.sonaraa.in'],
            'allowed_origins_patterns' => $patterns,
            'allowed_methods' => ['*'],
            'allowed_headers' => ['*'],
            'exposed_headers' => ['*'],
        ]);

        foreach ([
            'http://localhost',
            'http://localhost:3000',
            'http://localhost:5173',
            'https://localhost:8443',
            'http://127.0.0.1:8000',
            'http://[::1]:5173',
            'https://sonaraa.in',
        ] as $allowedOrigin) {
            $req = \Illuminate\Http\Request::create('/api/v1/categories', 'GET', [], [], [], [
                'HTTP_ORIGIN' => $allowedOrigin,
            ]);
            $this->assertTrue($cors->isOriginAllowed($req), "Expected origin {$allowedOrigin} to be allowed");
        }

        $untrustedReq = \Illuminate\Http\Request::create('/api/v1/categories', 'GET', [], [], [], [
            'HTTP_ORIGIN' => 'https://evil-phishing.example.com',
        ]);
        $this->assertFalse($cors->isOriginAllowed($untrustedReq));
    }

    public function test_auth_me_preflight_and_get_return_cors_headers_for_localhost(): void
    {
        \Illuminate\Support\Facades\Config::set('cors.allowed_origins', ['https://sonaraa.in', 'https://www.sonaraa.in']);

        $preflight = $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'GET',
            'Access-Control-Request-Headers' => 'Authorization, Content-Type',
        ])->options('/api/v1/auth/me');

        $preflight->assertStatus(204)
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173')
            ->assertHeader('Access-Control-Allow-Headers', 'Authorization, Content-Type');

        $user = \App\Models\User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $token = $user->createToken('test')->plainTextToken;

        $get = $this->withHeaders([
            'Origin' => 'http://localhost:5173',
            'Authorization' => "Bearer {$token}",
        ])->getJson('/api/v1/auth/me');

        $get->assertOk()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:5173');
    }
}

