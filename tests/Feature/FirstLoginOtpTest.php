<?php

namespace Tests\Feature;

use App\Mail\FirstLoginOtpMail;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class FirstLoginOtpTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_login_requires_the_email_otp_before_dashboard_access(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'otp-user@example.com',
            'first_login_otp_required' => true,
            'first_login_otp_verified_at' => null,
        ]);
        $this->giveCompanyAccess($user);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/otp');

        $code = null;
        Mail::assertSent(FirstLoginOtpMail::class, function (FirstLoginOtpMail $mail) use (&$code, $user) {
            $code = $mail->code;

            return $mail->hasTo($user->email);
        });

        $this->get('/dashboard')->assertRedirect('/otp');
        $this->get('/otp')->assertOk();

        $this->post('/otp/verify', ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->post('/otp/verify', ['code' => $code])
            ->assertRedirect('/dashboard');

        $this->assertNotNull($user->fresh()->first_login_otp_verified_at);
        $this->get('/dashboard')->assertOk();
    }

    public function test_users_who_must_change_password_can_complete_otp_first(): void
    {
        Mail::fake();
        $user = User::factory()->create([
            'email' => 'activation-otp-user@example.com',
            'must_change_password' => true,
            'first_login_otp_required' => true,
            'first_login_otp_verified_at' => null,
        ]);
        $this->giveCompanyAccess($user);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect('/otp');

        $code = null;
        Mail::assertSent(FirstLoginOtpMail::class, function (FirstLoginOtpMail $mail) use (&$code, $user) {
            $code = $mail->code;

            return $mail->hasTo($user->email);
        });

        $this->get('/otp')->assertOk();
        $this->post('/otp/verify', ['code' => $code])->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect(route('password.change'));
    }

    private function giveCompanyAccess(User $user): void
    {
        $company = Company::create([
            'name' => 'OTP Company',
            'slug' => 'otp-company',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $user->companies()->attach($company->id, [
            'role' => 'admin',
            'is_active' => true,
        ]);
    }
}
