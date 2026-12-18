import { router } from '@inertiajs/react';
import { useCallback, useEffect, useState } from 'react';
import { formatLocale, useTranslation } from '@/lib/i18n';

type EntityType = 'employee' | 'client' | 'supplier';
interface Activity { id: number; body: string; author: string; created_at: string; }

interface Props {
    entityType: EntityType;
    recordId: number;
    recordLabel: string;
}

export default function RecordActivityPanel({ entityType, recordId, recordLabel }: Props) {
    const { locale, t } = useTranslation();
    const [activities, setActivities] = useState<Activity[]>([]);
    const [canCreate, setCanCreate] = useState(false);
    const [body, setBody] = useState('');
    const [error, setError] = useState('');
    const [loading, setLoading] = useState(true);
    const [submitting, setSubmitting] = useState(false);

    const loadActivities = useCallback(async (signal?: AbortSignal) => {
        setLoading(true);
        setError('');
        try {
            const response = await fetch(route('record-activities.index', { entityType, recordId }), {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal,
            });
            if (!response.ok) throw new Error(t('Impossible de charger le fil d’activité.'));
            const result: { activities: Activity[]; can_create: boolean } = await response.json();
            setActivities(result.activities);
            setCanCreate(result.can_create);
        } catch (requestError) {
            if (requestError instanceof DOMException && requestError.name === 'AbortError') return;
            setError(requestError instanceof Error ? requestError.message : t('Une erreur est survenue.'));
        } finally {
            if (!signal?.aborted) setLoading(false);
        }
    }, [entityType, recordId, t]);

    useEffect(() => {
        const controller = new AbortController();
        void loadActivities(controller.signal);
        return () => controller.abort();
    }, [loadActivities]);

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        setSubmitting(true);
        setError('');
        router.post(route('record-activities.store', { entityType, recordId }), { body }, {
            preserveScroll: true,
            onSuccess: () => {
                setBody('');
                void loadActivities();
            },
            onError: (errors) => setError(errors.body ?? t('Impossible d’ajouter cette note.')),
            onFinish: () => setSubmitting(false),
        });
    };

    return (
        <section className="rounded-lg bg-white p-6 shadow-sm" aria-label={`${t('Fil d’activité de')} ${recordLabel}`}>
            <h2 className="mb-4 text-lg font-bold text-gray-800">{t('Fil d’activité')}</h2>
            {canCreate && <form onSubmit={submit} className="space-y-3">
                <label htmlFor={`activity-${entityType}-${recordId}`} className="sr-only">{t('Ajouter une note à')} {recordLabel}</label>
                <textarea
                    id={`activity-${entityType}-${recordId}`}
                    value={body}
                    onChange={(event) => setBody(event.target.value)}
                    rows={3}
                    maxLength={5000}
                    placeholder={t('Ajouter une note à ce dossier…')}
                    className="w-full rounded-md border border-gray-300 p-3 text-sm focus:border-indigo-500 focus:ring-indigo-500"
                    aria-invalid={Boolean(error)}
                />
                {error && <p className="text-sm text-red-600" role="alert">{error}</p>}
                <button
                    type="submit"
                    disabled={submitting || !body.trim()}
                    className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-700 disabled:opacity-50"
                >
                    {submitting ? t('Ajout…') : t('Ajouter une note')}
                </button>
            </form>}
            {!loading && !canCreate && <p className="text-sm text-gray-500">{t('Vous pouvez consulter les notes, mais vous n’avez pas le droit d’en ajouter.')}</p>}

            <div className="mt-6 space-y-4">
                {loading ? <p className="text-sm text-gray-500">{t('Chargement…')}</p> : activities.length === 0 ? (
                    <p className="text-sm text-gray-500">{t('Aucune activité pour le moment.')}</p>
                ) : activities.map((activity) => (
                    <article key={activity.id} className="border-l-2 border-indigo-200 pl-4">
                        <p className="whitespace-pre-wrap text-sm text-gray-800">{activity.body}</p>
                        <p className="mt-1 text-xs text-gray-500">
                            {activity.author} · {new Date(activity.created_at).toLocaleString(formatLocale(locale))}
                        </p>
                    </article>
                ))}
            </div>
        </section>
    );
}
