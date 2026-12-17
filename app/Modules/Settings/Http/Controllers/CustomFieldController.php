<?php

namespace App\Modules\Settings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CustomFieldDefinition;
use App\Models\Company;
use App\Modules\Hr\Models\Employee;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Sales\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CustomFieldController extends Controller
{
    private function company(Request $request): Company
    {
        return $this->currentCompany($request);
    }

    private function authorizeManager(Request $request, Company $company): void
    {
        $isCompanyAdmin = DB::table('company_user')
            ->where('company_id', $company->id)
            ->where('user_id', $request->user()->id)
            ->where('is_active', true)
            ->whereIn('role', ['admin', 'admin-company'])
            ->exists();

        abort_unless(
            ($request->user()->isSuperAdmin() || $isCompanyAdmin) && ! $request->user()->is_support_account,
            403,
            'Action réservée à l’administrateur de cette entreprise.'
        );
    }

    public function store(Request $request)
    {
        $company = $this->company($request);
        $this->authorizeManager($request, $company);
        $entityType = $request->validate([
            'entity_type' => ['required', Rule::in(['client', 'supplier', 'employee'])],
        ])['entity_type'];

        $data = $request->validate([
            'entity_type' => ['required', Rule::in(['client', 'supplier', 'employee'])],
            'label' => ['required', 'string', 'max:100'],
            'field_key' => [
                'required',
                'string',
                'max:50',
                'regex:/^[a-z][a-z0-9_]*$/',
                Rule::unique('custom_field_definitions', 'field_key')
                    ->where('company_id', $company->id)
                    ->where('entity_type', $entityType),
            ],
            'type' => ['required', Rule::in(['text', 'number', 'date', 'boolean', 'select'])],
            'options' => ['nullable', 'array', 'required_if:type,select', 'min:2'],
            'options.*' => ['required', 'string', 'max:100', 'distinct'],
            'is_required' => ['required', 'boolean'],
        ]);

        CustomFieldDefinition::create([
            ...$data,
            'company_id' => $company->id,
            'options' => $data['type'] === 'select' ? array_values($data['options']) : null,
        ]);

        return back()->with('success', 'Champ personnalisé créé.');
    }

    public function destroy(Request $request, CustomFieldDefinition $customField)
    {
        $company = $this->company($request);
        $this->authorizeManager($request, $company);
        abort_unless($customField->company_id === $company->id, 404);
        abort_unless(in_array($customField->entity_type, ['client', 'supplier', 'employee'], true), 404);

        $model = match ($customField->entity_type) {
            'client' => Client::class,
            'supplier' => Supplier::class,
            'employee' => Employee::class,
        };
        $fieldKey = $customField->field_key;

        DB::transaction(function () use ($model, $company, $fieldKey, $customField): void {
            $query = $model::query();
            if ($model === Employee::class) {
                $query->withTrashed();
            }

            $query->where('company_id', $company->id)->orderBy('id')->chunkById(100, function ($records) use ($fieldKey): void {
                foreach ($records as $record) {
                    $values = $record->custom_fields ?? [];
                    if (array_key_exists($fieldKey, $values)) {
                        unset($values[$fieldKey]);
                        $record->forceFill(['custom_fields' => $values])->save();
                    }
                }
            });

            $customField->delete();
        });

        return back()->with('success', 'Champ personnalisé supprimé.');
    }
}
