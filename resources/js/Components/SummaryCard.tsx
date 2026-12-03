import { Link } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

interface SummaryCardProps {
    label: string;
    value: ReactNode;
    detail?: ReactNode;
    icon?: LucideIcon;
    valueClassName?: string;
    href?: string;
}

export default function SummaryCard({
    label,
    value,
    detail,
    icon: Icon,
    valueClassName = 'text-gray-900 dark:text-gray-100',
    href,
}: SummaryCardProps) {
    const content = (
        <div className="flex min-w-0 items-start justify-between gap-3">
            <div className="min-w-0">
                <p className="text-sm font-medium text-gray-500 dark:text-gray-400">{label}</p>
                <p className={`mt-3 break-words text-xl font-semibold tracking-tight sm:text-2xl ${valueClassName}`}>{value}</p>
                {detail != null && <p className="mt-1 text-xs text-gray-500 dark:text-gray-400">{detail}</p>}
            </div>
            {Icon && (
                <span className="shrink-0 rounded-lg bg-gray-100 p-2.5 text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                    <Icon aria-hidden="true" size={18} />
                </span>
            )}
        </div>
    );
    const className = 'rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800 sm:p-5';

    return href ? (
        <Link href={href} className={`${className} block transition hover:shadow-md focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-gray-400`}>
            {content}
        </Link>
    ) : (
        <article className={className}>{content}</article>
    );
}
