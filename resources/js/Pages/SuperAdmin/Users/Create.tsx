import ErpLayout from '@/Layouts/ErpLayout';
import { Head, useForm } from '@inertiajs/react';
import FormSections from '@/Components/FormSections';

interface Company { id: number; name: string; }
interface Module { id: number; code: string; name: string; }

export default function Create({ companies, modules, roles, initialCompanyId }: { companies: Company[]; modules: Module[]; roles: Record<string, string>; initialCompanyId?: number | null }) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        company_id: initialCompanyId ?? companies[0]?.id ?? '',
        role: 'employee',
        modules: [] as number[],
        password: '',
        password_confirmation: '',
    });

    const toggleModule = (id: number) => {
        setData('modules', data.modules.includes(id) ? data.modules.filter((m) => m !== id) : [...data.modules, id]);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/super-admin/users');
    };

    return (
        <ErpLayout>
            <Head title="Nouvel utilisateur" />
            <div className="w-full px-4 py-8 sm:px-6 lg:px-8">
                <h1 className="mb-1 text-2xl font-bold"> Créer un utilisateur</h1>
                <p className="mb-6 text-sm text-gray-500">
                    Définissez le mot de passe directement, puis copiez ou partagez les identifiants créés par WhatsApp ou message.
                </p>

                <FormSections sections={[{
                    title: 'Compte utilisateur et accès',
                    description: 'Renseignez les informations du compte et choisissez les modules accessibles.',
                    content: (
                <form onSubmit={submit} className="space-y-6 rounded-lg bg-white p-6 shadow">
                    <div>
                        <label className="block text-sm font-medium">Nom complet *</label>
                        <input type="text" value={data.name} onChange={(e) => setData('name', e.target.value)} required className="mt-1 w-full rounded border px-3 py-2" />
                        {errors.name && <p className="text-sm text-red-600">{errors.name}</p>}
                    </div>

                    <div>
                        <label className="block text-sm font-medium">Email *</label>
                        <input type="email" value={data.email} onChange={(e) => setData('email', e.target.value)} required className="mt-1 w-full rounded border px-3 py-2" />
                        {errors.email && <p className="text-sm text-red-600">{errors.email}</p>}
                    </div>

                    <div>
                        <label className="block text-sm font-medium">Mot de passe *</label>
                        <input type="password" value={data.password} onChange={(e) => setData('password', e.target.value)} required minLength={8} maxLength={255} autoComplete="new-password" className="mt-1 w-full rounded border px-3 py-2" />
                        {errors.password && <p className="text-sm text-red-600">{errors.password}</p>}
                    </div>

                    <div>
                        <label className="block text-sm font-medium">Confirmer le mot de passe *</label>
                        <input type="password" value={data.password_confirmation} onChange={(e) => setData('password_confirmation', e.target.value)} required minLength={8} maxLength={255} autoComplete="new-password" className="mt-1 w-full rounded border px-3 py-2" />
                    </div>

                    <div>
                        <label className="block text-sm font-medium">Entreprise *</label>
                        <select value={data.company_id} onChange={(e) => setData('company_id', Number(e.target.value))} required className="mt-1 w-full rounded border px-3 py-2">
                            {companies.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                        </select>
                        {errors.company_id && <p className="text-sm text-red-600">{errors.company_id}</p>}
                    </div>

                    <div>
                        <label className="block text-sm font-medium">Rôle *</label>
                        <select value={data.role} onChange={(e) => setData('role', e.target.value)} required className="mt-1 w-full rounded border px-3 py-2">
                            {Object.entries(roles).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                        </select>
                        {errors.role && <p className="text-sm text-red-600">{errors.role}</p>}
                    </div>

                    <div>
                        <label className="block text-sm font-medium">Modules accessibles *</label>
                        <div className="mt-2 grid grid-cols-2 gap-2 rounded border p-3">
                            {modules.map((m) => (
                                <label key={m.id} className="flex items-center gap-2 text-sm">
                                    <input type="checkbox" checked={data.modules.includes(m.id)} onChange={() => toggleModule(m.id)} />
                                    {m.name}
                                </label>
                            ))}
                        </div>
                        {errors.modules && <p className="text-sm text-red-600">{errors.modules}</p>}
                    </div>

                    <div className="flex justify-end space-x-2 border-t pt-4">
                        <a href="/super-admin/users" className="rounded border px-4 py-2">Annuler</a>
                        <button type="submit" disabled={processing} className="rounded bg-blue-600 px-4 py-2 text-white hover:bg-blue-700 disabled:opacity-50">
                            Créer avec ces accès
                        </button>
                    </div>
                </form>
                    ),
                }]} />
            </div>
        </ErpLayout>
    );
}
