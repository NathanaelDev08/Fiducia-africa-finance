<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Feedback;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FeedbackAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->app['cache']->forget('spatie.permission.cache');

        foreach (['super-admin', 'admin-company', 'employee'] as $name) {
            Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
    }

    private function makeFeedback(): Feedback
    {
        $company = Company::create([
            'name' => 'FIDUCIA Démo',
            'slug' => 'demo-admin',
            'short_name' => 'DEMO',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $user = User::factory()->create(['name' => 'Testeur']);

        return Feedback::create([
            'user_id' => $user->id,
            'company_id' => $company->id,
            'category' => Feedback::CATEGORY_BUG,
            'rating' => 3,
            'message' => 'Un message de test suffisamment long.',
            'page_url' => '/comptabilite',
            'status' => Feedback::STATUS_NEW,
        ]);
    }

    private function superAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('super-admin');

        return $admin;
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/super-admin/feedback')->assertRedirect('/login');
    }

    public function test_regular_user_cannot_access_feedback_admin(): void
    {
        $user = User::factory()->create();
        $user->assignRole('employee');

        $this->actingAs($user)->get('/super-admin/feedback')->assertForbidden();
    }

    public function test_super_admin_sees_feedback_list(): void
    {
        $feedback = $this->makeFeedback();

        $this->actingAs($this->superAdmin())->get('/super-admin/feedback')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuperAdmin/Feedback/Index')
                ->has('feedback.data', 1)
                ->where('feedback.data.0.id', $feedback->id)
                ->where('feedback.data.0.status', Feedback::STATUS_NEW));
    }

    public function test_super_admin_can_mark_feedback_as_read(): void
    {
        $feedback = $this->makeFeedback();

        $this->actingAs($this->superAdmin())
            ->post("/super-admin/feedback/{$feedback->id}/status", ['status' => Feedback::STATUS_READ])
            ->assertRedirect();

        $this->assertDatabaseHas('feedback', [
            'id' => $feedback->id,
            'status' => Feedback::STATUS_READ,
        ]);
    }

    public function test_invalid_status_is_rejected(): void
    {
        $feedback = $this->makeFeedback();

        $this->actingAs($this->superAdmin())
            ->from('/super-admin/feedback')
            ->post("/super-admin/feedback/{$feedback->id}/status", ['status' => 'supprime'])
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('feedback', [
            'id' => $feedback->id,
            'status' => Feedback::STATUS_NEW,
        ]);
    }

    public function test_regular_user_cannot_change_status(): void
    {
        $feedback = $this->makeFeedback();
        $user = User::factory()->create();
        $user->assignRole('employee');

        $this->actingAs($user)
            ->post("/super-admin/feedback/{$feedback->id}/status", ['status' => Feedback::STATUS_ARCHIVED])
            ->assertForbidden();

        $this->assertDatabaseHas('feedback', [
            'id' => $feedback->id,
            'status' => Feedback::STATUS_NEW,
        ]);
    }
}
