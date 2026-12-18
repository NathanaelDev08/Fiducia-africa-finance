import ErpLayout from '@/Layouts/ErpLayout';
import { Head, router, useForm } from '@inertiajs/react';
import FormSections from '@/Components/FormSections';

type SupportUser = {
    id: number;
    name: string;
    email: string;
    email_verified_at: string | null;
    account_is_active: boolean;
};

export default function SupportUsersIndex({ users }: { users: SupportUser[] }) {
    const { data, setData, post, processing, errors, reset } = useForm({ name: '', email: '' });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        post('/super-admin/support-users', { onSuccess: () => reset() });
    };

    return (
        <ErpLayout>
            <Head title="Comptes Support" />
            <main className="mx-auto max-w-5xl space-y-6 px-4 py-8 sm:px-6">
                <div>
                    <h1 className="text-2xl font-bold text-gray-900">Comptes Support</h1>
                    <p className="mt-1 text-sm text-gray-600">Comptes nominatifs sans accès tenant permanent. Chaque session nécessite l’accord du tenant.</p>
                </div>

                <FormSections sections={[{
                    title: 'Nouveau compte Support',
                    description: 'Créez un compte nominatif et envoyez son invitation.',
                    content: (
                <form onSubmit={submit} className="grid gap-4 rounded-xl bg-white p-5 shadow-sm sm:grid-cols-3">
                    <div>
                        <label htmlFor="support-name" className="mb-1 block text-sm font-medium">Nom</label>
                        <input id="support-name" value={data.name} onChange={(event) => setData('name', event.target.value)} className="w-full rounded-md border-gray-300" required />
                        {errors.name && <p className="mt-1 text-sm text-red-600">{errors.name}</p>}
                    </div>
                    <div>
                        <label htmlFor="support-email" className="mb-1 block text-sm font-medium">E-mail</label>
                        <input id="support-email" type="email" value={data.email} onChange={(event) => setData('email', event.target.value)} className="w-full rounded-md border-gray-300" required />
                        {errors.email && <p className="mt-1 text-sm text-red-600">{errors.email}</p>}
                    </div>
                    <div className="flex items-end">
                        <button disabled={processing} className="w-full rounded-md bg-gray-900 px-4 py-2 text-white disabled:opacity-50">
                            Créer et inviter
                        </button>
                    </div>
                </form>
                    ),
                }]} />

                <section className="overflow-hidden rounded-xl bg-white shadow-sm">
                    <div className="border-b px-5 py-4 font-semibold">Personnel de support</div>
                    <div className="divide-y">
                        {users.map((user) => (
                            <div key={user.id} className="flex flex-wrap items-center justify-between gap-3 px-5 py-4">
                                <div>
                                    <div className="font-medium text-gray-900">{user.name}</div>
                                    <div className="text-sm text-gray-500">{user.email}</div>
                                    <div className="mt-1 text-xs text-gray-500">
                                        {user.email_verified_at ? 'Compte activé' : 'Activation en attente'}
                                        {' · '}{user.account_is_active ? 'Actif' : 'Désactivé'}
                                    </div>
                                </div>
                                <div className="flex gap-3 text-sm">
                                    {!user.email_verified_at && (
                                        <button onClick={() => router.post(`/super-admin/support-users/${user.id}/resend-activation`)} className="text-blue-700 hover:underline">
                                            Renvoyer l’invitation
                                        </button>
                                    )}
                                    <button onClick={() => router.post(`/super-admin/support-users/${user.id}/toggle`)} className="text-gray-700 hover:underline">
                                        {user.account_is_active ? 'Désactiver' : 'Réactiver'}
                                    </button>
                                </div>
                            </div>
                        ))}
                        {users.length === 0 && <p className="px-5 py-8 text-center text-sm text-gray-500">Aucun compte Support.</p>}
                    </div>
                </section>
            </main>
        </ErpLayout>
    );
}
