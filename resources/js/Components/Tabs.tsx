import { Link } from '@inertiajs/react';
import { LucideIcon } from 'lucide-react';
import { useTranslation } from '@/lib/i18n';

interface Tab {
    label: string;
    href: string;
    active?: boolean;
    icon?: LucideIcon;
}

interface TabsProps {
    tabs: Tab[];
}

export default function Tabs({ tabs }: TabsProps) {
    const { t } = useTranslation();

    return (
        <div className="subtab-bar mb-6">
            <nav className="subtab-nav" aria-label={t('Navigation secondaire')}>
                {tabs.map((tab, index) => {
                    const Icon = tab.icon;
                    return (
                        <Link
                            key={index}
                            href={tab.href}
                            aria-current={tab.active ? 'page' : undefined}
                            className={`subtab ${tab.active ? 'subtab-active' : 'subtab-inactive'}`}
                        >
                            {Icon && <Icon aria-hidden="true" className="mr-2 h-4 w-4" />}
                            {t(tab.label)}
                        </Link>
                    );
                })}
            </nav>
        </div>
    );
}
