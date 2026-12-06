<?php
namespace Tests\Feature\Mirror;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
class AuthenticationTest extends MirrorTestCase
{
    private function registration(array $changes = []): array
    {
        return array_merge(['name' => 'Ijas', 'business_name' => 'Pilot Clothing', 'email' => 'IJAS@example.com', 'password' => 'MyPassword1234', 'password_confirmation' => 'MyPassword1234'], $changes);
    }
    public function test_guest_cannot_read_account_or_workspace(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->getJson('/api/v1/businesses')->assertUnauthorized();
    }
    public function test_registration_creates_owner_and_workspace_and_sends_verification(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/auth/register', $this->registration(['role' => 'platform_owner', 'email_verified_at' => now()]))->assertCreated()->assertJsonPath('user.email', 'ijas@example.com')->assertJsonPath('user.email_verified_at', null);
        $user = User::firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Hash::check('MyPassword1234', $user->password));
        $this->assertDatabaseHas('business_memberships', ['user_id' => $user->id, 'role' => 'owner', 'status' => 'active']);
        $this->assertDatabaseCount('businesses', 1);
        Notification::assertSentTo($user, VerifyEmail::class);
    }
    public function test_invalid_registration_does_not_create_partial_records(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration(['business_name' => '']))->assertUnprocessable();
        $this->assertDatabaseCount('users', 0); $this->assertDatabaseCount('businesses', 0);
    }
    public function test_existing_email_cannot_be_registered_again_case_insensitively(): void
    {
        User::factory()->create(['email' => 'ijas@example.com']);
        $this->postJson('/api/v1/auth/register', $this->registration())->assertUnprocessable();
        $this->assertDatabaseCount('users', 1); $this->assertDatabaseCount('businesses', 0);
    }
    public function test_password_policy_rejects_short_or_unconfirmed_password(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration(['password' => 'short1', 'password_confirmation' => 'short1']))->assertUnprocessable();
        $this->postJson('/api/v1/auth/register', $this->registration(['password_confirmation' => 'OtherPassword123']))->assertUnprocessable();
    }
    public function test_login_accepts_normalized_email_and_logout_revokes_session(): void
    {
        $user = User::factory()->create(['email' => 'ijas@example.com', 'password' => 'MyPassword1234']);
        $this->postJson('/api/v1/auth/login', ['email' => 'IJAS@example.com', 'password' => 'MyPassword1234'])->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonMissingPath('user.password');
        $this->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->assertGuest();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
    public function test_failed_logins_are_rate_limited(): void
    {
        for ($i = 0; $i < 6; $i++) $this->postJson('/api/v1/auth/login', ['email' => 'bad@example.com', 'password' => 'wrong'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/login', ['email' => 'bad@example.com', 'password' => 'wrong'])->assertStatus(429);
    }
    public function test_unverified_accounts_cannot_access_businesses(): void
    {
        $user = User::factory()->unverified()->create();
        $this->actingAs($user)->getJson('/api/v1/businesses')->assertForbidden();
    }
    public function test_signed_verification_link_verifies_only_the_signed_in_owner(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(15), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($user)->get($url)->assertRedirect(config('mirror.frontend_url').'/?verified=1');
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }
    public function test_expired_verification_link_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->subMinute(), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($user)->getJson($url)->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
    public function test_another_user_cannot_use_a_valid_verification_link(): void
    {
        $user = User::factory()->unverified()->create(); $other = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(15), ['id' => $user->id, 'hash' => sha1($user->email)]);
        $this->actingAs($other)->getJson($url)->assertForbidden();
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
    public function test_password_reset_requires_valid_token_and_cannot_be_reused(): void
    {
        Notification::fake(); $user = User::factory()->create();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        $token = null;
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use (&$token) { $token = $notification->token; return true; });
        $data = ['email' => $user->email, 'token' => $token, 'password' => 'ChangedPassword123', 'password_confirmation' => 'ChangedPassword123'];
        $this->postJson('/api/v1/auth/reset-password', array_merge($data, ['token' => 'forged']))->assertUnprocessable();
        $this->postJson('/api/v1/auth/reset-password', $data)->assertOk();
        $this->assertTrue(Hash::check('ChangedPassword123', $user->fresh()->password));
        $this->postJson('/api/v1/auth/reset-password', $data)->assertUnprocessable();
    }
    public function test_forgot_password_response_does_not_reveal_unknown_email(): void
    {
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'unknown@example.com'])->assertOk()->assertJsonPath('message', 'If that email is registered, a reset link will be sent.');
    }
    public function test_profile_update_does_not_allow_email_or_verification_escalation(): void
    {
        $user = User::factory()->create(['email' => 'original@example.com']);
        $this->actingAs($user)->patchJson('/api/v1/auth/profile', ['name' => 'Updated', 'email' => 'other@example.com'])->assertOk()->assertJsonPath('user.email', 'original@example.com');
        $this->assertSame('Updated', $user->fresh()->name);
    }
}
