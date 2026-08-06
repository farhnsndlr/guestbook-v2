import { Link } from '@inertiajs/react';
import type { PaginationLink } from '@/types';

type PaginationProps = {
    links: PaginationLink[];
    from?: number | null;
    to?: number | null;
    total?: number;
    className?: string;
};

export function Pagination({
    links,
    from,
    to,
    total,
    className = '',
}: PaginationProps) {
    if (links.length <= 3 && (total === undefined || total <= (links.length - 2))) {
        return null;
    }

    return (
        <div
            className={`flex flex-col items-center justify-between gap-4 py-4 sm:flex-row ${className}`}
        >
            {total !== undefined && from !== undefined && to !== undefined && (
                <div className="text-sm text-muted-foreground">
                    Showing{' '}
                    <span className="font-medium text-foreground">
                        {from ?? 0}
                    </span>{' '}
                    to{' '}
                    <span className="font-medium text-foreground">
                        {to ?? 0}
                    </span>{' '}
                    of{' '}
                    <span className="font-medium text-foreground">{total}</span>{' '}
                    results
                </div>
            )}

            <nav
                className="inline-flex flex-wrap items-center gap-1"
                aria-label="Pagination Navigation"
            >
                {links.map((link, index) => {
                    const cleanLabel = link.label
                        .replace('&laquo;', '‹')
                        .replace('&raquo;', '›')
                        .replace('Previous', 'Prev')
                        .replace('Next', 'Next');

                    if (!link.url) {
                        return (
                            <span
                                key={index}
                                className="inline-flex min-w-[2.25rem] items-center justify-center rounded-md border border-border px-3 py-1.5 text-xs text-muted-foreground opacity-50 cursor-not-allowed"
                                dangerouslySetInnerHTML={{ __html: cleanLabel }}
                            />
                        );
                    }

                    return (
                        <Link
                            key={index}
                            href={link.url}
                            preserveScroll
                            preserveState
                            className={`inline-flex min-w-[2.25rem] items-center justify-center rounded-md px-3 py-1.5 text-xs font-medium transition-colors ${
                                link.active
                                    ? 'bg-primary text-primary-foreground shadow-sm'
                                    : 'border border-border text-foreground hover:bg-muted'
                            }`}
                            dangerouslySetInnerHTML={{ __html: cleanLabel }}
                        />
                    );
                })}
            </nav>
        </div>
    );
}
