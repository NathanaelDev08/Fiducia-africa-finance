<?php

namespace Tests\Feature\Auth;

use App\Mail\PasswordResetOtpMail;
use App\Models\PasswordResetOtp;
use App\Models\User;
use App\Services\PasswordResetOtpService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_otp_request_screen_can_be_rendered(): void
    {
        $this->get('/forgot-password')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/ForgotPassword'));
    }

    public function test_otp_request_sends_six_digit_code_and_stores_only_hash(): void
    {
        Mail::fake();

        $user = User::factory()->create(['email' => 'admin@example.test']);

        $response = $this->post('/forgot-password', ['email' => 'ADMIN@example.test']);

        $response->assertRedirect(route('password.otp.form'));
        $response->assertSessionHas('status');

        $sentCode = null;
        Mail::assertSent(PasswordResetOtpMail::class, function (PasswordResetOtpMail $mail) use ($user, &$sentCode) {
            $sentCode = $mail->code;

            return $mail->hasTo($user->email) && preg_match('/^\d{6}$/', $mail->code) === 1;
        });

        $challenge = PasswordResetOtp::query()->where('email', $user->email)->firstOrFail();
        $this->assertNotSame($sentCode, $challenge->code_hash);
        $this->assertSame(64, strlen($challenge->code_hash));
        $this->assertSame(0, $challenge->attempts);
    }

    public function test_unknown_and_disabled_accounts_receive_equivalent_neutral_response(): void
    {
        Mail::fake();

        $known = User::factory()->create(['email' => 'known@example.test', 'is_active' => true]);
        $disabled = User::factory()->create(['email' => 'disabled@example.test', 'is_active' => false]);

        $knownResponse = $this->post('/forgot-password', ['email' => $known->email]);
        $unknownResponse = $this->post('/forgot-password', ['email' => 'absent@example.test']);
        $disabledResponse = $this->post('/forgot-password', ['email' => $disabled->email]);

        $knownResponse->assertRedirect(route('password.otp.form'));
        $unknownResponse->assertRedirect(route('password.otp.form'));
        $disabledResponse->assertRedirect(route('password.otp.form'));

        $this->assertSame(
            $knownResponse->getSession()->get('status'),
            $unknownResponse->getSession()->get('status'),
        );
        $this->assertSame(
            $knownResponse->getSession()->get('status'),
            $disabledResponse->getSession()->get('status'),
        );

        Mail::assertSent(PasswordResetOtpMail::class, 1);
        Mail::assertSent(PasswordResetOtpMail::class, fn (PasswordResetOtpMail $mail) => $mail->hasTo($known->email));
        $this->assertDatabaseMissing('password_reset_otps', ['email' => 'absent@example.test']);
        $this->assertDatabaseMissing('password_reset_otps', ['email' => $disabled->email]);
    }

    public function test_password_can_be_reset_with_valid_otp_and_code_cannot_be_reused(): void
    {
        Mail::fake();
        Event::fake([PasswordReset::class]);

        $user = User::factory()->create([
            'password' => Hash::make('OldPassword123!'),
            'remember_token' => 'old-remember-token',
        ]);

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect(route('password.otp.form'));

        $code = $this->captureSentOtp();

        $this->get('/forgot-password/verify')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Auth/VerifyPasswordResetOtp')
                ->where('email', $user->email));

        $this->post('/forgot-password/verify', [
            'code' => $code,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        $user->refresh();
        $this->assertTrue(Hash::check('NewPassword123!', $user->password));
        $this->assertFalse(Hash::check('OldPassword123!', $user->password));
        $this->assertNotSame('old-remember-token', $user->remember_token);
        Event::assertDispatched(PasswordReset::class, fn (PasswordReset $event) => $event->user->is($user));
        $this->assertDatabaseMissing('password_reset_otps', ['email' => $user->email]);

        // Re-using the same code must fail.
        $this->withSession(['password_reset_otp_email' => $user->email])
            ->post('/forgot-password/verify', [
                'code' => $code,
                'password' => 'AnotherPassword123!',
                'password_confirmation' => 'AnotherPassword123!',
            ])
            ->assertSessionHasErrors('code');

        $this->assertTrue(Hash::check('NewPassword123!', $user->fresh()->password));
    }

    public function test_five_incorrect_attempts_exhaust_challenge(): void
    {
        Mail::fake();

        $user = User::factory()->create(['password' => Hash::make('InitialPass123!')]);

        $this->post('/forgot-password', ['email' => $user->email]);
        $realCode = $this->captureSentOtp();
        $wrongCode = $realCode === '000000' ? '111111' : '000000';

        for ($i = 0; $i < PasswordResetOtpService::MAX_ATTEMPTS; $i++) {
            $this->post('/forgot-password/verify', [
                'code' => $wrongCode,
                'password' => 'ChangedPass123!',
                'password_confirmation' => 'ChangedPass123!',
            ])->assertSessionHasErrors('code');
        }

        $this->assertDatabaseMissing('password_reset_otps', ['email' => $user->email]);

        $this->post('/forgot-password/verify', [
            'code' => $realCode,
            'password' => 'ChangedPass123!',
            'password_confirmation' => 'ChangedPass123!',
        ])->assertSessionHasErrors('code');

        $this->assertTrue(Hash::check('InitialPass123!', $user->fresh()->password));
    }

    public function test_correct_code_succeeds_on_fifth_allowed_attempt(): void
    {
        Mail::fake();

        $user = User::factory()->create(['password' => Hash::make('InitialPass123!')]);

        $this->post('/forgot-password', ['email' => $user->email]);
        $secondCode = $this->captureSentOtp();
        $wrongSecond = $secondCode === '222222' ? '333333' : '222222';

        for ($i = 0; $i < 4; $i++) {
            $this->post('/forgot-password/verify', [
                'code' => $wrongSecond,
                'password' => 'ChangedPass123!',
                'password_confirmation' => 'ChangedPass123!',
            ])->assertSessionHasErrors('code');
        }

        $this->post('/forgot-password/verify', [
            'code' => $secondCode,
            'password' => 'ChangedPass123!',
            'password_confirmation' => 'ChangedPass123!',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('ChangedPass123!', $user->fresh()->password));
    }

    public function test_expired_otp_is_rejected(): void
    {
        Mail::fake();

        $user = User::factory()->create(['password' => Hash::make('OldPass123!')]);
        $this->post('/forgot-password', ['email' => $user->email]);
        $code = $this->captureSentOtp();

        $this->travel(10)->minutes();

        $this->post('/forgot-password/verify', [
            'code' => $code,
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertSessionHasErrors('code');

        $this->assertTrue(Hash::check('OldPass123!', $user->fresh()->password));
        $this->assertDatabaseMissing('password_reset_otps', ['email' => $user->email]);
    }

    public function test_password_validation_error_does_not_consume_valid_otp(): void
    {
        Mail::fake();

        $user = User::factory()->create(['password' => Hash::make('OldPass123!')]);
        $this->post('/forgot-password', ['email' => $user->email]);
        $code = $this->captureSentOtp();

        // Confirmation mismatch must fail password validation without touching attempts.
        $this->post('/forgot-password/verify', [
            'code' => $code,
            'password' => 'NewPass123!',
            'password_confirmation' => 'Mismatch123!',
        ])->assertSessionHasErrors('password');

        $challenge = PasswordResetOtp::query()->where('email', $user->email)->firstOrFail();
        $this->assertSame(0, $challenge->attempts);

        // Same code still works with valid password.
        $this->post('/forgot-password/verify', [
            'code' => $code,
            'password' => 'NewPass123!',
            'password_confirmation' => 'NewPass123!',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));
    }

    public function test_delivery_failure_returns_neutral_response_deletes_challenge_and_hides_otp_from_logs(): void
    {
        Log::spy();
        Mail::shouldReceive('mailer')
            ->once()
            ->andThrow(new \RuntimeException('Relay unavailable secret-token-123'));

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect(route('password.otp.form'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('password_reset_otps', ['email' => $user->email]);

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(function (string $message, array $context): bool {
                $serialized = $message . json_encode($context);

                return ! str_contains($serialized, 'secret-token-123')
                    && ($context['exception_class'] ?? null) === \RuntimeException::class;
            });
    }

    public function test_otp_routes_are_rate_limited(): void
    {
        Mail::fake();

        for ($i = 0; $i < 10; $i++) {
            $this->post('/forgot-password', ['email' => 'rate-limit@example.test'])
                ->assertRedirect(route('password.otp.form'));
        }

        $this->post('/forgot-password', ['email' => 'rate-limit@example.test'])
            ->assertStatus(429);
    }

    public function test_admin_initiated_reset_link_flow_remains_functional(): void
    {
        $user = User::factory()->create(['password' => Hash::make('OldPass123!')]);
        $token = Password::broker()->createToken($user);

        $this->get('/reset-password/' . $token)->assertOk();

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'AdminResetPass123!',
            'password_confirmation' => 'AdminResetPass123!',
        ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('AdminResetPass123!', $user->fresh()->password));
    }

    private function captureSentOtp(): string
    {
        $sent = Mail::sent(PasswordResetOtpMail::class)->last();
        $this->assertNotNull($sent, 'Expected PasswordResetOtpMail to be sent.');

        return $sent->code;
    }
}
