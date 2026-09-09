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
    if (
        links.length <= 3 &&
        (total === undefined || total <= links.length - 2)
    ) {
        return null;
    }

    return (
        <div
            className={`flex flex-col items-center justify-between gap-3 sm:flex-row ${className}`}
        >
            {total !== undefined && from !== undefined && to !== undefined && (
                <div className="text-xs text-muted-foreground">
                    Menampilkan{' '}
                    <span className="font-medium text-foreground">
                        {from ?? 0}
                    </span>
                    –
                    <span className="font-medium text-foreground">
                        {to ?? 0}
                    </span>{' '}
                    dari{' '}
                    <span className="font-medium text-foreground">{total}</span>{' '}
                    data
                </div>
            )}

            <nav
                className="flex max-w-full flex-wrap items-center justify-center gap-1"
                aria-label="Navigasi halaman"
            >
                {links.map((link, index) => {
                    const cleanLabel = link.label
                        .replace('&laquo;', '‹')
                        .replace('&raquo;', '›')
                        .replace('Previous', 'Sebelumnya')
                        .replace('Next', 'Berikutnya');

                    if (!link.url) {
                        return (
                            <span
                                key={index}
                                className="neo-sunken inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border border-border bg-card px-2 text-xs text-muted-foreground/40 sm:min-h-0 sm:min-w-[2rem] sm:px-3 sm:py-1.5"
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
                            className={`inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg px-2 text-xs font-medium transition-all sm:min-h-0 sm:min-w-[2rem] sm:px-3 sm:py-1.5 ${
                                link.active
                                    ? 'neo-raised bg-primary text-primary-foreground'
                                    : 'hover:shadow-neo-subtle active:neo-recessed border border-border bg-card text-muted-foreground hover:text-primary'
                            }`}
                            dangerouslySetInnerHTML={{ __html: cleanLabel }}
                        />
                    );
                })}
            </nav>
        </div>
    );
}
