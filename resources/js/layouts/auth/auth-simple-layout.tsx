import { Link } from '@inertiajs/react';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="flex min-h-svh flex-col items-center justify-center bg-[#f0f2f5] p-6 md:p-10 text-[#0d1c2e] font-sans relative overflow-hidden">
            {/* Abstract Background Shapes */}
            <div className="neo-bg-shape-1" aria-hidden="true" />
            <div className="neo-bg-shape-2" aria-hidden="true" />
            <div className="neo-bg-shape-3" aria-hidden="true" />

            <div className="w-full z-10 flex flex-col justify-center flex-1">
                <div className="flex flex-col items-center gap-6 sm:gap-8 w-full max-w-[450px] mx-auto">
                    <div className="flex flex-col items-center gap-3 sm:gap-4 text-center">
                        <Link href="/" className="flex flex-col items-center gap-2.5 sm:gap-3 text-center w-full">
                            <div className="w-16 h-16 sm:w-20 sm:h-20 neo-raised rounded-full flex items-center justify-center p-2 bg-[#f0f2f5]">
                                <img
                                    alt="Logo Kemdiktisaintek"
                                    className="w-full h-full object-contain rounded-full"
                                    src="/logo-kemdiktisaintek.webp"
                                />
                            </div>
                            <div>
                                <h1 className="text-[18px] leading-[24px] sm:text-[22px] sm:leading-[30px] font-bold text-[#067ac1] tracking-tight">
                                    Direktorat Sumber Daya
                                </h1>
                                <p className="text-[12px] leading-[16px] sm:text-[14px] sm:leading-[20px] text-[#404751] mt-0.5 font-normal">
                                    Kementerian Pendidikan Tinggi, Sains, dan Teknologi
                                </p>
                            </div>
                        </Link>
                    </div>

                    <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 border border-white/40 w-full">
                        <div className="flex items-start mb-6 relative">
                            <div className="shrink-0 -ml-2 -mt-1 relative z-10">
                                <Link
                                    href={home()}
                                    className="inline-flex w-10 h-10 items-center justify-center rounded-full bg-[#f0f2f5] text-[#404751] hover:text-[#067ac1] neo-raised hover:shadow-neo-subtle active:neo-recessed transition-all focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30"
                                    aria-label="Kembali ke Beranda"
                                >
                                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                        <path d="m12 19-7-7 7-7"/>
                                        <path d="M19 12H5"/>
                                    </svg>
                                </Link>
                            </div>
                            <div className="flex-1 space-y-1 pt-1 -ml-8 pr-2 text-center">
                                <h2 className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight">{title}</h2>
                                <p className="text-sm text-[#404751] px-4">
                                    {description}
                                </p>
                            </div>
                        </div>
                        {children}
                    </div>

                </div>
            </div>
            <div className="w-full text-center mt-6 z-10">
                <p className="text-[10px] sm:text-[11px] lg:text-[12px] tracking-[0.03em] font-medium text-[#404751]/70 whitespace-normal sm:whitespace-nowrap">
                    © 2026 Direktorat Sumber Daya - Kementerian Pendidikan Tinggi, Sains, dan Teknologi
                </p>
            </div>
        </div>
    );
}
