import { useEffect } from 'react';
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
const LABELS: Record<ViewMode, string> = { list: 'Liste', kanban: 'Grille', calendar: 'Calendrier' };

export default function ViewSwitcher({ value, onChange, modes = ['list', 'kanban'] }: Props) {
    const { t } = useTranslation();
    const page = usePage();
    const { homeView } = page.props as { homeView?: 'dashboard' | 'launcher' };
    const isGridMode = homeView === 'launcher';

    // N'expose que le mode correspondant au mode d'affichage global sélectionné
    // (et conserve le calendrier si la page le prend en charge).
    const allowedModes: ViewMode[] = isGridMode
        ? modes.filter((m) => m !== 'list')
        : modes.filter((m) => m !== 'kanban');

    const effectiveModes: ViewMode[] = allowedModes.length > 0 ? allowedModes : modes;

    useEffect(() => {
        if (!effectiveModes.includes(value)) {
            onChange(effectiveModes[0]);
        }
    }, [effectiveModes.join('|'), onChange, value]);

    // Si un seul mode est actif (cas standard Liste ou Grille), ne pas afficher
    // le sélecteur du mode non sélectionné.
    if (effectiveModes.length <= 1) {
        return null;
    }

    return (
        <div className="inline-flex overflow-hidden rounded-lg border border-gray-300 dark:border-gray-600">
            {effectiveModes.map((m) => {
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
    );
}
