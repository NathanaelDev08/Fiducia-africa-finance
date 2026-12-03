import { Link } from '@inertiajs/react';
import { ReactNode } from 'react';

export interface TabOption<Key extends string = string> {
    key: Key;
    label: string;
    href?: string;
    title?: string;
}

interface TabBarProps<Key extends string> {
    tabs: readonly TabOption<Key>[];
    activeKey: Key;
    onChange?: (key: Key) => void;
    ariaLabel: string;
    actions?: ReactNode;
}

export default function TabBar<Key extends string>({
    tabs,
    activeKey,
    onChange,
    ariaLabel,
    actions,
}: TabBarProps<Key>) {
    return (
        <div className="subtab-bar">
            <nav className="subtab-nav" aria-label={ariaLabel}>
                {tabs.map((tab) => {
                    const isActive = activeKey === tab.key;
                    const className = `subtab ${isActive ? 'subtab-active' : 'subtab-inactive'}`;

                    if (tab.href) {
                        return (
                            <Link
                                key={tab.key}
                                href={tab.href}
                                title={tab.title}
                                aria-current={isActive ? 'page' : undefined}
                                className={className}
                            >
                                {tab.label}
                            </Link>
                        );
                    }

                    return (
                        <button
                            key={tab.key}
                            type="button"
                            aria-pressed={isActive}
                            onClick={() => onChange?.(tab.key)}
                            title={tab.title}
                            className={className}
                        >
                            {tab.label}
                        </button>
                    );
                })}
            </nav>
            {actions && <div className="subtab-actions">{actions}</div>}
        </div>
    );
}
