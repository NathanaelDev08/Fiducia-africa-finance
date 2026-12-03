export default function InputError({ message, className = '' }: { message?: string; className?: string }) {
    return message ? (
        <p className={`mt-1.5 text-xs font-medium text-rose-600 dark:text-rose-400 ${className}`}>{message}</p>
    ) : null;
}
