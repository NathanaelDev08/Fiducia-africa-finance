import { ButtonHTMLAttributes } from 'react';

export default function DangerButton({
    className = '',
    disabled,
    children,
    ...props
}: ButtonHTMLAttributes<HTMLButtonElement>) {
    return (
        <button
            {...props}
            className={
                `crud-action-button inline-flex items-center rounded-lg border border-transparent bg-brand-navy px-3 py-2 text-sm font-medium text-white transition focus:outline-none focus:ring-2 focus:ring-brand-navy/30 focus:ring-offset-2 dark:focus:ring-offset-gray-800 ${
                    disabled && 'opacity-25'
                } ` + className
            }
            disabled={disabled}
        >
            {children}
        </button>
    );
}
