<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ApplicationLocaleTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_company_language_is_shared_with_inertia_pages(): void
    {
        $company = Company::create([
            'name' => 'Fiducia Locale',
            'slug' => 'fiducia-locale',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $user = User::factory()->create();
        $user->companies()->attach($company->id, [
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->actingAs($user)->withSession(['active_company_id' => $company->id]);
        $this->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'fr'));

        Setting::create([
            'company_id' => $company->id,
            'key' => 'language',
            'value' => 'en',
            'group' => 'general',
        ]);

        $this->get(route('profile.edit'))
            ->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
    }
}
