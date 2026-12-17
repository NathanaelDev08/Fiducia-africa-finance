<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccountingEntryLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_accounting_page_can_open_a_single_linked_entry(): void
    {
        $company = Company::create([
            'name' => 'Accounting Link Company',
            'slug' => 'accounting-link-company',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => 'super-admin', 'guard_name' => 'web']));
        $user->companies()->attach($company->id, ['is_active' => true, 'role' => 'admin']);
        $journal = Journal::create([
            'company_id' => $company->id,
            'code' => 'VTES',
            'name' => 'Ventes',
            'type' => 'sale',
        ]);
        $entry = JournalEntry::create([
            'company_id' => $company->id,
            'journal_id' => $journal->id,
            'entry_date' => '2026-12-17',
            'reference' => 'VTES-TEST-001',
            'description' => 'Facture de test',
            'status' => 'posted',
        ]);

        $this->actingAs($user)
            ->withSession(['active_company_id' => $company->id])
            ->get(route('accounting.index', ['entry_id' => $entry->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Accounting/Index')
                ->where('focusedEntryId', $entry->id)
                ->has('entries.data', 1)
                ->where('entries.data.0.id', $entry->id));
    }
}
