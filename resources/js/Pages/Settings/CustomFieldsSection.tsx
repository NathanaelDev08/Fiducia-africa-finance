import { useState } from 'react';
import { router } from '@inertiajs/react';
import FormSections from '@/Components/FormSections';

interface CustomField {
    id: number;
    entity_type: 'client' | 'supplier' | 'employee';
    label: string;
    field_key: string;
    type: 'text' | 'number' | 'date' | 'boolean' | 'select';
    options: string[] | null;
    is_required: boolean;
}

interface Props {
    fields: CustomField[];
}

const entityLabels = { client: 'Client', supplier: 'Fournisseur', employee: 'Employé' };
const typeLabels = { text: 'Texte', number: 'Nombre', date: 'Date', boolean: 'Oui / Non', select: 'Liste de choix' };

export default function CustomFieldsSection({ fields }: Props) {
    const [entityType, setEntityType] = useState<'client' | 'supplier' | 'employee'>('client');
    const [type, setType] = useState<CustomField['type']>('text');
    const [optionsText, setOptionsText] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});

    const submit = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        const formData = new FormData(event.currentTarget);
        const options = optionsText.split('\n').map((option) => option.trim()).filter(Boolean);
        router.post(route('settings.custom-fields.store'), {
            entity_type: entityType,
            label: formData.get('label'),
            field_key: formData.get('field_key'),
            type,
            options: type === 'select' ? options : null,
            is_required: formData.get('is_required') === 'on',
        }, { onError: setErrors });
    };

    const deleteField = (field: CustomField) => {
        if (window.confirm(`Supprimer le champ « ${field.label} » et ses valeurs ?`)) {
            router.delete(route('settings.custom-fields.destroy', field.id));
        }
    };

    return (
        <div className="space-y-6">
            <section className="rounded-lg bg-white p-6 shadow-sm">
                <h2 className="text-lg font-semibold text-gray-900">Ajouter un champ personnalisé</h2>
                <p className="mt-1 text-sm text-gray-500">Les champs sont propres à cette entreprise et apparaissent sur les fiches employés, clients ou fournisseurs.</p>
                <FormSections sections={[{
                    title: 'Définition du champ',
                    description: 'Choisissez la fiche concernée et définissez le type de donnée.',
                    content: (
                <form onSubmit={submit} className="mt-5 grid gap-4 md:grid-cols-2">
                    <label className="text-sm font-medium text-gray-700">
                        Fiche
                        <select value={entityType} onChange={(event) => setEntityType(event.target.value as 'client' | 'supplier' | 'employee')} className="mt-1 w-full rounded-md border-gray-300 text-sm">
                            <option value="client">Client</option>
                            <option value="supplier">Fournisseur</option>
                            <option value="employee">Employé</option>
                        </select>
                    </label>
                    <label className="text-sm font-medium text-gray-700">
                        Libellé
                        <input name="label" required maxLength={100} className="mt-1 w-full rounded-md border-gray-300 text-sm" />
                        {errors.label && <span className="text-xs text-red-600">{errors.label}</span>}
                    </label>
                    <label className="text-sm font-medium text-gray-700">
                        Clé technique
                        <input name="field_key" required pattern="[a-z][a-z0-9_]*" maxLength={50} placeholder="ex: segment_client" className="mt-1 w-full rounded-md border-gray-300 text-sm font-mono" />
                        {errors.field_key && <span className="text-xs text-red-600">{errors.field_key}</span>}
                    </label>
                    <label className="text-sm font-medium text-gray-700">
                        Type
                        <select value={type} onChange={(event) => setType(event.target.value as CustomField['type'])} className="mt-1 w-full rounded-md border-gray-300 text-sm">
                            {Object.entries(typeLabels).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                        </select>
                    </label>
                    {type === 'select' && (
                        <label className="text-sm font-medium text-gray-700 md:col-span-2">
                            Choix (un par ligne)
                            <textarea value={optionsText} onChange={(event) => setOptionsText(event.target.value)} required rows={3} className="mt-1 w-full rounded-md border-gray-300 text-sm" />
                            {errors.options && <span className="text-xs text-red-600">{errors.options}</span>}
                        </label>
                    )}
                    <label className="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="is_required" />
                        Champ obligatoire
                    </label>
                    <div className="flex justify-end md:col-span-2">
                        <button type="submit" className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700">Créer le champ</button>
                    </div>
                </form>
                    ),
                }]} />
            </section>

            <section className="rounded-lg bg-white p-6 shadow-sm">
                <h2 className="text-lg font-semibold text-gray-900">Champs configurés</h2>
                {fields.length === 0 ? <p className="mt-3 text-sm text-gray-500">Aucun champ personnalisé pour le moment.</p> : (
                    <div className="mt-4 overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead><tr className="border-b text-xs uppercase text-gray-500"><th className="p-2">Fiche</th><th className="p-2">Libellé</th><th className="p-2">Clé</th><th className="p-2">Type</th><th className="p-2">Obligatoire</th><th className="p-2"></th></tr></thead>
                            <tbody>{fields.map((field) => <tr key={field.id} className="border-b last:border-0">
                                <td className="p-2">{entityLabels[field.entity_type]}</td>
                                <td className="p-2">{field.label}</td>
                                <td className="p-2 font-mono text-xs">{field.field_key}</td>
                                <td className="p-2">{typeLabels[field.type]}</td>
                                <td className="p-2">{field.is_required ? 'Oui' : 'Non'}</td>
                                <td className="p-2 text-right"><button type="button" onClick={() => deleteField(field)} className="text-red-600 hover:underline">Supprimer</button></td>
                            </tr>)}</tbody>
                        </table>
                    </div>
                )}
            </section>
        </div>
    );
}
