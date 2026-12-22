import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';

interface CabinetMember { id: number; name: string; email: string; }
interface Cabinet { id: number; name: string; companies_count: number; users: CabinetMember[]; }
interface UserOption { id: number; name: string; email: string; type: string; }

export default function Index({ cabinets, users }: { cabinets: Cabinet[]; users: UserOption[] }) {
    const { flash } = usePage().props as { flash?: { success?: string; error?: string } };
    const createForm = useForm({ name: '' });

    return (
        <ErpLayout>
            <Head title="Cabinets — Super Admin" />
            <div className="mx-auto w-full max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
                <div className="mb-6">
                    <Link href="/super-admin/companies" className="text-sm text-blue-600 hover:underline">← Entreprises</Link>
                    <h1 className="mt-2 text-2xl font-bold">Cabinets</h1>
                </div>
                {flash?.success && <p role="status" className="mb-4 rounded bg-green-50 p-3 text-green-800">{flash.success}</p>}
                {flash?.error && <p role="alert" className="mb-4 rounded bg-red-50 p-3 text-red-800">{flash.error}</p>}

                <form onSubmit={(event) => {
                    event.preventDefault();
                    createForm.post('/super-admin/cabinets', { onSuccess: () => createForm.reset() });
                }} className="mb-6 flex flex-wrap items-end gap-3 rounded-lg border bg-white p-5">
                    <label className="min-w-[16rem] flex-1 text-sm font-medium">
                        Nom du cabinet
                        <input value={createForm.data.name} onChange={(event) => createForm.setData('name', event.target.value)} required maxLength={255} className="mt-1 w-full rounded border px-3 py-2" />
                        {createForm.errors.name && <span className="text-red-600">{createForm.errors.name}</span>}
                    </label>
                    <button disabled={createForm.processing} className="rounded bg-blue-600 px-4 py-2 text-sm text-white disabled:opacity-50">Créer le cabinet</button>
                </form>

                <div className="space-y-4">
                    {cabinets.map((cabinet) => (
                        <section key={cabinet.id} className="rounded-lg border bg-white p-5">
                            <div className="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h2 className="font-semibold">{cabinet.name}</h2>
                                    <p className="text-sm text-gray-500">{cabinet.companies_count} société(s) affiliée(s)</p>
                                </div>
                                <CabinetMemberForm cabinet={cabinet} users={users} />
                            </div>
                            <ul className="mt-4 flex flex-wrap gap-2">
                                {cabinet.users.map((user) => (
                                    <li key={user.id} className="flex items-center gap-2 rounded-full bg-gray-100 px-3 py-1 text-xs">
                                        <span>{user.name} · {user.email}</span>
                                        <button type="button" aria-label={`Révoquer ${user.name}`} onClick={() => {
                                            if (confirm(`Révoquer l'accès cabinet de ${user.name} ?`)) {
                                                router.delete(`/super-admin/cabinets/${cabinet.id}/members/${user.id}`);
                                            }
                                        }} className="font-semibold text-red-700 hover:underline">×</button>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))}
                    {cabinets.length === 0 && <p className="rounded-lg border bg-white p-6 text-sm text-gray-500">Aucun cabinet configuré.</p>}
                </div>
            </div>
        </ErpLayout>
    );
}

function CabinetMemberForm({ cabinet, users }: { cabinet: Cabinet; users: UserOption[] }) {
    const form = useForm({ user_id: '', role: 'member' });

    return (
        <form onSubmit={(event) => {
            event.preventDefault();
            form.post(`/super-admin/cabinets/${cabinet.id}/members`, { onSuccess: () => form.reset() });
        }} className="flex flex-wrap gap-2">
            <select aria-label={`Utilisateur à ajouter à ${cabinet.name}`} value={form.data.user_id} onChange={(event) => form.setData('user_id', event.target.value)} required className="rounded border px-2 py-2 text-sm">
                <option value="">Choisir un utilisateur</option>
                {users.map((user) => <option key={user.id} value={user.id}>{user.name} — {user.email}</option>)}
            </select>
            <select aria-label={`Rôle dans ${cabinet.name}`} value={form.data.role} onChange={(event) => form.setData('role', event.target.value)} className="rounded border px-2 py-2 text-sm">
                <option value="owner">Propriétaire</option>
                <option value="admin">Administrateur</option>
                <option value="member">Membre</option>
            </select>
            <button disabled={form.processing} className="rounded bg-brand-navy px-3 py-2 text-sm text-white disabled:opacity-50">Ajouter</button>
            {form.errors.user_id && <span className="text-sm text-red-600">{form.errors.user_id}</span>}
        </form>
    );
}
