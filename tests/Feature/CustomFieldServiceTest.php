<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CustomFieldDefinition;
use App\Support\CustomFieldService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CustomFieldServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_custom_field_values_are_validated_against_the_current_company_and_entity(): void
    {
        $company = $this->createCompany('fields-company');
        $otherCompany = $this->createCompany('other-fields-company');

        CustomFieldDefinition::create([
            'company_id' => $company->id,
            'entity_type' => 'client',
            'label' => 'Segment',
            'field_key' => 'segment',
            'type' => 'select',
            'options' => ['commerce', 'services'],
            'is_required' => true,
        ]);
        CustomFieldDefinition::create([
            'company_id' => $otherCompany->id,
            'entity_type' => 'client',
            'label' => 'Niveau',
            'field_key' => 'level',
            'type' => 'text',
            'is_required' => true,
        ]);

        $request = Request::create('/', 'POST', ['custom_fields' => ['segment' => 'services']]);
        $values = app(CustomFieldService::class)->validateValues($request, $company->id, 'client');

        $this->assertSame(['segment' => 'services'], $values);
    }

    public function test_custom_field_service_rejects_unknown_values(): void
    {
        $company = $this->createCompany('required-fields-company');
        CustomFieldDefinition::create([
            'company_id' => $company->id,
            'entity_type' => 'supplier',
            'label' => 'Catégorie',
            'field_key' => 'category',
            'type' => 'text',
            'is_required' => true,
        ]);

        $service = app(CustomFieldService::class);
        $this->expectException(ValidationException::class);
        $service->validateValues(Request::create('/', 'POST', ['custom_fields' => ['unapproved' => 'value']]), $company->id, 'supplier');
    }

    public function test_custom_field_service_requires_required_values(): void
    {
        $company = $this->createCompany('required-fields-company');
        CustomFieldDefinition::create([
            'company_id' => $company->id,
            'entity_type' => 'supplier',
            'label' => 'Catégorie',
            'field_key' => 'category',
            'type' => 'text',
            'is_required' => true,
        ]);

        $this->expectException(ValidationException::class);
        app(CustomFieldService::class)->validateValues(Request::create('/', 'POST', ['custom_fields' => []]), $company->id, 'supplier');
    }

    public function test_employee_custom_fields_are_persistable_and_validated(): void
    {
        $company = $this->createCompany('employee-fields-company');
        CustomFieldDefinition::create([
            'company_id' => $company->id,
            'entity_type' => 'employee',
            'label' => 'Langue préférée',
            'field_key' => 'preferred_language',
            'type' => 'text',
            'is_required' => false,
        ]);

        $values = app(CustomFieldService::class)->validateValues(
            Request::create('/', 'POST', ['custom_fields' => ['preferred_language' => 'Français']]),
            $company->id,
            'employee'
        );

        $this->assertSame(['preferred_language' => 'Français'], $values);
        $this->assertTrue(Schema::hasColumn('employees', 'custom_fields'));
    }

    private function createCompany(string $slug): Company
    {
        return Company::create([
            'name' => ucfirst($slug),
            'slug' => $slug,
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
    }
}
