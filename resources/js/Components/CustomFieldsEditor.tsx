import type { ChangeEvent } from 'react';
import { useTranslation } from '@/lib/i18n';

export interface CustomFieldDefinition {
    id: number;
    entity_type: 'client' | 'supplier' | 'employee';
    label: string;
    field_key: string;
    type: 'text' | 'number' | 'date' | 'boolean' | 'select';
    options: string[] | null;
    is_required: boolean;
}

interface Props {
    definitions: CustomFieldDefinition[];
    values: Record<string, string | number | boolean | null>;
    errors?: Record<string, string>;
    onChange: (fieldKey: string, value: string | number | boolean) => void;
}

export default function CustomFieldsEditor({ definitions, values, errors = {}, onChange }: Props) {
    const { t } = useTranslation();

    if (!definitions.length) return null;

    const changeValue = (definition: CustomFieldDefinition, event: ChangeEvent<HTMLInputElement | HTMLSelectElement>) => {
        const target = event.target;
        if (definition.type === 'boolean' && target instanceof HTMLInputElement) {
            onChange(definition.field_key, target.checked);
        } else {
            onChange(definition.field_key, target.value);
        }
    };

    return (
        <fieldset className="space-y-3 rounded-md border border-gray-200 p-3">
            <legend className="px-1 text-sm font-medium text-gray-700">{t('Informations complémentaires')}</legend>
            {definitions.map((definition) => {
                const errorKey = `custom_fields.${definition.field_key}`;
                const value = values[definition.field_key];
                return (
                    <div key={definition.id}>
                        {definition.type === 'boolean' ? (
                            <label className="flex items-center gap-2 text-sm text-gray-700">
                                <input
                                    type="checkbox"
                                    checked={Boolean(value)}
                                    onChange={(event) => changeValue(definition, event)}
                                />
                                {definition.label}{definition.is_required ? ' *' : ''}
                            </label>
                        ) : (
                            <label className="block text-sm font-medium text-gray-700">
                                {definition.label}{definition.is_required ? ' *' : ''}
                                {definition.type === 'select' ? (
                                    <select
                                        value={value == null ? '' : String(value)}
                                        required={definition.is_required}
                                        onChange={(event) => changeValue(definition, event)}
                                        className="mt-1 w-full rounded-md border-gray-300 text-sm"
                                    >
                                        <option value="">—</option>
                                        {(definition.options ?? []).map((option) => <option key={option} value={option}>{option}</option>)}
                                    </select>
                                ) : (
                                    <input
                                        type={definition.type === 'text' ? 'text' : definition.type}
                                        value={value == null ? '' : String(value)}
                                        required={definition.is_required}
                                        onChange={(event) => changeValue(definition, event)}
                                        className="mt-1 w-full rounded-md border-gray-300 text-sm"
                                    />
                                )}
                            </label>
                        )}
                        {errors[errorKey] && <p className="mt-1 text-xs text-red-600">{errors[errorKey]}</p>}
                    </div>
                );
            })}
        </fieldset>
    );
}
