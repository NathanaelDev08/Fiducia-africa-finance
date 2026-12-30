interface TableSkeletonProps {
    rows?: number;
    columns?: number;
}

export function TableSkeleton({ rows = 6, columns = 6 }: TableSkeletonProps) {
    return (
        <div className="animate-pulse space-y-2 py-2" aria-busy="true" aria-label="Chargement des données">
            <div className="grid gap-3 rounded-lg bg-gray-100 px-3 py-2.5 dark:bg-gray-700/60" style={{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }}>
                {Array.from({ length: columns }).map((_, index) => (
                    <div key={`head-${index}`} className="h-3 rounded bg-gray-200 dark:bg-gray-600" />
                ))}
            </div>
            {Array.from({ length: rows }).map((_, rowIndex) => (
                <div
                    key={`row-${rowIndex}`}
                    className="grid gap-3 border-b border-gray-100 px-3 py-3 dark:border-gray-700/60"
                    style={{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }}
                >
                    {Array.from({ length: columns }).map((_, colIndex) => (
                        <div
                            key={`cell-${rowIndex}-${colIndex}`}
                            className={`h-3.5 rounded bg-gray-200/80 dark:bg-gray-700 ${colIndex === 0 ? 'w-3/4' : 'w-full'}`}
                        />
                    ))}
                </div>
            ))}
        </div>
    );
}

export function ListSkeleton({ items = 4 }: { items?: number }) {
    return (
        <div className="animate-pulse space-y-2 p-2" aria-busy="true" aria-label="Recherche en cours">
            {Array.from({ length: items }).map((_, index) => (
                <div key={index} className="flex items-center gap-3 rounded-lg px-3 py-2.5">
                    <div className="h-8 w-8 shrink-0 rounded-lg bg-gray-200 dark:bg-gray-700" />
                    <div className="flex-1 space-y-1.5">
                        <div className="h-3.5 w-2/3 rounded bg-gray-200 dark:bg-gray-700" />
                        <div className="h-2.5 w-1/3 rounded bg-gray-100 dark:bg-gray-700/60" />
                    </div>
                </div>
            ))}
        </div>
    );
}
