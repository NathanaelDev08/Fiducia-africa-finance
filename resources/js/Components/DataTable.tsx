import { ReactNode, useEffect, useMemo, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { ChevronDown, ChevronLeft, ChevronRight, ChevronUp, ChevronsLeft, ChevronsRight, Search } from 'lucide-react';
import { useTranslation } from '@/lib/i18n';

export interface Column<T = any> {
    key: string;
    label: string;
    sortable?: boolean;
    align?: 'left' | 'right' | 'center';
    render?: (row: T) => ReactNode;
    className?: string;
}

interface Props<T = any> {
    columns: Column<T>[];
    data: T[];
    title?: string;
    searchPlaceholder?: string;
    emptyMessage?: string;
    initialPerPage?: number;
    defaultSort?: { key: string; dir: 'asc' | 'desc' };
    initialSearch?: string;
    rowKey?: (row: T) => string | number;
    viewScope?: string;
    toolbar?: ReactNode;
    searchable?: boolean;
    bulkActions?: { label: string; onClick: (rows: T[]) => void }[];
}

interface SavedView {
    name: string;
    search: string;
    sortKey: string | null;
    sortDir: 'asc' | 'desc';
    perPage: number;
}

const getVal = (row: any, key: string): any =>
    key.split('.').reduce((acc, part) => (acc == null ? acc : acc[part]), row);

export function DataTable<T = any>({
    columns, data, title, searchPlaceholder = 'Rechercher…', emptyMessage = 'Aucune donnée trouvée',
    initialPerPage = 10, defaultSort, initialSearch = '', rowKey, viewScope, toolbar, searchable = true, bulkActions = [],
}: Props<T>) {
    const { t } = useTranslation();
    const pageProps = usePage().props as {
        auth?: { user?: { id?: number } };
        currentCompany?: { id?: number };
    };
    const pageUrl = usePage().url.split('?')[0];
    const storageKey = `fiducia:table-views:${pageProps.auth?.user?.id ?? 'guest'}:${pageProps.currentCompany?.id ?? 'default'}:${pageUrl}${viewScope ? `:${viewScope}` : ''}`;
    const [search, setSearch] = useState(initialSearch);
    const [sortKey, setSortKey] = useState<string | null>(defaultSort?.key ?? null);
    const [sortDir, setSortDir] = useState<'asc' | 'desc'>(defaultSort?.dir ?? 'asc');
    const [page, setPage] = useState(1);
    const [perPage, setPerPage] = useState(initialPerPage);
    const [savedViews, setSavedViews] = useState<SavedView[]>([]);
    const [savedViewsLoaded, setSavedViewsLoaded] = useState(false);
    const [viewName, setViewName] = useState('');
    const [selectedView, setSelectedView] = useState('');
    const [storageError, setStorageError] = useState(false);
    const [selectedIds, setSelectedIds] = useState<Set<string>>(new Set());

    useEffect(() => {
        try {
            const stored = window.localStorage.getItem(storageKey);
            if (stored) {
                const parsed: unknown = JSON.parse(stored);
                if (!Array.isArray(parsed) || parsed.some((view) =>
                    !view || typeof view.name !== 'string' || typeof view.search !== 'string'
                    || (view.sortKey !== null && typeof view.sortKey !== 'string')
                    || !['asc', 'desc'].includes(view.sortDir)
                    || ![10, 25, 50, 100].includes(view.perPage)
                )) {
                    throw new Error('Invalid saved table view data');
                }
                setSavedViews(parsed);
            }
        } catch {
            setStorageError(true);
        } finally {
            setSavedViewsLoaded(true);
        }
    }, [storageKey]);

    useEffect(() => {
        if (!savedViewsLoaded) return;
        try {
            window.localStorage.setItem(storageKey, JSON.stringify(savedViews));
            setStorageError(false);
        } catch {
            setStorageError(true);
        }
    }, [savedViews, savedViewsLoaded, storageKey]);

    const searchKeys = useMemo(() => columns.map((c) => c.key), [columns]);

    // ── Recherche instantanée sur toutes les colonnes ──
    const filtered = useMemo(() => {
        const q = search.trim().toLowerCase();
        if (!q) return data;
        return data.filter((row) =>
            searchKeys.some((k) => {
                const v = getVal(row, k);
                return v != null && String(v).toLowerCase().includes(q);
            })
        );
    }, [data, search, searchKeys]);

    // ── Tri par colonne (numérique ou alphabétique) ──
    const sorted = useMemo(() => {
        if (!sortKey) return filtered;
        const arr = [...filtered];
        arr.sort((a, b) => {
            const va = getVal(a, sortKey);
            const vb = getVal(b, sortKey);
            if (va == null && vb == null) return 0;
            if (va == null) return 1;
            if (vb == null) return -1;
            if (typeof va === 'number' && typeof vb === 'number') return sortDir === 'asc' ? va - vb : vb - va;
            const sa = String(va).toLowerCase();
            const sb = String(vb).toLowerCase();
            return sortDir === 'asc' ? sa.localeCompare(sb) : sb.localeCompare(sa);
        });
        return arr;
    }, [filtered, sortKey, sortDir]);

    const totalPages = Math.max(1, Math.ceil(sorted.length / perPage));

    useEffect(() => { setPage(1); }, [search, perPage, data.length]);
    useEffect(() => { if (page > totalPages) setPage(totalPages); }, [page, totalPages]);

    const paged = useMemo(() => sorted.slice((page - 1) * perPage, page * perPage), [sorted, page, perPage]);
    const rowIdentity = (row: T) => String(rowKey ? rowKey(row) : data.indexOf(row));
    const currentPageIds = paged.map(rowIdentity);
    const selectedRows = data.filter((row) => selectedIds.has(rowIdentity(row)));
    const allPageSelected = currentPageIds.length > 0 && currentPageIds.every((id) => selectedIds.has(id));
    const dataSignature = data.map(rowIdentity).join('|');

    useEffect(() => {
        setSelectedIds(new Set());
    }, [dataSignature]);

    const from = sorted.length === 0 ? 0 : (page - 1) * perPage + 1;
    const to = Math.min(page * perPage, sorted.length);

    const toggleSort = (key: string) => {
        setSelectedView('');
        if (sortKey === key) setSortDir((d) => (d === 'asc' ? 'desc' : 'asc'));
        else { setSortKey(key); setSortDir('asc'); }
    };

    const saveView = () => {
        const name = viewName.trim();
        if (!name) return;

        const nextView = { name, search, sortKey, sortDir, perPage };
        setSavedViews((current) => [
            ...current.filter((view) => view.name.toLocaleLowerCase() !== name.toLocaleLowerCase()),
            nextView,
        ].slice(-20));
        setSelectedView(name);
        setViewName('');
    };

    const applySavedView = (name: string) => {
        setSelectedView(name);
        const view = savedViews.find((saved) => saved.name === name);
        if (!view) return;
        setSearch(view.search);
        setSortKey(view.sortKey);
        setSortDir(view.sortDir);
        setPerPage(view.perPage);
    };

    const togglePageSelection = (checked: boolean) => {
        setSelectedIds((current) => {
            const next = new Set(current);
            currentPageIds.forEach((id) => checked ? next.add(id) : next.delete(id));
            return next;
        });
    };

    const pageNumbers = useMemo(() => {
        const win: number[] = [];
        const start = Math.max(1, Math.min(page - 2, totalPages - 4));
        const end = Math.min(totalPages, start + 4);
        for (let i = start; i <= end; i++) win.push(i);
        return win;
    }, [page, totalPages]);

    const alignCls = (a?: string) => (a === 'right' ? 'text-right' : a === 'center' ? 'text-center' : 'text-left');

    return (
        <div>
            {/* ═══════════ BARRE D'OUTILS ═══════════ */}
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                <div>
                    {title && <h2 className="font-bold text-gray-900 dark:text-gray-100">{title}</h2>}
                    <p className="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                        {sorted.length} {t('enregistrement(s)')}{search ? ` ${t('filtré(s) sur')} ${data.length}` : ''}
                    </p>
                </div>
                <div className="flex items-center gap-2">
                    {searchable && (
                        <div className="relative">
                            <Search className="h-4 w-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2" />
                            <input
                                type="text"
                                value={search}
                                onChange={(e) => { setSelectedView(''); setSearch(e.target.value); }}
                                placeholder={t(searchPlaceholder)}
                                className="pl-9 pr-3 py-2 w-full sm:w-64 rounded-lg border border-gray-300 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 text-sm"
                            />
                        </div>
                    )}
                    {toolbar}
                </div>
            </div>

            <div className="mb-3 flex flex-wrap items-center gap-2">
                <select
                    value={selectedView}
                    onChange={(event) => applySavedView(event.target.value)}
                    aria-label={t('Vues enregistrées')}
                    className="rounded-md border border-gray-300 bg-white px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200"
                >
                    <option value="">{t('Vues enregistrées…')}</option>
                    {savedViews.map((view) => <option key={view.name} value={view.name}>{view.name}</option>)}
                </select>
                <input
                    value={viewName}
                    onChange={(event) => setViewName(event.target.value)}
                    maxLength={40}
                    aria-label={t('Nom de la vue à enregistrer')}
                    placeholder={t('Nommer cette vue')}
                    className="w-40 rounded-md border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200"
                />
                <button
                    type="button"
                    onClick={saveView}
                    disabled={!viewName.trim()}
                    className="rounded-md border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"
                >
                    {t('Enregistrer la vue')}
                </button>
                {selectedView && (
                    <button
                        type="button"
                        onClick={() => {
                            setSavedViews((current) => current.filter((view) => view.name !== selectedView));
                            setSelectedView('');
                        }}
                        className="rounded-md px-3 py-2 text-sm text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950"
                    >
                        {t('Supprimer la vue')}
                    </button>
                )}
                {storageError && <span role="status" className="text-xs text-amber-700">{t('Les vues ne peuvent pas être enregistrées dans ce navigateur.')}</span>}
                {bulkActions.length > 0 && (
                    <div className="ml-auto flex flex-wrap items-center gap-2" aria-live="polite">
                        <span className="text-sm text-gray-600 dark:text-gray-300">{selectedRows.length} {t('sélectionné(s)')}</span>
                        {bulkActions.map((action) => (
                            <button
                                key={action.label}
                                type="button"
                                disabled={selectedRows.length === 0}
                                onClick={() => {
                                    action.onClick(selectedRows);
                                    setSelectedIds(new Set());
                                }}
                                className="rounded-md bg-brand-navy px-3 py-2 text-sm font-medium text-white hover:bg-brand-navy/90 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {t(action.label)}
                            </button>
                        ))}
                    </div>
                )}
            </div>

            {/* ═══════════ TABLEAU ═══════════ */}
            <div className="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                <table className="w-full text-sm">
                    <thead className="bg-gray-50 dark:bg-gray-700 border-b border-gray-200 dark:border-gray-600">
                        <tr>
                            {bulkActions.length > 0 && (
                                <th className="w-10 p-3">
                                    <input
                                        type="checkbox"
                                        aria-label={t('Sélectionner la page')}
                                        checked={allPageSelected}
                                        onChange={(event) => togglePageSelection(event.target.checked)}
                                    />
                                </th>
                            )}
                            {columns.map((col) => (
                                <th
                                    key={col.key}
                                    onClick={col.sortable !== false ? () => toggleSort(col.key) : undefined}
                                    className={`p-3 text-xs font-semibold uppercase text-gray-600 dark:text-gray-300 ${alignCls(col.align)} ${col.sortable !== false ? 'cursor-pointer select-none hover:bg-gray-100 dark:hover:bg-gray-600' : ''}`}
                                    title={col.sortable !== false ? t('Cliquer pour trier') : undefined}
                                >
                                    <span className="inline-flex items-center gap-1">
                                        {t(col.label)}
                                        {sortKey === col.key && (sortDir === 'asc' ? <ChevronUp className="h-3 w-3" /> : <ChevronDown className="h-3 w-3" />)}
                                    </span>
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100 dark:divide-gray-700 bg-white dark:bg-gray-800">
                        {paged.length === 0 && (
                            <tr><td colSpan={columns.length + Number(bulkActions.length > 0)} className="p-8 text-center text-gray-400">{t(emptyMessage)}</td></tr>
                        )}
                        {paged.map((row, idx) => (
                            <tr key={rowKey ? rowKey(row) : idx} className="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                {bulkActions.length > 0 && (
                                    <td className="p-3 text-center">
                                        <input
                                            type="checkbox"
                                            aria-label={`${t('Sélectionner la ligne')} ${rowIdentity(row)}`}
                                            checked={selectedIds.has(rowIdentity(row))}
                                            onChange={(event) => {
                                                const id = rowIdentity(row);
                                                setSelectedIds((current) => {
                                                    const next = new Set(current);
                                                    event.target.checked ? next.add(id) : next.delete(id);
                                                    return next;
                                                });
                                            }}
                                        />
                                    </td>
                                )}
                                {columns.map((col) => (
                                    <td key={col.key} className={`p-3 ${alignCls(col.align)} ${col.className ?? ''}`}>
                                        {col.render ? col.render(row) : (getVal(row, col.key) ?? '—')}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            {/* ═══════════ PAGINATION ═══════════ */}
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mt-4">
                <div className="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-300">
                    <span>{t('Afficher')}</span>
                    <select
                        value={perPage}
                        onChange={(e) => { setSelectedView(''); setPerPage(Number(e.target.value)); }}
                        className="rounded-md border border-gray-300 dark:border-gray-600 dark:bg-gray-700 text-sm py-1 px-2"
                    >
                        {[10, 25, 50, 100].map((n) => <option key={n} value={n}>{n}</option>)}
                    </select>
                    <span className="whitespace-nowrap">{from}–{to} {t('sur')} {sorted.length}</span>
                </div>
                <div className="flex items-center gap-1">
                    <button onClick={() => setPage(1)} disabled={page === 1} className="p-1.5 rounded-md border border-gray-200 dark:border-gray-600 disabled:opacity-40 hover:bg-gray-100 dark:hover:bg-gray-700" title={t('Première page')}><ChevronsLeft className="h-4 w-4" /></button>
                    <button onClick={() => setPage((p) => p - 1)} disabled={page === 1} className="p-1.5 rounded-md border border-gray-200 dark:border-gray-600 disabled:opacity-40 hover:bg-gray-100 dark:hover:bg-gray-700" title={t('Précédent')}><ChevronLeft className="h-4 w-4" /></button>
                    {pageNumbers.map((n) => (
                        <button
                            key={n}
                            onClick={() => setPage(n)}
                            className={`min-w-[32px] h-8 rounded-md text-sm font-medium ${n === page ? 'bg-brand-navy text-white shadow' : 'border border-gray-200 dark:border-gray-600 hover:bg-gray-100 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-200'}`}
                        >
                            {n}
                        </button>
                    ))}
                    <button onClick={() => setPage((p) => p + 1)} disabled={page === totalPages} className="p-1.5 rounded-md border border-gray-200 dark:border-gray-600 disabled:opacity-40 hover:bg-gray-100 dark:hover:bg-gray-700" title={t('Suivant')}><ChevronRight className="h-4 w-4" /></button>
                    <button onClick={() => setPage(totalPages)} disabled={page === totalPages} className="p-1.5 rounded-md border border-gray-200 dark:border-gray-600 disabled:opacity-40 hover:bg-gray-100 dark:hover:bg-gray-700" title={t('Dernière page')}><ChevronsRight className="h-4 w-4" /></button>
                </div>
            </div>
        </div>
    );
}

export default DataTable;
