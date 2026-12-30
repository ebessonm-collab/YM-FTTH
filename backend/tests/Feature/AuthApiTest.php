<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedRoles();
    }

    public function test_register_creates_standard_subscriber_and_returns_bearer_token(): void
    {
        Notification::fake();

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Awa Demo',
            'email' => 'awa.demo@example.test',
            'password' => 'MotDePasseLocal1',
            'password_confirmation' => 'MotDePasseLocal1',
            'consent_terms' => true,
            'device_name' => 'flutter-test',
            'client' => 'mobile',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.auth_mode', 'token')
            ->assertJsonPath('data.user.account_kind', 'standard')
            ->assertJsonPath('data.user.roles.0', 'subscriber')
            ->assertJsonPath('data.user.email_verified', false);

        $this->assertNotEmpty($response->json('data.token'));
        $this->assertDatabaseHas('users', [
            'email' => 'awa.demo@example.test',
            'account_kind' => 'standard',
        ]);

        Notification::assertSentTo(User::query()->where('email', 'awa.demo@example.test')->first(), VerifyEmail::class);
    }

    public function test_mobile_login_returns_token_and_me_requires_authentication(): void
    {
        $user = User::factory()->withRole('subscriber')->create([
            'email' => 'mobile.login@example.test',
            'password' => 'MotDePasseLocal1',
        ]);

        $this->getJson('/api/v1/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'MotDePasseLocal1',
            'device_name' => 'pixel-test',
            'client' => 'mobile',
        ]);

        $login->assertOk()->assertJsonPath('data.auth_mode', 'token');
        $token = $login->json('data.token');

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_dashboard_login_uses_cookie_session_without_returning_a_token(): void
    {
        $user = User::factory()->withRole('administrator')->create([
            'email' => 'admin.cookie@example.test',
            'password' => 'MotDePasseLocal1',
        ]);

        $login = $this->withHeaders($this->spaHeaders())->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'MotDePasseLocal1',
            'client' => 'dashboard',
        ]);

        $login->assertOk()
            ->assertJsonPath('data.auth_mode', 'cookie')
            ->assertJsonMissingPath('data.token');

        $this->withHeaders($this->spaHeaders())->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);
    }

    public function test_subscriber_cannot_login_to_dashboard(): void
    {
        $user = User::factory()->withRole('subscriber')->create([
            'email' => 'abonne.web@example.test',
            'password' => 'MotDePasseLocal1',
        ]);

        $this->withHeaders($this->spaHeaders())->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'MotDePasseLocal1',
            'client' => 'dashboard',
        ])->assertForbidden()->assertJsonPath('error.code', 'forbidden');
    }

    public function test_login_is_rate_limited(): void
    {
        config(['moov.auth_login_rate_limit_per_minute' => 2]);

        $payload = [
            'email' => 'absent@example.test',
            'password' => 'mauvais-mot-de-passe',
            'client' => 'mobile',
        ];

        $this->postJson('/api/v1/auth/login', $payload)->assertStatus(422);
        $this->postJson('/api/v1/auth/login', $payload)->assertStatus(422);
        $this->postJson('/api/v1/auth/login', $payload)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'rate_limited');
    }

    public function test_unverified_user_cannot_read_profile(): void
    {
        $user = User::factory()->unverified()->withRole('subscriber')->create();

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/profile')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'email_unverified');
    }

    public function test_password_reset_revokes_existing_tokens(): void
    {
        Notification::fake();

        $user = User::factory()->withRole('subscriber')->create([
            'email' => 'reset.me@example.test',
        ]);
        $token = $user->createToken('mobile')->plainTextToken;

        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        Notification::assertSentTo($user, ResetPassword::class);

        $resetToken = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'email' => $user->email,
            'token' => $resetToken,
            'password' => 'NouveauMotDePasse1',
            'password_confirmation' => 'NouveauMotDePasse1',
        ])->assertOk();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    /**
     * @return array<string, string>
     */
    private function spaHeaders(): array
    {
        return [
            'Origin' => 'http://127.0.0.1:5173',
            'Referer' => 'http://127.0.0.1:5173/login',
        ];
    }
}
