<?php

namespace Tests\Feature;

use App\Mail\EmailVerificationOtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_token_and_user(): void
    {
        User::factory()->admin()->create([
            'email' => 'admin@admin.com',
            'password' => '123456',
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin@admin.com',
            'password' => '123456',
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'token',
                'user' => ['id', 'name', 'email', 'is_admin'],
            ])
            ->assertJsonPath('user.is_admin', true);
    }

    public function test_me_requires_bearer_token(): void
    {
        $this->getJson('/api/auth/me')->assertUnauthorized();
    }

    public function test_me_returns_user_with_valid_token(): void
    {
        $user = User::factory()->admin()->create([
            'email' => 'admin@admin.com',
            'password' => '123456',
        ]);

        $token = $user->createToken('test')->plainTextToken;

        $this->getJson('/api/auth/me', [
            'Authorization' => 'Bearer '.$token,
        ])->assertOk()
            ->assertJsonPath('user.email', 'admin@admin.com');
    }

    public function test_register_creates_customer_and_sends_otp_without_token(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Store Customer',
            'email' => 'customer@example.com',
            'phone' => '09171234567',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertCreated()
            ->assertJsonMissingPath('token')
            ->assertJsonPath('email', 'customer@example.com')
            ->assertJsonPath('requires_email_verification', true);

        $this->assertDatabaseHas('users', [
            'email' => 'customer@example.com',
            'is_admin' => false,
        ]);

        Mail::assertSent(EmailVerificationOtpMail::class);
    }

    public function test_login_unverified_customer_returns_403_without_token(): void
    {
        User::factory()->unverified()->create([
            'email' => 'unverified@example.com',
            'password' => 'password123',
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'unverified@example.com',
            'password' => 'password123',
        ])
            ->assertForbidden()
            ->assertJsonPath('requires_email_verification', true)
            ->assertJsonMissingPath('token');
    }

    public function test_login_verified_customer_returns_token(): void
    {
        User::factory()->create([
            'email' => 'verified@example.com',
            'password' => 'password123',
            'email_verified_at' => now(),
            'is_admin' => false,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'verified@example.com',
            'password' => 'password123',
        ])
            ->assertOk()
            ->assertJsonPath('user.email', 'verified@example.com')
            ->assertJsonStructure(['token', 'user']);
    }

    public function test_login_suspended_customer_returns_403(): void
    {
        User::factory()->create([
            'email' => 'suspended@example.com',
            'password' => 'password123',
            'email_verified_at' => now(),
            'is_admin' => false,
            'role' => 'customer',
            'suspended_at' => now(),
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'suspended@example.com',
            'password' => 'password123',
        ])
            ->assertForbidden()
            ->assertJsonPath('account_suspended', true)
            ->assertJsonMissingPath('token');
    }

    public function test_login_wrong_password_for_google_signup_suggests_google(): void
    {
        User::factory()->create([
            'email' => 'google-only@example.com',
            'password' => 'password',
            'signed_up_with_google' => true,
            'email_verified_at' => now(),
            'is_admin' => false,
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'google-only@example.com',
            'password' => 'wrong-password',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('use_google_sign_in', true)
            ->assertJsonStructure(['message']);
    }
}
