<?php

namespace App\Support;

use App\Models\CustomFieldDefinition;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CustomFieldService
{
    public function definitions(int $companyId, string $entityType)
    {
        return CustomFieldDefinition::query()
            ->where('company_id', $companyId)
            ->where('entity_type', $entityType)
            ->orderBy('id')
            ->get();
    }

    public function validateValues(Request $request, int $companyId, string $entityType): array
    {
        $definitions = $this->definitions($companyId, $entityType);
        $values = $request->input('custom_fields', []);

        if (! is_array($values)) {
            throw ValidationException::withMessages([
                'custom_fields' => 'Les champs personnalisés doivent être envoyés sous forme de liste.',
            ]);
        }

        $knownKeys = $definitions->pluck('field_key')->all();
        if (array_diff(array_keys($values), $knownKeys)) {
            throw ValidationException::withMessages([
                'custom_fields' => 'Un ou plusieurs champs personnalisés ne sont pas autorisés.',
            ]);
        }

        $rules = ['custom_fields' => ['nullable', 'array']];
        foreach ($definitions as $definition) {
            $fieldRules = $definition->is_required ? ['required'] : ['nullable'];
            $fieldRules = match ($definition->type) {
                'text' => [...$fieldRules, 'string', 'max:500'],
                'number' => [...$fieldRules, 'numeric'],
                'date' => [...$fieldRules, 'date'],
                'boolean' => [...$fieldRules, 'boolean'],
                'select' => [...$fieldRules, Rule::in($definition->options ?? [])],
                default => [...$fieldRules, 'prohibited'],
            };
            $rules['custom_fields.'.$definition->field_key] = $fieldRules;
        }

        $validated = Validator::make(['custom_fields' => $values], $rules)->validate();

        return $validated['custom_fields'] ?? [];
    }
}
