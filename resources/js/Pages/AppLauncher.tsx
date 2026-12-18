import { useEffect, useRef, useState } from 'react';
import ErpLayout from '@/Layouts/ErpLayout';
import { Head, Link, usePage } from '@inertiajs/react';
import {
    Banknote,
    BarChart3,
    Boxes,
    Calculator,
    FileText,
    Landmark,
    LayoutDashboard,
    Package,
    Search,
    Settings,
    ShoppingBag,
    ShoppingCart,
    Star,
    Users,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { PageProps } from '@/types';

type CategoryKey = 'overview' | 'finance' | 'operations' | 'people' | 'administration';
type LauncherFilter = 'all' | 'favorites' | 'recent' | CategoryKey;

type AppItem = {
    code: string;
    name: string;
    description: string;
    href: string;
    icon: string;
    color: string;
    category: CategoryKey;
};

type AppLauncherProps = PageProps & {
    company: { id: number; name: string } | null;
    currentCompany?: { id: number; name: string } | null;
    apps: AppItem[];
};

const icons: Record<string, LucideIcon> = {
    LayoutDashboard,
    Calculator,
    Users,
    Wallet,
    Landmark,
    BarChart3,
    ShoppingCart,
    ShoppingBag,
    Boxes,
    Package,
    Banknote,
    FileText,
    Settings,
};

const colors: Record<string, { tile: string; icon: string }> = {
    blue: { tile: 'bg-blue-50', icon: 'text-blue-600' },
    teal: { tile: 'bg-teal-50', icon: 'text-teal-600' },
    violet: { tile: 'bg-violet-50', icon: 'text-violet-600' },
    rose: { tile: 'bg-rose-50', icon: 'text-rose-600' },
    amber: { tile: 'bg-amber-50', icon: 'text-amber-600' },
    indigo: { tile: 'bg-indigo-50', icon: 'text-indigo-600' },
    orange: { tile: 'bg-orange-50', icon: 'text-orange-600' },
    cyan: { tile: 'bg-cyan-50', icon: 'text-cyan-600' },
    fuchsia: { tile: 'bg-fuchsia-50', icon: 'text-fuchsia-600' },
    purple: { tile: 'bg-purple-50', icon: 'text-purple-600' },
    emerald: { tile: 'bg-emerald-50', icon: 'text-emerald-600' },
    sky: { tile: 'bg-sky-50', icon: 'text-sky-600' },
    slate: { tile: 'bg-slate-100', icon: 'text-slate-600' },
};

const categoryOrder: CategoryKey[] = ['overview', 'finance', 'operations', 'people', 'administration'];

const categoryLabels: Record<CategoryKey, string> = {
    overview: 'Pilotage',
    finance: 'Finance & gestion',
    operations: 'Opérations',
    people: 'Ressources humaines',
    administration: 'Administration',
};

function readStoredCodes(key: string): string[] {
    const stored = window.localStorage.getItem(key);
    if (!stored) return [];

    const parsed: unknown = JSON.parse(stored);
    return Array.isArray(parsed)
        ? parsed.filter((code): code is string => typeof code === 'string')
        : [];
}

export default function AppLauncher() {
    const { company, currentCompany, apps, auth } = usePage<AppLauncherProps>().props;
    const [search, setSearch] = useState('');
    const [activeFilter, setActiveFilter] = useState<LauncherFilter>('all');
    const [favorites, setFavorites] = useState<string[]>([]);
    const [recentApps, setRecentApps] = useState<string[]>([]);
    const [storageWarning, setStorageWarning] = useState(false);
    const searchRef = useRef<HTMLInputElement>(null);
    const storageKey = `fiducia-launcher:${auth.user.id}:${company?.id ?? 'none'}`;

    useEffect(() => {
        setFavorites([]);
        setRecentApps([]);

        try {
            setFavorites(readStoredCodes(`${storageKey}:favorites`));
            setRecentApps(readStoredCodes(`${storageKey}:recent`));
            setStorageWarning(false);
        } catch (error) {
            if (error instanceof DOMException || error instanceof SyntaxError) {
                setStorageWarning(true);
                return;
            }
            throw error;
        }
    }, [storageKey]);

    useEffect(() => {
        const handleShortcut = (event: KeyboardEvent) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLocaleLowerCase() === 'k') {
                event.preventDefault();
                searchRef.current?.focus();
            }
        };

        window.addEventListener('keydown', handleShortcut);
        return () => window.removeEventListener('keydown', handleShortcut);
    }, []);

    const persistCodes = (kind: 'favorites' | 'recent', codes: string[]) => {
        try {
            window.localStorage.setItem(`${storageKey}:${kind}`, JSON.stringify(codes));
            setStorageWarning(false);
        } catch (error) {
            if (error instanceof DOMException) {
                setStorageWarning(true);
                return;
            }
            throw error;
        }
    };

    const toggleFavorite = (code: string) => {
        const nextFavorites = favorites.includes(code)
            ? favorites.filter((favorite) => favorite !== code)
            : [...favorites, code];

        setFavorites(nextFavorites);
        persistCodes('favorites', nextFavorites);
    };

    const recordRecent = (code: string) => {
        const nextRecent = [code, ...recentApps.filter((recent) => recent !== code)].slice(0, 5);

        setRecentApps(nextRecent);
        persistCodes('recent', nextRecent);
    };

    const searchTerm = search.trim().toLocaleLowerCase('fr');
    const visibleApps = apps.filter((app) => {
        if (activeFilter === 'favorites' && !favorites.includes(app.code)) return false;
        if (activeFilter === 'recent' && !recentApps.includes(app.code)) return false;
        if (
            activeFilter !== 'all'
            && activeFilter !== 'favorites'
            && activeFilter !== 'recent'
            && app.category !== activeFilter
        ) return false;

        return !searchTerm
            || `${app.name} ${app.description}`.toLocaleLowerCase('fr').includes(searchTerm);
    });

    const categoryFilters = categoryOrder
        .filter((category) => apps.some((app) => app.category === category))
        .map((category) => ({ value: category, label: categoryLabels[category] }));
    const filters: Array<{ value: LauncherFilter; label: string; count?: number }> = [
        { value: 'all', label: 'Tous' },
        { value: 'favorites', label: 'Favoris', count: apps.filter((app) => favorites.includes(app.code)).length },
        { value: 'recent', label: 'Récents', count: apps.filter((app) => recentApps.includes(app.code)).length },
        ...categoryFilters,
    ];
    const filteredSections = activeFilter === 'all'
        ? [{ key: 'all', title: '', apps: visibleApps }]
        : [{
            key: activeFilter,
            title: filters.find((filter) => filter.value === activeFilter)?.label ?? 'Applications',
            apps: visibleApps,
        }];

    return (
        <ErpLayout>
            <Head title="Applications" />
            <section className="mx-auto max-w-[92rem]">
                <header className="mb-4 flex flex-wrap items-end justify-between gap-3 border-b border-slate-200 pb-4">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-[0.14em] text-slate-400">
                            Applications
                        </p>
                        <h1 className="mt-1 text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">
                            {company?.name || currentCompany?.name || 'FIDUCIA AFRICA'}
                        </h1>
                    </div>
                    <label className="relative w-full sm:w-72">
                        <Search aria-hidden="true" className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input
                            ref={searchRef}
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Rechercher un module..."
                            aria-label="Rechercher un module"
                            className="w-full rounded-md border border-slate-300 bg-white py-2 pl-10 pr-12 text-sm text-slate-800 shadow-sm outline-none transition placeholder:text-slate-400 focus:border-brand-navy focus:ring-2 focus:ring-brand-navy/15"
                        />
                        <kbd className="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 rounded border border-slate-200 bg-slate-50 px-1.5 py-0.5 text-[10px] font-semibold text-slate-400">
                            Ctrl K
                        </kbd>
                    </label>
                </header>

                <nav aria-label="Filtrer les applications" className="-mx-1 mb-5 flex gap-1 overflow-x-auto px-1 pb-1">
                        {filters.map((filter) => (
                            <button
                                key={filter.value}
                                type="button"
                                aria-pressed={activeFilter === filter.value}
                                onClick={() => setActiveFilter(filter.value)}
                                className={`inline-flex shrink-0 items-center gap-1.5 border-b-2 px-3 py-2 text-sm font-medium transition-colors ${
                                    activeFilter === filter.value
                                        ? 'border-brand-navy text-brand-navy'
                                        : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-800'
                                }`}
                            >
                                {filter.label}
                                {filter.count !== undefined && (
                                    <span className="text-xs text-slate-400">
                                        {filter.count}
                                    </span>
                                )}
                            </button>
                        ))}
                    </nav>

                {storageWarning && (
                    <p role="status" className="mb-4 text-center text-xs text-amber-700">
                        Les favoris et modules récents ne peuvent pas être enregistrés dans ce navigateur.
                    </p>
                )}

                {filteredSections.length > 0 ? filteredSections.map((section) => (
                    <section key={section.key} aria-labelledby={section.title ? `launcher-group-${section.key}` : undefined} className="mb-6 last:mb-0">
                        {section.title && (
                            <h2 id={`launcher-group-${section.key}`} className="mb-3 text-sm font-semibold text-slate-700">
                                {section.title}
                            </h2>
                        )}
                        <ul className="grid grid-cols-2 gap-x-3 gap-y-5 sm:grid-cols-3 sm:gap-x-5 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 2xl:grid-cols-8">
                            {section.apps.map((app) => {
                                const Icon = icons[app.icon] ?? LayoutDashboard;
                                const color = colors[app.color] ?? colors.slate;
                                const isFavorite = favorites.includes(app.code);

                                return (
                                    <li key={app.code} className="min-w-0">
                                        <article className="group relative mx-auto flex w-full max-w-40 flex-col items-center text-center">
                                            <button
                                                type="button"
                                                aria-label={isFavorite ? `Retirer ${app.name} des favoris` : `Ajouter ${app.name} aux favoris`}
                                                aria-pressed={isFavorite}
                                                title={isFavorite ? 'Retirer des favoris' : 'Ajouter aux favoris'}
                                                onClick={() => toggleFavorite(app.code)}
                                                className="absolute right-2 top-2 z-10 inline-flex h-7 w-7 items-center justify-center rounded-full border border-white/80 bg-white/90 text-slate-400 opacity-100 shadow-sm transition hover:text-amber-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy/30 sm:opacity-0 sm:group-hover:opacity-100"
                                            >
                                                <Star aria-hidden="true" className={`h-4 w-4 ${isFavorite ? 'fill-amber-400 text-amber-500' : ''}`} />
                                            </button>
                                            <Link
                                                href={app.href}
                                                onClick={() => recordRecent(app.code)}
                                                className="flex w-full flex-col items-center rounded-lg px-2 py-3 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy focus-visible:ring-offset-2"
                                            >
                                                <span className={`flex h-20 w-20 shrink-0 items-center justify-center rounded-md ${color.tile} shadow-sm ring-1 ring-slate-900/5 transition-transform duration-150 group-hover:-translate-y-1 group-hover:shadow-md sm:h-24 sm:w-24`}>
                                                    <Icon aria-hidden="true" className={`h-10 w-10 sm:h-12 sm:w-12 ${color.icon}`} strokeWidth={1.65} />
                                                </span>
                                                <span className="mt-2 max-w-full text-xs font-semibold leading-4 text-slate-800 group-hover:text-brand-navy sm:text-sm">
                                                    {app.name}
                                                </span>
                                            </Link>
                                        </article>
                                    </li>
                                );
                            })}
                        </ul>
                    </section>
                )) : (
                    <p className="rounded-xl border border-dashed border-slate-300 bg-white/70 px-4 py-10 text-center text-sm text-slate-500">
                        {searchTerm
                            ? 'Aucun module ne correspond à cette recherche.'
                            : activeFilter === 'favorites'
                                ? 'Ajoutez des modules aux favoris avec l’étoile sur chaque tuile.'
                                : activeFilter === 'recent'
                                    ? 'Les modules ouverts apparaîtront ici.'
                                    : 'Aucun module dans cette catégorie.'}
                    </p>
                )}
            </section>
        </ErpLayout>
    );
}
