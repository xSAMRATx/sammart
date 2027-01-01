<?php
namespace Tests\Feature;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    // The whole flow in one diagram:
    //   Known email -> POST /forgot-password -> reset notification sent
    //   Unknown email -> same generic success -> no notification (no enumeration)
    public function test_forgot_password_sends_link_only_to_existing_account(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson('/api/forgot-password', ['email' => strtoupper($user->email)])
            ->assertOk()
            ->assertJsonPath('message', 'If an account exists for that email, a password reset link has been sent.');
        Notification::assertSentTo($user, ResetPassword::class);

        $this->postJson('/api/forgot-password', ['email' => 'nobody@sammart.test'])->assertOk();
        Notification::assertSentTimes(ResetPassword::class, 1);
    }

    // The whole flow in one diagram:
    //   Reset token + new password -> password changed
    //     -> old API tokens revoked -> login with new password works
    public function test_reset_password_changes_password_and_revokes_tokens(): void
    {
        $user = User::factory()->create(['password' => 'old-password']);
        $user->createToken('sammart');
        $token = Password::createToken($user);

        $this->postJson('/api/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertOk();

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count());
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'new-password'])->assertOk();
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'old-password'])->assertUnprocessable();
    }

    // The whole flow in one diagram:
    //   Wrong token -> 422, password unchanged
    //   Short / unconfirmed password -> 422 before token is consumed
    public function test_reset_password_rejects_bad_token_and_weak_password(): void
    {
        $user = User::factory()->create(['password' => 'old-password']);
        $token = Password::createToken($user);

        $this->postJson('/api/reset-password', [
            'token' => 'wrong-token', 'email' => $user->email,
            'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->postJson('/api/reset-password', [
            'token' => $token, 'email' => $user->email,
            'password' => 'short', 'password_confirmation' => 'different',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->assertTrue(Hash::check('old-password', $user->fresh()->password));
    }
}
