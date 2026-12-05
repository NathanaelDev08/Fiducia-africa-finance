import ErpLayout from '@/Layouts/ErpLayout';
import { Head } from '@inertiajs/react';

interface AuditEntry {
    id: number;
    description: string;
    log_name: string | null;
    causer: string;
    subject_type: string | null;
    created_at: string | null;
}

export default function Audit({ activities }: { activities: AuditEntry[] }) {
    return (
        <ErpLayout>
            <Head title="Historique d'audit" />
            <div className="py-6">
                <div className="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
                    <div className="mb-6">
                        <h1 className="text-2xl font-bold text-gray-900 dark:text-gray-100">Historique d'audit</h1>
                        <p className="mt-1 text-sm text-gray-500">Dernières actions enregistrées pour les utilisateurs de l'entreprise.</p>
                    </div>
                    <div className="overflow-x-auto rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                        <table className="w-full text-sm">
                            <thead className="border-b bg-gray-50 dark:bg-gray-700">
                                <tr>
                                    <th className="p-3 text-left text-xs font-semibold uppercase text-gray-600">Date</th>
                                    <th className="p-3 text-left text-xs font-semibold uppercase text-gray-600">Utilisateur</th>
                                    <th className="p-3 text-left text-xs font-semibold uppercase text-gray-600">Action</th>
                                    <th className="p-3 text-left text-xs font-semibold uppercase text-gray-600">Objet</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100 dark:divide-gray-700">
                                {activities.length === 0 ? (
                                    <tr><td colSpan={4} className="p-8 text-center text-gray-500">Aucune action enregistrée.</td></tr>
                                ) : activities.map((entry) => (
                                    <tr key={entry.id} className="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                        <td className="whitespace-nowrap p-3 text-xs text-gray-600">{entry.created_at ? new Date(entry.created_at).toLocaleString('fr-FR') : '—'}</td>
                                        <td className="p-3 font-medium">{entry.causer}</td>
                                        <td className="p-3">{entry.description}</td>
                                        <td className="p-3 text-xs text-gray-500">{entry.subject_type || entry.log_name || '—'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </ErpLayout>
    );
}
