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
                className="inline-flex flex-wrap items-center gap-1"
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
                                className="inline-flex min-w-[2rem] items-center justify-center rounded-lg border border-border bg-card px-3 py-1.5 text-xs text-muted-foreground/40 neo-sunken"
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
                            className={`inline-flex min-w-[2rem] items-center justify-center rounded-lg px-3 py-1.5 text-xs font-medium transition-all ${
                                link.active
                                    ? 'bg-primary text-primary-foreground neo-raised'
                                    : 'border border-border bg-card text-muted-foreground hover:text-primary hover:shadow-neo-subtle active:neo-recessed'
                            }`}
                            dangerouslySetInnerHTML={{ __html: cleanLabel }}
                        />
                    );
                })}
            </nav>
        </div>
    );
}
