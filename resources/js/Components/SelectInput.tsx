import { forwardRef, SelectHTMLAttributes } from 'react';

interface SelectInputProps extends SelectHTMLAttributes<HTMLSelectElement> {
    options?: { value: string | number; label: string }[];
    placeholder?: string;
}

export default forwardRef<HTMLSelectElement, SelectInputProps>(function SelectInput(
    { className = '', children, options, placeholder, ...props },
    ref
) {
    return (
        <select
            {...props}
            className={
                'min-h-[2.75rem] cursor-pointer rounded-lg border-gray-300 bg-white px-3.5 py-2.5 text-sm text-gray-900 shadow-sm transition focus:border-brand-navy focus:ring-2 focus:ring-brand-navy/15 disabled:cursor-not-allowed disabled:bg-gray-50 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100 dark:focus:border-brand-gold ' +
                className
            }
            ref={ref}
        >
            {placeholder && <option value="">{placeholder}</option>}
            {options && options.map((option, index) => (
                <option key={index} value={option.value}>
                    {option.label}
                </option>
            ))}
            {children}
        </select>
    );
});
