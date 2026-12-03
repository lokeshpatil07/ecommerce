<?php
namespace Tests\Feature;
use App\Models\User; use Illuminate\Foundation\Testing\RefreshDatabase; use Tests\TestCase;
class SonaraaAuthTest extends TestCase { use RefreshDatabase;
 public function test_customer_can_register_and_refresh_token(): void { $r=$this->postJson('/api/v1/auth/register',['name'=>'Test Customer','email'=>'test@example.com','password'=>'password123','password_confirmation'=>'password123']); $r->assertCreated()->assertJsonPath('success',true)->assertJsonStructure(['data'=>['accessToken','refreshToken','user'=>['id','name','email','role']]]); $refresh=$r->json('data.refreshToken'); $this->postJson('/api/v1/auth/refresh',['refreshToken'=>$refresh])->assertOk()->assertJsonPath('success',true); $this->postJson('/api/v1/auth/refresh',['refreshToken'=>$refresh])->assertUnauthorized(); }
 public function test_customer_cannot_access_admin_catalog(): void { $u=User::factory()->create(['role'=>'customer']); $this->actingAs($u)->getJson('/api/v1/admin/products')->assertForbidden(); }

    public function test_admin_can_login_with_seeded_credentials(): void
    {
        $this->seed(\Database\Seeders\SonaraaAdminSeeder::class);

        $response = $this->postJson('/api/v1/auth/admin/login', [
            'email' => 'admin@sonaraa.com',
            'password' => 'Admin@123456',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['accessToken', 'refreshToken', 'user']]);
    }

    public function test_issued_access_token_is_valid_for_at_least_three_days(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Three Day User',
            'email' => 'threeday@example.com',
            'password' => 'password123',
        ]);

        $response->assertCreated();
        $token = $response->json('data.accessToken');

        // Verify token works
        $meRes = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/auth/me');
        $meRes->assertOk()
            ->assertJsonPath('data.email', 'threeday@example.com');

        // Check expires_at in personal_access_tokens table
        $dbToken = \Laravel\Sanctum\PersonalAccessToken::latest()->first();
        $this->assertNotNull($dbToken->expires_at);

        // Difference in hours should be ~72 hours (3 days)
        $hoursUntilExpiration = now()->diffInHours($dbToken->expires_at);
        $this->assertGreaterThanOrEqual(71, $hoursUntilExpiration);
    }

    public function test_expired_access_token_is_rejected(): void
    {
        $user = User::factory()->create(['role' => 'customer']);

        // Issue token that expired 10 minutes ago
        $expiredToken = $user->createToken('test', ['*'], now()->subMinutes(10))->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$expiredToken}")
            ->getJson('/api/v1/auth/me');

        $response->assertUnauthorized();
    }

    public function test_expired_refresh_token_is_rejected(): void
    {
        $user = User::factory()->create(['role' => 'customer']);

        $plain = 'expired_refresh_token_string_example';
        $user->refreshTokens()->create([
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->subDay(), // Expired yesterday
        ]);

        $response = $this->postJson('/api/v1/auth/refresh', [
            'refreshToken' => $plain,
        ]);

        $response->assertUnauthorized();
    }
}
