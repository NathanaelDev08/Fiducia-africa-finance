<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Modules\Tax\Models\TaxDeclaration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationsPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_notifications_page_tracks_read_state_and_marks_read(): void
    {
        $company = Company::create([
            'name' => 'BATI YAO SARL',
            'slug' => 'bati-yao-notif',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);

        $user = User::factory()->create(['email_verified_at' => now()]);
        $user->companies()->attach($company->id, ['role' => 'admin-company', 'is_active' => true]);

        TaxDeclaration::create([
            'company_id' => $company->id,
            'reference' => 'ITS-202611',
            'type' => 'ITS',
            'period' => '2026-11',
            'due_date' => now()->subDays(5)->toDateString(),
            'tax_amount' => 18680,
            'status' => 'pending',
        ]);

        $this->actingAs($user)->withSession(['active_company_id' => $company->id]);

        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('System/Notifications')
                ->where('high_count', 1)
                ->where('unread_count', 1)
                ->where('alerts.0.is_read', false));

        $this->postJson(route('notifications.read-all'))
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->get(route('notifications.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('unread_count', 0)
                ->where('alerts.0.is_read', true));
    }
}
