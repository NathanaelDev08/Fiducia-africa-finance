import { Link } from '@inertiajs/react';
import { ReactNode } from 'react';
import {
    Activity,
    Banknote,
    BarChart3,
    BookOpen,
    BriefcaseBusiness,
    Building2,
    Calculator,
    CalendarDays,
    Check,
    ClipboardList,
    FileSignature,
    FileText,
    Landmark,
    LayoutDashboard,
    LayoutGrid,
    List,
    MessageSquare,
    Package,
    Receipt,
    Scale,
    Settings,
    ShoppingCart,
    TrendingDown,
    TrendingUp,
    Users,
    Wallet,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useTranslation } from '@/lib/i18n';

export interface TabOption<Key extends string = string> {
    key: Key;
    label: string;
    href?: string;
    title?: string;
    icon?: LucideIcon;
}

interface TabBarProps<Key extends string> {
    tabs: readonly TabOption<Key>[];
    activeKey: Key;
    onChange?: (key: Key) => void;
    ariaLabel: string;
    actions?: ReactNode;
}

const tabIcons: Record<string, LucideIcon> = {
    all: LayoutGrid,
    facture_vente: Receipt,
    facture_achat: Receipt,
    devis: FileText,
    commande: ClipboardList,
    recu_client: Banknote,
    recu_fournisseur: Banknote,
    ecritures: FileText,
    accounts: Calculator,
    journals: BookOpen,
    fiscalYears: CalendarDays,
    periods: CalendarDays,
    grandLivre: BookOpen,
    statements: FileText,
    reconciliation: Check,
    cash: Banknote,
    taxes: Landmark,
    declarations: FileText,
    echeances: CalendarDays,
    suppliers: Building2,
    orders: ClipboardList,
    invoices: Receipt,
    payments: Wallet,
    balance: Calculator,
    resultat: TrendingUp,
    bilan: Scale,
    analyse: BarChart3,
    clients: Users,
    employes: Users,
    contrats: FileSignature,
    conges: CalendarDays,
    documents: FileText,
    departements: Building2,
    postes: BriefcaseBusiness,
    types: List,
    periodes: CalendarDays,
    bulletins: Receipt,
    calculs: Calculator,
    integration: BookOpen,
    overview: LayoutDashboard,
    comptabilite: BookOpen,
    historique: Activity,
    departments: Building2,
    positions: BriefcaseBusiness,
    contractTypes: FileSignature,
    items: Package,
    movements: Activity,
    assets: Building2,
    depreciations: TrendingDown,
    company: Building2,
    users: Users,
    payroll: Wallet,
    accounting: BookOpen,
    general: Settings,
    'user-management': Users,
    support: MessageSquare,
};

export default function TabBar<Key extends string>({
    tabs,
    activeKey,
    onChange,
    ariaLabel,
    actions,
}: TabBarProps<Key>) {
    const { t } = useTranslation();

    return (
        <div className="subtab-bar">
            <nav className="subtab-nav" aria-label={t(ariaLabel)}>
                {tabs.map((tab) => {
                    const isActive = activeKey === tab.key;
                    const className = `subtab ${isActive ? 'subtab-active' : 'subtab-inactive'}`;
                    const Icon = tab.icon ?? tabIcons[tab.key] ?? LayoutGrid;
                    const content = (
                        <>
                            <Icon aria-hidden="true" className="h-4 w-4 shrink-0" />
                            <span>{t(tab.label)}</span>
                        </>
                    );

                    if (tab.href) {
                        return (
                            <Link
                                key={tab.key}
                                href={tab.href}
                                title={tab.title ? t(tab.title) : undefined}
                                aria-current={isActive ? 'page' : undefined}
                                className={className}
                            >
                                {content}
                            </Link>
                        );
                    }

                    return (
                        <button
                            key={tab.key}
                            type="button"
                            aria-pressed={isActive}
                            onClick={() => onChange?.(tab.key)}
                            title={tab.title ? t(tab.title) : undefined}
                            className={className}
                        >
                            {content}
                        </button>
                    );
                })}
            </nav>
            {actions && <div className="subtab-actions">{actions}</div>}
        </div>
    );
}
