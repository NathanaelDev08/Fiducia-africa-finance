import { LabelHTMLAttributes, PropsWithChildren } from 'react';

export default function InputLabel({ 
    value, 
    className = '', 
    children, 
    required, 
    ...props 
}: PropsWithChildren<LabelHTMLAttributes<HTMLLabelElement> & { value?: string; required?: boolean }>) {
    return (
        <label
            {...props}
            className={`block text-sm font-semibold text-gray-700 dark:text-gray-300 ` + className}
        >
            {value ? value : children}
            {required && <span className="ml-1 text-rose-600 dark:text-rose-400">*</span>}
        </label>
    );
}
