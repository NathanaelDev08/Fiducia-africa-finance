<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Feedback;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FeedbackSubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function makeCompany(string $slug = 'demo'): Company
    {
        return Company::create([
            'name' => 'FIDUCIA Démo',
            'slug' => $slug,
            'short_name' => 'DEMO',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
    }

    public function test_guest_cannot_submit_feedback(): void
    {
        $this->post('/feedback', [
            'category' => 'bug',
            'message' => 'Un message suffisamment long.',
        ])->assertRedirect('/login');

        $this->assertDatabaseCount('feedback', 0);
    }

    public function test_authenticated_user_can_submit_feedback(): void
    {
        $company = $this->makeCompany();
        $user = User::factory()->create();
        $user->companies()->attach($company->id, ['role' => 'employee', 'is_active' => true]);

        $this->actingAs($user)->post('/feedback', [
            'category' => 'bug',
            'rating' => 4,
            'message' => 'Le bouton de validation ne répond pas.',
            'page_url' => '/comptabilite',
        ])->assertRedirect();

        $this->assertDatabaseHas('feedback', [
            'user_id' => $user->id,
            'company_id' => $company->id,
            'category' => 'bug',
            'rating' => 4,
            'status' => Feedback::STATUS_NEW,
            'page_url' => '/comptabilite',
        ]);
    }

    public function test_author_company_and_status_are_forged_server_side(): void
    {
        $company = $this->makeCompany('demo-2');
        $otherCompany = $this->makeCompany('autre');
        $user = User::factory()->create();
        $other = User::factory()->create();
        $user->companies()->attach($company->id, ['role' => 'employee', 'is_active' => true]);

        $this->actingAs($user)->post('/feedback', [
            'category' => 'suggestion',
            'message' => 'Ajouter un filtre par période.',
            'user_id' => $other->id,
            'company_id' => $otherCompany->id,
            'status' => Feedback::STATUS_ARCHIVED,
        ])->assertRedirect();

        $this->assertDatabaseHas('feedback', [
            'user_id' => $user->id,
            'company_id' => $company->id,
            'status' => Feedback::STATUS_NEW,
        ]);
        $this->assertDatabaseMissing('feedback', ['user_id' => $other->id]);
    }

    public function test_invalid_feedback_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/feedback', [
            'category' => 'inconnue',
            'rating' => 9,
            'message' => 'court',
        ])->assertSessionHasErrors(['category', 'rating', 'message']);

        $this->assertDatabaseCount('feedback', 0);
    }

    public function test_feedback_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/feedback')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Feedback/Index', false)
                ->has('categories', 3));
    }
}
