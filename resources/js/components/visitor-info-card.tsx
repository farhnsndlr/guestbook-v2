import { Link } from '@inertiajs/react';
import { ArrowUpRight, User } from 'lucide-react';
import type { ReactNode } from 'react';

type Props = {
    visitorName: string;
    href: string | null;
    canView: boolean;
    children: ReactNode;
    email?: string | null;
};

export function VisitorInfoCard({
    visitorName,
    href,
    canView,
    children,
    email,
}: Props) {
    const content = (
        <>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                <h2 className="flex min-w-0 items-center gap-2 text-sm font-semibold text-foreground">
                    <User className="size-4 shrink-0 text-primary" />
                    Informasi Pengunjung
                </h2>
                {canView && href ? (
                    <span className="inline-flex shrink-0 items-center gap-1 text-xs font-semibold text-primary">
                        Lihat Detail
                        <ArrowUpRight className="size-3.5" aria-hidden="true" />
                    </span>
                ) : null}
            </div>
            {children}
        </>
    );

    if (!canView || !href) {
        return (
            <section className="neo-subtle rounded-xl bg-card p-5">
                {content}
            </section>
        );
    }

    return (
        <section>
            <Link
                href={href}
                aria-label={`Lihat detail pengunjung ${visitorName}`}
                className="neo-subtle hover:neo-raised active:neo-recessed block cursor-pointer rounded-xl bg-card p-5 transition-[box-shadow,transform,color] hover:text-primary focus-visible:ring-2 focus-visible:ring-primary/40 focus-visible:ring-offset-2 focus-visible:outline-none"
            >
                {content}
            </Link>
            {email ? (
                <a
                    href={`mailto:${email}?subject=${encodeURIComponent('Tindak Lanjut Layanan Ditdaya')}`}
                    className="neo-raised active:neo-recessed mt-2 inline-flex h-9 items-center rounded-lg px-3 text-xs font-semibold text-primary"
                    aria-label={`Kirim email kepada ${visitorName}`}
                >
                    Kirim Email
                </a>
            ) : null}
        </section>
    );
}
