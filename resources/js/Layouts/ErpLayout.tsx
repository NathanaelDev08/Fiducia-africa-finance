import { useState, useEffect, PropsWithChildren } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import Dropdown from '@/Components/Dropdown';
import SystemFeedback from '@/Components/SystemFeedback';
import InstallAppButton from '@/Components/InstallAppButton';
import CommandPalette, { CommandAction } from '@/Components/CommandPalette';
import AiAssistantWidget from '@/Components/AiAssistantWidget';
import { useTranslation } from '@/lib/i18n';
import { PageProps } from '@/types';
import {
    LayoutDashboard, BookOpen, Users, Wallet, Landmark, BarChart3, User, Building2,
    LogOut, Menu, X, ChevronDown, ShoppingCart, ShoppingBag, Package, Boxes, Banknote,
    Bell, Search, Check, Settings, FileText, MessageSquare, Grid3X3, ArrowLeft, Star, Moon, Sun
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';

interface Company { id: number; name: string; role: string; }
type ErpPageProps = PageProps & {
    currentCompany?: { id: number; name: string } | null;
    homeView?: 'dashboard' | 'launcher';
    supportSession?: { companyName: string | null; expiresAt: string | null } | null;
};

export default function ErpLayout({ children }: PropsWithChildren) {
    const page = usePage<ErpPageProps>();
    const { t } = useTranslation();
    const { auth, currentCompany, supportSession } = page.props;
    const isCabinetUser = (auth.user as { type?: string }).type === 'CABINET';
    const isAppLauncher = page.component === 'AppLauncher';
    const [pendingDisplayMode, setPendingDisplayMode] = useState<'dashboard' | 'launcher' | null>(null);
    const displayMode = pendingDisplayMode ?? page.props.homeView ?? 'dashboard';
    const isGridWorkspace = displayMode === 'launcher';
    const [showingNavigationDropdown, setShowingNavigationDropdown] = useState(false);
    const [searchOpen, setSearchOpen] = useState(false);
    const [isDarkMode, setIsDarkMode] = useState(false);
    const [themeStorageError, setThemeStorageError] = useState(false);
    const [companies, setCompanies] = useState<Company[]>([]);
    const [notifCount, setNotifCount] = useState(0);
    const [favoriteCodes, setFavoriteCodes] = useState<string[]>([]);
    const [favoriteStorageWarning, setFavoriteStorageWarning] = useState(false);
    const favoriteStorageKey = `fiducia-launcher:${auth.user.id}:${currentCompany?.id ?? 'none'}:favorites`;
    const avatar = (auth.user as any).avatar_url as string | undefined;

    useEffect(() => {
        try {
            const savedTheme = window.localStorage.getItem('fiducia-theme');
            const darkMode = savedTheme === 'dark';
            setIsDarkMode(darkMode);
            document.documentElement.classList.toggle('dark', darkMode);
            setThemeStorageError(false);
        } catch (error) {
            if (error instanceof DOMException) {
                setThemeStorageError(true);
                return;
            }
            throw error;
        }
    }, []);

    const toggleTheme = () => {
        const nextDarkMode = !isDarkMode;
        setIsDarkMode(nextDarkMode);
        document.documentElement.classList.toggle('dark', nextDarkMode);
        try {
            window.localStorage.setItem('fiducia-theme', nextDarkMode ? 'dark' : 'light');
            setThemeStorageError(false);
        } catch (error) {
            if (error instanceof DOMException) {
                setThemeStorageError(true);
                return;
            }
            throw error;
        }
    };

    const goBack = () => {
        if (window.history.length > 1) {
            window.history.back();
            return;
        }

        router.visit(isGridWorkspace ? route('applications.index') : route('dashboard'));
    };

    useEffect(() => {
        const refreshSharedData = () => {
            fetch(route('companies.index'), { headers: { Accept: 'application/json' } })
                .then(r => r.json()).then(setCompanies).catch(() => {});
            fetch(route('notifications.index'), { headers: { Accept: 'application/json' } })
                .then(r => r.json()).then(d => setNotifCount(d?.high_count || d?.unread_count || 0)).catch(() => {});
        };

        refreshSharedData();
        const intervalId = window.setInterval(refreshSharedData, 30_000);
        return () => window.clearInterval(intervalId);
    }, []);

    useEffect(() => {
        if (!showingNavigationDropdown) return;
        const handleEscape = (event: KeyboardEvent) => {
            if (event.key === 'Escape') setShowingNavigationDropdown(false);
        };
        window.addEventListener('keydown', handleEscape);
        return () => window.removeEventListener('keydown', handleEscape);
    }, [showingNavigationDropdown]);

    useEffect(() => {
        const handleShortcut = (event: KeyboardEvent) => {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                setSearchOpen((prev) => !prev);
            }
        };
        window.addEventListener('keydown', handleShortcut);
        return () => window.removeEventListener('keydown', handleShortcut);
    }, []);

    useEffect(() => {
        try {
            const stored = window.localStorage.getItem(favoriteStorageKey);
            const parsed: unknown = stored ? JSON.parse(stored) : [];
            setFavoriteCodes(Array.isArray(parsed) ? parsed.filter((code): code is string => typeof code === 'string') : []);
            setFavoriteStorageWarning(false);
        } catch (error) {
            if (error instanceof DOMException || error instanceof SyntaxError) {
                setFavoriteStorageWarning(true);
                return;
            }
            throw error;
        }
    }, [favoriteStorageKey]);

    const toggleFavorite = (code: string) => {
        const next = favoriteCodes.includes(code)
            ? favoriteCodes.filter((favorite) => favorite !== code)
            : [...favoriteCodes, code];
        setFavoriteCodes(next);
        try {
            window.localStorage.setItem(favoriteStorageKey, JSON.stringify(next));
            setFavoriteStorageWarning(false);
        } catch (error) {
            if (error instanceof DOMException) {
                setFavoriteStorageWarning(true);
                return;
            }
            throw error;
        }
    };

    const changeDisplayMode = () => {
        const homeView = isGridWorkspace ? 'dashboard' : 'launcher';
        setPendingDisplayMode(homeView);
        setShowingNavigationDropdown(false);
        const currentPath = window.location.pathname;
        const onHomePage = currentPath === '/dashboard' || currentPath === '/applications' || currentPath === '/';
        router.patch(route('dashboard.preferences'), { home_view: homeView }, {
            preserveScroll: true,
            onSuccess: () => {
                setPendingDisplayMode(null);
                if (onHomePage) {
                    router.visit(homeView === 'launcher'
                        ? route('applications.index')
                        : route('dashboard', { view: 'dashboard' }));
                } else {
                    router.reload({ only: ['homeView'] });
                }
            },
            onError: () => setPendingDisplayMode(null),
        });
    };

    const menuItems: Array<{ name: string; href: string; icon: LucideIcon; code?: string }> = [
        ...(isGridWorkspace ? [{ name: t('Applications'), href: route('applications.index'), icon: Grid3X3 }] : []),
        { name: t('Tableau de bord'), href: route('dashboard', { view: 'dashboard' }), icon: LayoutDashboard, code: 'dashboard' },
        { name: t('Comptabilité'), href: route('accounting.index'), icon: BookOpen, code: 'accounting' },
        { name: t('Conformité SYSCOHADA'), href: route('syscohada.index'), icon: FileText, code: 'accounting' },
        { name: t('Ressources Humaines'), href: route('hr.index'), icon: Users, code: 'hr' },
        { name: t('Paie'), href: route('payroll.index'), icon: Wallet, code: 'payroll' },
        { name: t('Suite Paie & RH (CI)'), href: route('payroll.ci.index'), icon: Wallet, code: 'payroll' },
        { name: t('Mon espace employé'), href: route('employee.portal'), icon: User },
        { name: t('Fiscalité'), href: route('tax.index'), icon: Landmark, code: 'tax' },
        { name: t('Rapports'), href: route('reporting.index'), icon: BarChart3, code: 'reports' },
        { name: t('Achats'), href: route('purchasing.index'), icon: ShoppingCart, code: 'purchasing' },
        { name: t('Ventes'), href: route('sales.index'), icon: ShoppingBag, code: 'sales' },
        { name: t('Stock & Inventaire'), href: route('inventory.index'), icon: Boxes, code: 'inventory' },
        { name: t('Immobilisations'), href: route('assets.index'), icon: Package, code: 'assets' },
        { name: t('Trésorerie'), href: route('treasury.index'), icon: Banknote, code: 'treasury' },
        { name: t('Caisse'), href: route('cash.index'), icon: Banknote, code: 'cash' },
        { name: t('Suite Opérations & FNE'), href: route('operations.suite.index'), icon: BarChart3 },
        { name: t('Cockpit multi-dossiers'), href: route('cabinet.cockpit'), icon: Building2 },
        { name: t('Échanges, OCR & Import'), href: route('pilotage.index'), icon: MessageSquare },
        { name: t('Assistant IA'), href: route('ai.index'), icon: MessageSquare },
        { name: t('Documents'), href: route('documents.index'), icon: FileText, code: 'documents' },
        { name: t('Paramétrage'), href: route('settings.index'), icon: Settings, code: 'settings' },
        { name: t('Historique d’audit'), href: route('audit.index'), icon: FileText },
        { name: t('Traçabilité inter-modules'), href: route('modules.trace.index'), icon: MessageSquare },
        { name: t('Donner mon avis'), href: route('feedback.index'), icon: MessageSquare },
        ...(isCabinetUser ? [{ name: 'Espace cabinet', href: route('cabinet.dashboard'), icon: Building2 }] : []),
    ];

    const menuLinkClass = (isActive: boolean) =>
        `group flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gray-400 ${
            isActive
                ? 'bg-gray-100 text-brand-navy dark:bg-gray-700 dark:text-gray-100'
                : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900 dark:text-gray-300 dark:hover:bg-gray-700/60 dark:hover:text-gray-100'
        }`;
    const menuIconContainerClass = (isActive: boolean) =>
        `flex h-9 w-9 shrink-0 items-center justify-center rounded-lg transition-colors ${
            isActive
                ? 'bg-white text-brand-navy shadow-sm dark:bg-gray-600 dark:text-gray-100'
                : 'text-gray-400 group-hover:bg-white group-hover:text-gray-700 dark:text-gray-400 dark:group-hover:bg-gray-600 dark:group-hover:text-gray-100'
        }`;

    const commandActions: CommandAction[] = [
        ...menuItems.map((item) => ({
            label: item.name,
            href: item.href,
            icon: item.icon,
            group: 'Modules & Navigation',
        })),
        {
            label: t('Grand Livre'),
            href: route('accounting.grand-livre'),
            icon: BookOpen,
            group: 'Raccourcis comptables',
        },
        {
            label: t('Balance générale'),
            href: route('accounting.balance'),
            icon: BarChart3,
            group: 'Raccourcis comptables',
        },
    ];

    return (
        <div data-display-mode={isGridWorkspace ? 'grid' : 'classic'} className="erp-shell flex h-[100dvh] min-h-0 overflow-hidden bg-slate-50 dark:bg-gray-900">
            <SystemFeedback />
            <CommandPalette open={searchOpen} onClose={() => setSearchOpen(false)} actions={commandActions} />
            {themeStorageError && (
                <div role="status" className="fixed right-5 top-20 z-[999] rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 shadow-lg">
                    {t('Le thème est appliqué, mais ce navigateur ne peut pas mémoriser votre choix.')}
                </div>
            )}
            {!isGridWorkspace && (
                <aside className="hidden min-h-0 w-72 shrink-0 flex-col border-r border-slate-200 bg-white dark:border-gray-700 dark:bg-gray-800 lg:flex">
                    <div className="border-b border-slate-200 px-5 py-5 dark:border-gray-700">
                        <p className="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400 dark:text-gray-500">{t('Espace de travail')}</p>
                        <p className="mt-1 truncate text-sm font-semibold text-slate-700 dark:text-gray-200">
                            {currentCompany?.name || 'FIDUCIA AFRICA'}
                        </p>
                    </div>
                    <nav aria-label="Navigation principale" className="erp-sidebar-nav flex-1 space-y-1 overflow-y-auto px-3 py-5">
                        {favoriteStorageWarning && (
                            <p className="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800" role="status">
                                {t('Les favoris ne peuvent pas être enregistrés dans ce navigateur.')}
                            </p>
                        )}
                        {favoriteCodes.length > 0 && (
                            <div className="mb-4 border-b border-slate-200 pb-4 dark:border-gray-700">
                                <p className="px-3 pb-2 text-xs font-semibold uppercase tracking-wide text-slate-400">{t('Favoris')}</p>
                                {favoriteCodes.map((code) => menuItems.find((item) => item.code === code)).filter((item) => item !== undefined).map((item) => {
                                    const Icon = item.icon;
                                    return (
                                        <div key={`favorite-${item.code}`} className="group flex items-center">
                                            <Link href={item.href} className={`${menuLinkClass(false)} min-w-0 flex-1`}>
                                                <span className={menuIconContainerClass(false)}><Icon aria-hidden="true" className="h-5 w-5" /></span>
                                                <span className="truncate">{item.name}</span>
                                            </Link>
                                            <button type="button" onClick={() => toggleFavorite(item.code!)} aria-label={`Retirer ${item.name} des favoris`} title="Retirer des favoris" className="rounded p-2 text-amber-500 hover:bg-amber-50">
                                                <Star aria-hidden="true" className="h-4 w-4 fill-current" />
                                            </button>
                                        </div>
                                    );
                                })}
                            </div>
                        )}
                        {menuItems.map((item) => {
                            const itemPath = new URL(item.href, window.location.origin).pathname;
                            const isActive = itemPath === '/dashboard'
                                ? window.location.pathname === itemPath
                                : window.location.pathname === itemPath || window.location.pathname.startsWith(itemPath + '/');
                            const Icon = item.icon;
                            return (
                                <div key={item.name} className="group flex items-center">
                                    <Link href={item.href} aria-current={isActive ? 'page' : undefined} className={`${menuLinkClass(isActive)} min-w-0 flex-1`}>
                                        <span className={menuIconContainerClass(isActive)}><Icon aria-hidden="true" className="h-5 w-5" /></span>
                                        <span className="truncate">{item.name}</span>
                                    </Link>
                                    {item.code && (
                                        <button
                                            type="button"
                                            onClick={() => toggleFavorite(item.code!)}
                                            aria-label={`${favoriteCodes.includes(item.code) ? 'Retirer' : 'Ajouter'} ${item.name} ${favoriteCodes.includes(item.code) ? 'des' : 'aux'} favoris`}
                                            title={favoriteCodes.includes(item.code) ? 'Retirer des favoris' : 'Ajouter aux favoris'}
                                            className={`rounded p-2 ${favoriteCodes.includes(item.code) ? 'text-amber-500' : 'text-slate-300 opacity-0 group-hover:opacity-100 focus:opacity-100'} hover:bg-amber-50`}
                                        >
                                            <Star aria-hidden="true" className={`h-4 w-4 ${favoriteCodes.includes(item.code) ? 'fill-current' : ''}`} />
                                        </button>
                                    )}
                                </div>
                            );
                        })}
                    </nav>
                </aside>
            )}

            {/* Main */}
            <div className="flex min-h-0 min-w-0 flex-1 flex-col">
                <header className="sticky top-0 z-30 border-b border-slate-200 bg-white/95 shadow-sm backdrop-blur dark:border-gray-700 dark:bg-gray-800/95">
                    {supportSession && (
                        <div className="flex flex-wrap items-center justify-between gap-2 bg-amber-50 px-4 py-2 text-sm text-amber-950 dark:bg-amber-950 dark:text-amber-100 sm:px-6 lg:px-8">
                            <span>
                                {t('Session de support')} · {supportSession.companyName}
                                {supportSession.expiresAt && ` · ${t('expire à')} ${new Date(supportSession.expiresAt).toLocaleTimeString('fr-FR')}`}
                            </span>
                            <button type="button" onClick={() => router.post('/support/end')} className="font-semibold underline">
                                {t('Terminer la session')}
                            </button>
                        </div>
                    )}
                    <div className="w-full px-3 sm:px-5 lg:px-8">
                        <div className="flex h-16 items-center justify-between gap-2 sm:h-[4.5rem] sm:gap-4 lg:gap-8">
                            {!isGridWorkspace && (
                                <div className="flex items-center lg:hidden">
                                    <button
                                        type="button"
                                        aria-label={t(showingNavigationDropdown ? 'Fermer le menu' : 'Ouvrir le menu')}
                                        aria-expanded={showingNavigationDropdown}
                                        aria-controls="mobile-navigation"
                                        onClick={() => setShowingNavigationDropdown(!showingNavigationDropdown)}
                                        className="inline-flex h-11 w-11 items-center justify-center rounded-xl text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy/30 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white"
                                    >
                                        {showingNavigationDropdown
                                            ? <X aria-hidden="true" className="h-6 w-6" />
                                            : <Menu aria-hidden="true" className="h-6 w-6" />}
                                    </button>
                                </div>
                            )}

                            <div className="flex shrink-0 items-center gap-1">
                                <Link
                                    href={isGridWorkspace ? route('applications.index') : route('dashboard')}
                                    aria-label={`FIDUCIA AFRICA — ${t(isGridWorkspace ? 'Applications' : 'Tableau de bord')}`}
                                    title={t(isGridWorkspace ? 'Applications' : 'Tableau de bord')}
                                    className="flex shrink-0 items-center rounded-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-navy"
                                >
                                    <img
                                        src="/images/logo.png"
                                        alt=""
                                        className="h-16 w-16 object-contain sm:h-[4.5rem] sm:w-[4.5rem]"
                                    />
                                </Link>

                                {!isAppLauncher && (
                                    <button
                                        type="button"
                                        onClick={goBack}
                                        title={t('Retour à la page précédente')}
                                        aria-label={t('Retour à la page précédente')}
                                        className="inline-flex h-10 w-10 shrink-0 items-center justify-center gap-2 rounded-full text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy/30 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white sm:w-auto sm:px-3"
                                    >
                                        <ArrowLeft aria-hidden="true" className="h-5 w-5 stroke-[1.8]" />
                                        <span className="hidden text-sm font-medium sm:inline">{t('Retour')}</span>
                                    </button>
                                )}
                            </div>

                            <div className="flex min-w-0 flex-1 items-center justify-between gap-2 sm:gap-4">
                                {companies.length > 0 ? (
                                    <Dropdown>
                                        <Dropdown.Trigger>
                                            <button
                                                type="button"
                                                title={currentCompany ? `${t('Entreprise active')} : ${currentCompany.name}` : t("Changer d'entreprise")}
                                                aria-label={currentCompany ? `${t('Entreprise active')} : ${currentCompany.name}. ${t("Changer d'entreprise")}` : t("Changer d'entreprise")}
                                                className="inline-flex min-w-0 max-w-20 items-center gap-2 rounded-xl px-2 py-2 text-left transition-colors hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy/30 dark:hover:bg-gray-700 sm:max-w-[260px] sm:gap-3 sm:px-3"
                                            >
                                                <Building2 aria-hidden="true" className="h-5 w-5 shrink-0 text-brand-navy dark:text-gray-200" />
                                                <span className="hidden min-w-0 sm:block">
                                                    <span className="block text-xs font-medium text-slate-600 dark:text-gray-300">{t('Entreprise active')}</span>
                                                    <span className="block truncate text-sm font-medium text-slate-800 dark:text-gray-100">
                                                        {currentCompany?.name || 'FIDUCIA AFRICA'}
                                                    </span>
                                                </span>
                                                <ChevronDown aria-hidden="true" className="h-4 w-4 shrink-0 text-slate-500 dark:text-gray-400" />
                                            </button>
                                        </Dropdown.Trigger>
                                        <Dropdown.Content>
                                            <div className="px-3 py-2">
                                                <div className="mb-2 text-xs font-semibold uppercase text-gray-500 dark:text-gray-400">{t("Changer d'entreprise")}</div>
                                                <div className="max-h-48 space-y-1 overflow-y-auto">
                                                    {companies.map((c) => (
                                                        <button
                                                            key={c.id}
                                                            type="button"
                                                            onClick={() => router.post('/auth/switch-company', { company_id: c.id })}
                                                            className={'flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm ' + (currentCompany?.id === c.id ? 'bg-brand-navy-light text-brand-navy dark:bg-brand-navy/40 dark:text-brand-gold-light' : 'text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700')}
                                                        >
                                                            <span className="truncate">{c.name}</span>
                                                            {currentCompany?.id === c.id && <Check className="ml-2 h-4 w-4 shrink-0" />}
                                                        </button>
                                                    ))}
                                                </div>
                                            </div>
                                        </Dropdown.Content>
                                    </Dropdown>
                                ) : (
                                    <div className="flex min-w-0 items-center gap-2 rounded-xl px-2 py-2 sm:gap-3">
                                        <Building2 aria-hidden="true" className="h-5 w-5 shrink-0 text-brand-navy dark:text-gray-200" />
                                        <span className="sr-only sm:hidden">{t('Entreprise active')} : {currentCompany?.name || 'FIDUCIA AFRICA'}</span>
                                        <span className="hidden min-w-0 sm:block">
                                            <span className="block text-xs font-medium text-slate-600 dark:text-gray-300">{t('Entreprise active')}</span>
                                            <span className="block truncate text-sm font-medium text-slate-800 dark:text-gray-100">{currentCompany?.name || 'FIDUCIA AFRICA'}</span>
                                        </span>
                                    </div>
                                )}

                                <div className="flex shrink-0 items-center gap-1 sm:gap-3 lg:gap-6">
                                <button
                                    type="button"
                                    onClick={toggleTheme}
                                    aria-label={t(isDarkMode ? 'Activer le mode jour' : 'Activer le mode nuit')}
                                    aria-pressed={isDarkMode}
                                    title={themeStorageError
                                        ? t('Préférence non enregistrée dans ce navigateur')
                                        : t(isDarkMode ? 'Activer le mode jour' : 'Activer le mode nuit')}
                                    className="inline-flex h-10 w-10 items-center justify-center rounded-full text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy/30 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white"
                                >
                                    {isDarkMode
                                        ? <Sun aria-hidden="true" className="h-5 w-5" />
                                        : <Moon aria-hidden="true" className="h-5 w-5" />}
                                </button>
                                <button
                                    type="button"
                                    onClick={changeDisplayMode}
                                    title={t(isGridWorkspace ? 'Mode classique' : 'Mode grille')}
                                    aria-label={t(isGridWorkspace ? 'Mode classique' : 'Mode grille')}
                                    className="inline-flex h-10 items-center justify-center gap-2 rounded-lg px-2 text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy/30 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white sm:px-3"
                                >
                                    {isGridWorkspace
                                        ? <LayoutDashboard aria-hidden="true" className="h-5 w-5" />
                                        : <Grid3X3 aria-hidden="true" className="h-5 w-5" />}
                                    <span className="hidden text-sm font-medium md:inline">{t(isGridWorkspace ? 'Mode classique' : 'Mode grille')}</span>
                                </button>
                                {isGridWorkspace && (
                                    <Link
                                        href={route('applications.index')}
                                        title={t('Applications')}
                                        aria-label={t('Ouvrir le lanceur d’applications')}
                                        aria-current={isAppLauncher ? 'page' : undefined}
                                        className={`inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-full transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy/30 sm:w-auto sm:gap-2 sm:rounded-lg sm:px-3 ${
                                            isAppLauncher
                                                ? 'bg-brand-navy/10 text-brand-navy dark:bg-gray-700 dark:text-white'
                                                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white'
                                        }`}
                                    >
                                        <Grid3X3 aria-hidden="true" className="h-5 w-5 stroke-[1.8]" />
                                        <span className="hidden text-sm font-medium sm:inline">Applications</span>
                                    </Link>
                                )}
                                {/* Recherche rapide (Ctrl+K) */}
                                <button
                                    type="button"
                                    onClick={() => setSearchOpen(true)}
                                    title={t('Recherche rapide (Ctrl+K)')}
                                    aria-label={t('Ouvrir la recherche rapide')}
                                    className="hidden h-10 items-center justify-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-3 text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy/30 dark:border-gray-600 dark:bg-gray-700/60 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white sm:inline-flex"
                                >
                                    <Search aria-hidden="true" className="h-4 w-4 stroke-[1.9]" />
                                    <span className="hidden text-xs font-medium xl:inline">{t('Rechercher...')}</span>
                                    <kbd className="hidden rounded border border-slate-300 bg-white px-1.5 py-0.5 font-mono text-[10px] text-slate-500 dark:border-gray-500 dark:bg-gray-800 dark:text-gray-300 md:inline">
                                        Ctrl+K
                                    </kbd>
                                </button>
                                {/* Notifications + badge */}
                                <Link
                                    href={route('notifications.index')}
                                    title={t('Notifications')}
                                    aria-label={notifCount > 0 ? `${t('Notifications')} (${notifCount})` : t('Notifications')}
                                    className="relative hidden h-10 w-10 items-center justify-center rounded-full text-slate-600 transition-colors hover:bg-slate-100 hover:text-slate-900 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy/30 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-white sm:inline-flex"
                                >
                                    <Bell aria-hidden="true" className="h-5 w-5 stroke-[1.8]" />
                                    {notifCount > 0 && (
                                        <span aria-hidden="true" className="absolute -right-0.5 -top-0.5 inline-flex min-h-4 min-w-4 items-center justify-center rounded-full bg-red-500 px-1 text-xs font-bold leading-none text-white">
                                            {notifCount > 9 ? '9+' : notifCount}
                                        </span>
                                    )}
                                </Link>
                                <span className="hidden sm:inline-flex">
                                    <InstallAppButton compact />
                                </span>
                                {/* Dropdown utilisateur */}
                                <Dropdown>
                                    <Dropdown.Trigger>
                                        <span className="inline-flex rounded-xl">
                                            <button
                                                type="button"
                                                aria-label={`${t('Menu du profil de')} ${auth.user.name}`}
                                                title={auth.user.name}
                                                className="inline-flex min-h-10 items-center gap-2 rounded-xl border border-transparent px-2.5 py-1.5 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-navy/30 dark:text-gray-200 dark:hover:bg-gray-700"
                                            >
                                                {avatar ? (
                                                    <img src={avatar} alt="" className="h-8 w-8 shrink-0 rounded-full object-cover" />
                                                ) : (
                                                    <span aria-hidden="true" className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-brand-navy text-sm font-bold text-white">
                                                        {auth.user.name.charAt(0).toUpperCase()}
                                                    </span>
                                                )}
                                                <span className="hidden max-w-40 truncate font-medium sm:inline">{auth.user.name}</span>
                                                <ChevronDown aria-hidden="true" className="h-4 w-4 shrink-0 text-slate-500 dark:text-gray-400" />
                                            </button>
                                        </span>
                                    </Dropdown.Trigger>
                                    <Dropdown.Content>
                                        <div className="min-w-0 border-b border-gray-100 px-4 py-2 dark:border-gray-700">
                                            <div className="truncate text-sm font-medium text-gray-900 dark:text-gray-100" title={auth.user.name}>{auth.user.name}</div>
                                            <div className="truncate text-xs text-gray-500 dark:text-gray-400" title={auth.user.email}>{auth.user.email}</div>
                                        </div>

                                        <Dropdown.Link href={route('profile.edit')}>
                                            <div className="flex items-center"><User className="mr-2 h-4 w-4" /> {t('Profil')}</div>
                                        </Dropdown.Link>
                                        <Dropdown.Link href={route('logout')} method="post" as="button">
                                            <div className="flex items-center text-red-600 dark:text-red-400"><LogOut className="mr-2 h-4 w-4" /> {t('Déconnexion')}</div>
                                        </Dropdown.Link>
                                    </Dropdown.Content>
                                </Dropdown>
                                </div>
                            </div>
                        </div>
                    </div>

                    {!isGridWorkspace && showingNavigationDropdown && (
                        <div className="fixed inset-0 z-50 lg:hidden">
                            <button
                                type="button"
                                aria-label={t('Fermer le menu')}
                                onClick={() => setShowingNavigationDropdown(false)}
                                className="absolute inset-0 h-full w-full bg-gray-950/40"
                            />
                            <aside
                                id="mobile-navigation"
                                role="dialog"
                                aria-modal="true"
                                aria-label={t('Menu de navigation')}
                                style={{
                                    paddingTop: 'max(1rem, env(safe-area-inset-top))',
                                    paddingBottom: 'max(1rem, env(safe-area-inset-bottom))',
                                }}
                                className="absolute inset-y-0 left-0 flex w-[min(20rem,85vw)] flex-col overflow-y-auto bg-white shadow-xl dark:bg-gray-800"
                            >
                                <div className="flex items-center justify-end border-b border-gray-200 px-4 pb-4 dark:border-gray-700">
                                    <button
                                        type="button"
                                        aria-label={t('Fermer le menu')}
                                        onClick={() => setShowingNavigationDropdown(false)}
                                        className="rounded-lg p-2 text-gray-500 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700"
                                    >
                                        <X aria-hidden="true" className="h-5 w-5" />
                                    </button>
                                </div>
                                <div className="flex items-center gap-2 border-b border-gray-100 px-5 py-3 dark:border-gray-700">
                                    <Building2 aria-hidden="true" className="h-5 w-5 shrink-0 text-brand-navy dark:text-gray-200" />
                                    <span className="truncate text-sm font-semibold text-gray-800 dark:text-gray-100">
                                        {currentCompany?.name || 'FIDUCIA AFRICA'}
                                    </span>
                                </div>
                                <nav aria-label={t('Navigation principale')} className="erp-sidebar-nav flex-1 space-y-1 overflow-y-auto px-3 py-4">
                                    {menuItems.map((item) => {
                                        const Icon = item.icon;
                                        const itemPath = new URL(item.href, window.location.origin).pathname;
                                        const isActive = itemPath === '/dashboard'
                                            ? window.location.pathname === itemPath
                                            : window.location.pathname === itemPath || window.location.pathname.startsWith(itemPath + '/');
                                        return (
                                            <Link
                                                key={item.name}
                                                href={item.href}
                                                aria-current={isActive ? 'page' : undefined}
                                                onClick={() => setShowingNavigationDropdown(false)}
                                                className={menuLinkClass(isActive)}
                                            >
                                                <span className={menuIconContainerClass(isActive)}>
                                                    <Icon aria-hidden="true" className="h-5 w-5" />
                                                </span>
                                                <span className="truncate">{item.name}</span>
                                            </Link>
                                        );
                                    })}
                                </nav>
                                <div className="border-t border-gray-200 px-4 pt-4 dark:border-gray-700">
                                    <div className="mb-2 text-sm text-gray-500 dark:text-gray-400">{t('Entreprise active')}</div>
                                    <div className="flex items-center truncate text-base font-semibold text-gray-800 dark:text-gray-100">
                                        <Building2 className="mr-3 h-5 w-5 shrink-0 text-brand-gold" />
                                        {currentCompany?.name || 'FIDUCIA AFRICA'}
                                    </div>
                                </div>
                            </aside>
                        </div>
                    )}
                </header>

                <main scroll-region className={`erp-main min-h-0 min-w-0 flex-1 overflow-y-auto overscroll-y-contain ${
                    isGridWorkspace ? 'p-4 sm:p-8 lg:p-10' : 'p-3 sm:p-5 lg:p-7'
                }`}>
                    <div key={page.url} className="erp-page-transition">{children}</div>
                </main>
            </div>
            <AiAssistantWidget />
        </div>
    );
}
