import { useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { ArrowRight, CornerDownLeft, Search, X } from 'lucide-react';
import { ListSkeleton } from '@/Components/Skeleton';

export interface CommandAction {
    label: string;
    href: string;
    icon?: LucideIcon;
    group?: string;
}

interface SearchResult {
    group: string;
    label: string;
    link: string;
}

interface CommandPaletteProps {
    open: boolean;
    onClose: () => void;
    actions: CommandAction[];
}

interface PaletteItem {
    key: string;
    group: string;
    label: string;
    href: string;
    icon?: LucideIcon;
}

export default function CommandPalette({ open, onClose, actions }: CommandPaletteProps) {
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<SearchResult[]>([]);
    const [loading, setLoading] = useState(false);
    const [activeIndex, setActiveIndex] = useState(0);
    const inputRef = useRef<HTMLInputElement>(null);
    const listRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (open) {
            setQuery('');
            setResults([]);
            setActiveIndex(0);
            window.requestAnimationFrame(() => inputRef.current?.focus());
        }
    }, [open]);

    useEffect(() => {
        if (!open) return;
        const trimmed = query.trim();
        if (trimmed.length < 2) {
            setResults([]);
            setLoading(false);
            return;
        }

        const controller = new AbortController();
        setLoading(true);
        const timer = window.setTimeout(() => {
            fetch(route('search.json') + '?q=' + encodeURIComponent(trimmed), {
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            })
                .then((res) => (res.ok ? res.json() : []))
                .then((data) => {
                    setResults(Array.isArray(data) ? data : []);
                    setLoading(false);
                })
                .catch((error) => {
                    if (error?.name !== 'AbortError') {
                        setResults([]);
                        setLoading(false);
                    }
                });
        }, 180);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [query, open]);

    const items = useMemo<PaletteItem[]>(() => {
        const trimmed = query.trim().toLowerCase();
        const filteredActions = actions
            .filter((action) => !trimmed || action.label.toLowerCase().includes(trimmed))
            .slice(0, trimmed ? 6 : 8)
            .map((action, index) => ({
                key: `nav-${index}-${action.href}`,
                group: action.group || 'Navigation rapide',
                label: action.label,
                href: action.href,
                icon: action.icon,
            }));

        const remoteItems = results.map((result, index) => ({
            key: `res-${index}-${result.link}-${result.label}`,
            group: result.group,
            label: result.label,
            href: result.link,
        }));

        return [...remoteItems, ...filteredActions];
    }, [actions, query, results]);

    const grouped = useMemo(() => {
        const map = new Map<string, Array<{ item: PaletteItem; flatIndex: number }>>();
        items.forEach((item, flatIndex) => {
            const existing = map.get(item.group) ?? [];
            existing.push({ item, flatIndex });
            map.set(item.group, existing);
        });
        return Array.from(map.entries());
    }, [items]);

    useEffect(() => {
        setActiveIndex(0);
    }, [items.length, query]);

    useEffect(() => {
        if (!open) return;
        const activeEl = listRef.current?.querySelector<HTMLElement>(`[data-palette-index="${activeIndex}"]`);
        activeEl?.scrollIntoView({ block: 'nearest' });
    }, [activeIndex, open]);

    if (!open) return null;

    const navigate = (item: PaletteItem) => {
        onClose();
        router.visit(item.href);
    };

    const handleKeyDown = (event: React.KeyboardEvent<HTMLInputElement>) => {
        if (event.key === 'Escape') {
            event.preventDefault();
            onClose();
        } else if (event.key === 'ArrowDown') {
            event.preventDefault();
            setActiveIndex((prev) => (items.length ? (prev + 1) % items.length : 0));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setActiveIndex((prev) => (items.length ? (prev - 1 + items.length) % items.length : 0));
        } else if (event.key === 'Enter' && items[activeIndex]) {
            event.preventDefault();
            navigate(items[activeIndex]);
        }
    };

    return (
        <div
            className="fixed inset-0 z-[100] flex items-start justify-center bg-slate-950/50 px-4 pt-[12vh] backdrop-blur-[2px]"
            role="dialog"
            aria-modal="true"
            aria-label="Recherche rapide"
            onMouseDown={(event) => {
                if (event.target === event.currentTarget) onClose();
            }}
        >
            <div className="w-full max-w-xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl dark:border-gray-700 dark:bg-gray-800">
                <div className="flex items-center gap-3 border-b border-slate-200 px-4 py-3 dark:border-gray-700">
                    <Search aria-hidden="true" className="h-5 w-5 shrink-0 text-slate-400" />
                    <input
                        ref={inputRef}
                        type="text"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                        onKeyDown={handleKeyDown}
                        placeholder="Rechercher un compte, client, fournisseur, employé ou module..."
                        className="w-full border-0 bg-transparent p-0 text-sm text-slate-900 placeholder:text-slate-400 focus:ring-0 dark:text-gray-100 dark:placeholder:text-gray-500"
                    />
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Fermer la recherche rapide"
                        className="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-gray-700 dark:hover:text-gray-200"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>

                <div ref={listRef} className="max-h-[56vh] overflow-y-auto p-2">
                    {loading && <ListSkeleton items={3} />}

                    {!loading && items.length === 0 && (
                        <div className="px-4 py-8 text-center text-sm text-slate-500 dark:text-gray-400">
                            Aucun résultat pour « {query.trim()} ».
                        </div>
                    )}

                    {!loading && grouped.map(([group, entries]) => (
                        <div key={group} className="mb-2 last:mb-0">
                            <p className="px-3 py-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-gray-500">
                                {group}
                            </p>
                            <div className="space-y-0.5">
                                {entries.map(({ item, flatIndex }) => {
                                    const Icon = item.icon;
                                    const isActive = flatIndex === activeIndex;
                                    return (
                                        <button
                                            key={item.key}
                                            type="button"
                                            data-palette-index={flatIndex}
                                            onMouseEnter={() => setActiveIndex(flatIndex)}
                                            onClick={() => navigate(item)}
                                            className={`flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-left text-sm transition-colors ${
                                                isActive
                                                    ? 'bg-brand-navy text-white dark:bg-brand-gold dark:text-slate-950'
                                                    : 'text-slate-700 hover:bg-slate-100 dark:text-gray-200 dark:hover:bg-gray-700'
                                            }`}
                                        >
                                            <span className="flex min-w-0 items-center gap-2.5">
                                                {Icon ? (
                                                    <Icon className="h-4 w-4 shrink-0 opacity-80" />
                                                ) : (
                                                    <ArrowRight className="h-4 w-4 shrink-0 opacity-70" />
                                                )}
                                                <span className="truncate">{item.label}</span>
                                            </span>
                                            {isActive && <CornerDownLeft className="h-3.5 w-3.5 shrink-0 opacity-80" />}
                                        </button>
                                    );
                                })}
                            </div>
                        </div>
                    ))}
                </div>

                <div className="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 bg-slate-50 px-4 py-2 text-[11px] text-slate-500 dark:border-gray-700 dark:bg-gray-900/50 dark:text-gray-400">
                    <div className="flex items-center gap-3">
                        <span><kbd className="rounded border border-slate-300 bg-white px-1 py-0.5 font-mono dark:border-gray-600 dark:bg-gray-800">↑↓</kbd> naviguer</span>
                        <span><kbd className="rounded border border-slate-300 bg-white px-1 py-0.5 font-mono dark:border-gray-600 dark:bg-gray-800">Entrée</kbd> ouvrir</span>
                        <span><kbd className="rounded border border-slate-300 bg-white px-1 py-0.5 font-mono dark:border-gray-600 dark:bg-gray-800">Échap</kbd> fermer</span>
                    </div>
                    <button
                        type="button"
                        onClick={() => {
                            onClose();
                            router.visit(route('search'));
                        }}
                        className="font-medium text-brand-navy hover:underline dark:text-brand-gold"
                    >
                        Recherche avancée
                    </button>
                </div>
            </div>
        </div>
    );
}
