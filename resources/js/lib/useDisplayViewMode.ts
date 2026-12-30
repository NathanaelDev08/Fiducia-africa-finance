import { useEffect, useState } from 'react';
import { usePage } from '@inertiajs/react';
import type { ViewMode } from '@/Components/ViewSwitcher';

export type DisplayMode = 'dashboard' | 'launcher';

export function useDisplayMode(): DisplayMode {
    const page = usePage();
    const { homeView } = page.props as { homeView?: DisplayMode };
    return homeView === 'launcher' ? 'launcher' : 'dashboard';
}

export function useDisplayViewMode(modes: ViewMode[] = ['list', 'kanban']): [ViewMode, (mode: ViewMode) => void] {
    const displayMode = useDisplayMode();
    const preferred: ViewMode = displayMode === 'launcher'
        ? (modes.includes('kanban') ? 'kanban' : modes[0])
        : (modes.includes('list') ? 'list' : modes[0]);

    const [view, setView] = useState<ViewMode>(preferred);

    useEffect(() => {
        setView((current) => {
            if (displayMode === 'launcher') {
                if (current === 'calendar' && modes.includes('calendar')) {
                    return current;
                }
                return modes.includes('kanban') ? 'kanban' : current;
            }
            if (current === 'calendar' && modes.includes('calendar')) {
                return current;
            }
            return modes.includes('list') ? 'list' : current;
        });
    }, [displayMode, modes.join('|')]);

    return [view, setView];
}
