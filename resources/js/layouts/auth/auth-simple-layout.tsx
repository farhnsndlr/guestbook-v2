import { Link } from '@inertiajs/react';
import { InstitutionBrandHeader } from '@/components/institution-brand-header';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="relative flex min-h-svh flex-col items-center justify-center overflow-hidden bg-card p-6 font-sans text-foreground md:p-10">
            {/* Abstract Background Shapes */}
            <div className="neo-bg-shape-1" aria-hidden="true" />
            <div className="neo-bg-shape-2" aria-hidden="true" />
            <div className="neo-bg-shape-3" aria-hidden="true" />

            <div className="z-10 flex w-full flex-1 flex-col justify-center">
                <div className="mx-auto flex w-full max-w-[450px] flex-col items-center gap-5 sm:gap-6">
                    <Link
                        href="/"
                        className="block w-full rounded-xl focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <InstitutionBrandHeader
                            titleAs="h1"
                            size="md"
                            logoVariant="raised"
                        />
                    </Link>

                    <div className="neo-raised w-full rounded-2xl border border-border bg-card p-6 sm:rounded-3xl sm:p-8">
                        <div className="relative mb-6 flex items-start">
                            <div className="relative z-10 -mt-1 -ml-2 shrink-0">
                                <Link
                                    href={home()}
                                    className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex h-10 w-10 items-center justify-center rounded-full bg-card text-muted-foreground transition-all hover:text-primary focus:ring-2 focus:ring-ring focus:outline-none"
                                    aria-label="Kembali ke Beranda"
                                >
                                    <svg
                                        xmlns="http://www.w3.org/2000/svg"
                                        width="18"
                                        height="18"
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        strokeWidth="2.5"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                    >
                                        <path d="m12 19-7-7 7-7" />
                                        <path d="M19 12H5" />
                                    </svg>
                                </Link>
                            </div>
                            <div className="-ml-8 flex-1 space-y-1 pt-1 pr-2 text-center">
                                <h2 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                    {title}
                                </h2>
                                <p className="px-4 text-sm text-muted-foreground">
                                    {description}
                                </p>
                            </div>
                        </div>
                        {children}
                    </div>
                </div>
            </div>
            <div className="z-10 mt-6 w-full text-center">
                <p className="text-[10px] font-medium tracking-[0.03em] whitespace-normal text-muted-foreground/70 sm:text-[11px] sm:whitespace-nowrap lg:text-[12px]">
                    © 2026 Direktorat Sumber Daya - Kementerian Pendidikan
                    Tinggi, Sains, dan Teknologi
                </p>
            </div>
        </div>
    );
}
