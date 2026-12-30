import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, router } from '@inertiajs/react';
import { decodePaginationLabel } from '@/lib/decodePaginationLabel';

interface FeedbackItem {
    id: number;
    category: string;
    rating: number | null;
    message: string;
    page_url: string | null;
    status: string;
    created_at: string;
    user: { id: number; name: string; email: string } | null;
    company: { id: number; name: string } | null;
}

interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

interface Props {
    feedback: {
        data: FeedbackItem[];
        links: PaginationLink[];
        from: number | null;
        to: number | null;
        total: number;
    };
    status: string;
    counts: { all: number; new: number; read: number; archived: number };
}

const CATEGORY_LABELS: Record<string, string> = {
    bug: 'Problème',
    suggestion: 'Suggestion',
    autre: 'Autre',
};

const STATUS_LABELS: Record<string, string> = {
    new: 'Nouveau',
    read: 'Lu',
    archived: 'Archivé',
};

const STATUS_STYLES: Record<string, string> = {
    new: 'bg-blue-100 text-blue-800',
    read: 'bg-amber-100 text-amber-800',
    archived: 'bg-gray-200 text-gray-700',
};

const FILTERS = [
    { key: 'all', label: 'Tous' },
    { key: 'new', label: 'Nouveaux' },
    { key: 'read', label: 'Lus' },
    { key: 'archived', label: 'Archivés' },
] as const;

export default function Index({ feedback, status, counts }: Props) {
    const updateStatus = (id: number, nextStatus: string) => {
        router.post(`/super-admin/feedback/${id}/status`, { status: nextStatus }, { preserveScroll: true });
    };

    return (
        <ErpLayout>
            <Head title="Avis des testeurs" />
            <div className="mx-auto max-w-5xl px-6 py-8">
                <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 className="text-2xl font-bold">Avis des testeurs</h1>
                        <p className="text-sm text-gray-500">
                            {feedback.total} avis affiché{feedback.total > 1 ? 's' : ''} pour ce filtre.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {FILTERS.map((filter) => (
                            <Link
                                key={filter.key}
                                href={filter.key === 'all' ? '/super-admin/feedback' : `/super-admin/feedback?status=${filter.key}`}
                                className={`rounded px-3 py-2 text-sm font-medium ${
                                    status === filter.key
                                        ? 'bg-gray-900 text-white'
                                        : 'bg-white text-gray-700 hover:bg-gray-100'
                                }`}
                            >
                                {filter.label} ({counts[filter.key]})
                            </Link>
                        ))}
                    </div>
                </div>

                {feedback.data.length === 0 && (
                    <div className="rounded-lg bg-white p-8 text-center text-gray-500 shadow">
                        Aucun avis pour ce filtre.
                    </div>
                )}

                <div className="space-y-4">
                    {feedback.data.map((item) => (
                        <article key={item.id} className="rounded-lg bg-white p-5 shadow">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="rounded bg-gray-100 px-2 py-1 text-xs font-medium text-gray-700">
                                    {CATEGORY_LABELS[item.category] ?? item.category}
                                </span>
                                <span className={`rounded px-2 py-1 text-xs font-medium ${STATUS_STYLES[item.status] ?? 'bg-gray-100 text-gray-700'}`}>
                                    {STATUS_LABELS[item.status] ?? item.status}
                                </span>
                                {item.rating !== null && (
                                    <span className="text-xs text-gray-500">Note : {item.rating}/5</span>
                                )}
                                <span className="ml-auto text-xs text-gray-500">
                                    {new Date(item.created_at).toLocaleString('fr-FR')}
                                </span>
                            </div>

                            <p className="mt-3 whitespace-pre-line text-gray-800">{item.message}</p>

                            <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500">
                                <span>{item.user?.name ?? 'Utilisateur supprimé'}{item.user ? ` (${item.user.email})` : ''}</span>
                                <span>{item.company?.name ?? 'Sans entreprise'}</span>
                                {item.page_url && <span>Page : {item.page_url}</span>}
                            </div>

                            <div className="mt-4 flex gap-2 border-t pt-3">
                                {item.status !== 'read' && (
                                    <button
                                        type="button"
                                        onClick={() => updateStatus(item.id, 'read')}
                                        className="rounded bg-amber-600 px-3 py-1.5 text-sm text-white hover:bg-amber-700"
                                    >
                                        Marquer lu
                                    </button>
                                )}
                                {item.status !== 'archived' && (
                                    <button
                                        type="button"
                                        onClick={() => updateStatus(item.id, 'archived')}
                                        className="rounded border px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50"
                                    >
                                        Archiver
                                    </button>
                                )}
                            </div>
                        </article>
                    ))}
                </div>

                {feedback.links.length > 3 && (
                    <nav className="mt-6 flex flex-wrap justify-center gap-1" aria-label="Pagination">
                        {feedback.links.map((link, index) =>
                            link.url ? (
                                <Link
                                    key={index}
                                    href={link.url}
                                    className={`rounded border px-3 py-1.5 text-sm ${
                                        link.active ? 'bg-gray-900 text-white' : 'bg-white text-gray-700 hover:bg-gray-50'
                                    }`}
                                >
                                    {decodePaginationLabel(link.label)}
                                </Link>
                            ) : (
                                <span
                                    key={index}
                                    className="rounded border px-3 py-1.5 text-sm text-gray-400"
                                >
                                    {decodePaginationLabel(link.label)}
                                </span>
                            )
                        )}
                    </nav>
                )}
            </div>
        </ErpLayout>
    );
}
