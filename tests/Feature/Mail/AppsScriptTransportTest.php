<?php

namespace Tests\Feature\Mail;

use App\Mail\Transport\AppsScriptTransport;
use App\Mail\UserActivationMail;
use App\Models\Company;
use App\Models\SystemModule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class AppsScriptTransportTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_invitation_sends_login_instructions_and_access_summary(): void
    {
        config([
            'mail.default' => 'apps-script',
            'services.google_apps_script.url' => 'https://script.google.com/macros/s/test/exec',
            'services.google_apps_script.token' => 'test-token',
        ]);
        Http::fake([
            'https://script.google.com/macros/s/test/exec' => Http::response(['ok' => true]),
        ]);

        $company = Company::create([
            'name' => 'Acme invitation',
            'slug' => 'acme-invitation',
            'short_name' => 'ACME',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $module = SystemModule::create([
            'code' => 'apps-script-mail-test',
            'name' => 'Test module',
            'route' => 'dashboard',
            'description' => 'Test',
            'is_base_module' => false,
            'display_order' => 999,
            'is_active' => true,
        ]);
        $user = User::factory()->create(['email' => 'invitee@example.com']);
        $user->companies()->attach($company->id, ['role' => 'manager', 'is_active' => true]);
        $user->modules()->attach($module->id, [
            'can_view' => true,
            'can_create' => true,
            'can_edit' => false,
            'can_delete' => false,
        ]);

        Mail::to($user->email)->send(new UserActivationMail(
            $user,
            route('activation.show', ['user' => $user->id, 'token' => 'activation-token']),
            'Nathanael',
        ));

        Http::assertSent(fn (Request $request): bool => $request->data()['to'] === $user->email
            && str_contains($request->data()['html'], 'Activer mon compte')
            && str_contains($request->data()['html'], route('login'))
            && str_contains($request->data()['html'], 'Test module')
            && str_contains($request->data()['html'], 'Créer')
            && str_contains($request->data()['html'], 'invitee@example.com')
        );
    }

    public function test_password_reset_message_is_sent_through_the_apps_script_relay(): void
    {
        config([
            'services.google_apps_script.url' => 'https://script.google.com/macros/s/test/exec',
            'services.google_apps_script.token' => 'test-token',
        ]);
        Http::fake([
            'https://script.google.com/macros/s/test/exec' => Http::response(['ok' => true]),
        ]);

        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect();

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://script.google.com/macros/s/test/exec'
            && $request->data()['apiToken'] === 'test-token'
            && $request->data()['to'] === $user->email
            && $request->data()['subject'] !== ''
            && preg_match('/\b\d{6}\b/', $request->data()['html']) === 1
            && ! str_contains($request->data()['html'], 'reset-password')
        );
    }

    public function test_apps_script_transport_fails_when_the_relay_does_not_confirm_delivery(): void
    {
        config([
            'services.google_apps_script.url' => 'https://script.google.com/macros/s/test/exec',
            'services.google_apps_script.token' => 'test-token',
        ]);
        Http::fake([
            'https://script.google.com/macros/s/test/exec' => Http::response(['ok' => false], 200),
        ]);

        $this->expectException(TransportException::class);

        app('mail.manager')->mailer('apps-script')->raw(
            'Message body',
            fn ($message) => $message->to('member@example.com')->subject('Test'),
        );
    }

    public function test_apps_script_transport_rejects_attachments_instead_of_dropping_them(): void
    {
        config([
            'services.google_apps_script.url' => 'https://script.google.com/macros/s/test/exec',
            'services.google_apps_script.token' => 'test-token',
        ]);

        $this->expectException(TransportException::class);

        (new AppsScriptTransport('https://script.google.com/macros/s/test/exec', 'test-token'))->send(
            (new Email)
                ->from('sender@example.com')
                ->to('member@example.com')
                ->subject('Test')
                ->text('Message body')
                ->attach('attachment'),
        );
    }
}
