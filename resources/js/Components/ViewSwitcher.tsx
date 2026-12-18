import { useEffect, useId, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { LayoutList, LayoutGrid, Calendar } from 'lucide-react';
import { useTranslation } from '@/lib/i18n';

export type ViewMode = 'list' | 'kanban' | 'calendar';

interface Props {
    value: ViewMode;
    onChange: (mode: ViewMode) => void;
    modes?: ViewMode[];
}

const ICONS: Record<ViewMode, any> = { list: LayoutList, kanban: LayoutGrid, calendar: Calendar };
const LABELS: Record<ViewMode, string> = { list: 'Liste', kanban: 'Kanban', calendar: 'Calendrier' };

export default function ViewSwitcher({ value, onChange, modes = ['list', 'kanban'] }: Props) {
    const { t } = useTranslation();
    const instanceId = useId();
    const initializedKey = useRef<string | null>(null);
    const [persistenceWarning, setPersistenceWarning] = useState(false);
    const page = usePage();
    const props = page.props as {
        auth?: { user?: { id?: number } };
        currentCompany?: { id?: number };
    };
    const storageKey = [
        'fiducia:view',
        props.auth?.user?.id ?? 'guest',
        props.currentCompany?.id ?? 'default',
        page.url.split('?')[0],
        instanceId,
    ].join(':');

    useEffect(() => {
        if (initializedKey.current !== storageKey) {
            initializedKey.current = storageKey;
            try {
                const saved = window.localStorage.getItem(storageKey);
                if (saved && modes.includes(saved as ViewMode) && saved !== value) {
                    onChange(saved as ViewMode);
                    return;
                }
            } catch {
                setPersistenceWarning(true);
                return;
            }
        }

        try {
            window.localStorage.setItem(storageKey, value);
            setPersistenceWarning(false);
        } catch {
            setPersistenceWarning(true);
        }
    }, [modes, onChange, storageKey, value]);

    return (
        <>
            <div className="inline-flex overflow-hidden rounded-lg border border-gray-300 dark:border-gray-600">
                {modes.map((m) => {
                    const Icon = ICONS[m];
                    return (
                        <button
                            key={m}
                            type="button"
                            title={t(LABELS[m])}
                            aria-pressed={value === m}
                            onClick={() => onChange(m)}
                            className={`flex items-center gap-1.5 px-3 py-2 text-sm font-medium transition ${
                                value === m
                                    ? 'bg-brand-navy text-white'
                                    : 'bg-white text-gray-600 hover:bg-gray-50 dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600'
                            }`}
                        >
                            <Icon className="h-4 w-4" />
                            <span className="hidden sm:inline">{t(LABELS[m])}</span>
                        </button>
                    );
                })}
            </div>
            {persistenceWarning && (
                <span className="sr-only" role="status">
                    {t('Le mode de vue ne peut pas être enregistré dans ce navigateur.')}
                </span>
            )}
        </>
    );
}
