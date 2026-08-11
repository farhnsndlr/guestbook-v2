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
                <div className="text-xs text-[#404751]">
                    Menampilkan{' '}
                    <span className="font-medium text-[#0d1c2e]">
                        {from ?? 0}
                    </span>
                    –
                    <span className="font-medium text-[#0d1c2e]">
                        {to ?? 0}
                    </span>{' '}
                    dari{' '}
                    <span className="font-medium text-[#0d1c2e]">{total}</span>{' '}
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
                                className="inline-flex min-w-[2rem] items-center justify-center rounded-lg border border-white/40 bg-[#f0f2f5] px-3 py-1.5 text-xs text-[#404751]/40 neo-sunken"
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
                                    ? 'bg-[#067ac1] text-white neo-raised'
                                    : 'border border-white/40 bg-[#f0f2f5] text-[#404751] hover:text-[#067ac1] hover:shadow-neo-subtle active:neo-recessed'
                            }`}
                            dangerouslySetInnerHTML={{ __html: cleanLabel }}
                        />
                    );
                })}
            </nav>
        </div>
    );
}
