import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import type { Auth } from '@/types/auth';

type Props = {
    isClosed: boolean;
    closedReason?: string | null;
    closedMessage?: string | null;
    scheduleSummary: string;
};

export default function Home({ isClosed, closedReason, closedMessage, scheduleSummary }: Props) {
    const { auth } = usePage<{ auth?: Auth }>().props;
    const [isClosedModalOpen, setIsClosedModalOpen] = useState(false);
    const [isRequirementModalOpen, setIsRequirementModalOpen] = useState(false);

    const isAuthenticated = Boolean(auth?.user);
    const appointmentHref = isAuthenticated ? '/dashboard' : '/janji-temu';

    const handleStartVisit = () => {
        if (isClosed) {
            setIsClosedModalOpen(true);
            return;
        }

        setIsRequirementModalOpen(true);
    };

    return (
        <div className="min-h-screen lg:h-screen lg:max-h-screen w-full flex flex-col justify-between relative bg-[#f0f2f5] text-[#0d1c2e] p-4 sm:p-6 md:p-8 lg:p-10 box-border overflow-y-auto lg:overflow-hidden select-none font-sans">
            <Head>
                <title>Portal Layanan Buku Tamu - Kemdiktisaintek</title>
                <link
                    rel="stylesheet"
                    href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0&display=swap"
                />
            </Head>

            {/* Abstract Background Shapes */}
            <div className="neo-bg-shape-1" aria-hidden="true" />
            <div className="neo-bg-shape-2" aria-hidden="true" />
            <div className="neo-bg-shape-3" aria-hidden="true" />

            <main className="flex-1 w-full max-w-[1100px] mx-auto flex flex-col justify-between z-10 relative h-full">
                {/* Section 1 & 2: Brand and Header */}
                <div className="flex flex-col items-center justify-center gap-3 sm:gap-4 md:gap-5 pt-1 w-full">
                    {/* Brand */}
                    <div className="flex flex-col items-center gap-2.5 sm:gap-3 text-center w-full">
                        <div className="w-16 h-16 sm:w-20 sm:h-20 lg:w-20 lg:h-20 neo-raised rounded-full flex items-center justify-center p-2 bg-[#f0f2f5]">
                            <img
                                alt="Logo Kemdiktisaintek"
                                className="w-full h-full object-contain rounded-full"
                                src="/logo-kemdiktisaintek.webp"
                            />
                        </div>
                        <div>
                            <h1 className="text-[18px] leading-[24px] sm:text-[22px] sm:leading-[30px] lg:text-[26px] lg:leading-[34px] font-bold text-[#067ac1] tracking-tight">
                                Direktorat Sumber Daya
                            </h1>
                            <p className="text-[12px] leading-[16px] sm:text-[14px] sm:leading-[20px] lg:text-[14px] text-[#404751] mt-0.5 font-normal">
                                Kementerian Pendidikan Tinggi, Sains, dan Teknologi
                            </p>
                        </div>
                    </div>

                    {/* Header Text */}
                    <div className="text-center max-w-xl mx-auto">
                        <h2 className="text-[20px] leading-[28px] sm:text-[26px] sm:leading-[34px] lg:text-[34px] lg:leading-[42px] font-bold text-[#0d1c2e] tracking-tight">
                            Portal Layanan Buku Tamu
                        </h2>
                        <p className="text-[12px] sm:text-[13px] lg:text-[14px] leading-relaxed text-[#404751] mt-1">
                            Portal Layanan buku tamu digital untuk Direktorat Sumber Daya, <br />Kementerian Pendidikan Tinggi, Sains, dan Teknologi
                        </p>
                    </div>
                </div>

                {/* Section 3: Service Cards */}
                <div className="flex flex-col md:flex-row gap-4 sm:gap-6 lg:gap-8 w-full justify-center items-stretch my-auto py-3 sm:py-4">
                    {/* Card 1: Kunjungan Langsung */}
                    <div className="flex-1 bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-5 sm:p-6 lg:p-7 flex flex-col justify-between border border-white/40 items-center text-center transition-transform duration-200 hover:-translate-y-0.5">
                        <div className="flex flex-col items-center">
                            <div className="w-12 h-12 sm:w-14 sm:h-14 lg:w-16 lg:h-16 neo-recessed rounded-full flex items-center justify-center mb-3 sm:mb-4 lg:mb-4 text-[#067ac1] mx-auto">
                                <span className="material-symbols-outlined !text-3xl sm:!text-4xl" data-icon="directions_walk">
                                    directions_walk
                                </span>
                            </div>
                            <h3 className="text-[16px] sm:text-[18px] lg:text-[20px] leading-snug font-semibold text-[#0d1c2e] mb-1.5 sm:mb-2">
                                Kunjungan Langsung
                            </h3>
                            <p className="text-[12px] sm:text-[13px] lg:text-[14px] leading-relaxed text-[#404751] mb-4 sm:mb-6">
                                Bagi pengunjung tanpa janji temu <br />atau kunjungan langsung ke lokasi.
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={handleStartVisit}
                            className="w-full inline-block text-center py-3 sm:py-3.5 lg:py-4 px-6 bg-[#067ac1] text-white neo-raised rounded-xl text-[11px] sm:text-[12px] leading-[16px] tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 uppercase"
                        >
                            Isi Buku Tamu
                        </button>
                    </div>

                    {/* Card 2: Janji Temu */}
                    <div className="flex-1 bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-5 sm:p-6 lg:p-7 flex flex-col justify-between border border-white/40 relative overflow-hidden items-center text-center transition-transform duration-200 hover:-translate-y-0.5">
                        <div className="absolute top-0 right-0 w-28 h-28 sm:w-32 sm:h-32 bg-[#fdab0c]/10 rounded-bl-full pointer-events-none" />
                        <div className="flex flex-col items-center">
                            <div className="w-12 h-12 sm:w-14 sm:h-14 lg:w-16 lg:h-16 neo-recessed rounded-full flex items-center justify-center mb-3 sm:mb-4 lg:mb-4 text-[#fdab0c] mx-auto">
                                <span className="material-symbols-outlined !text-3xl sm:!text-4xl" data-icon="calendar_month">
                                    calendar_month
                                </span>
                            </div>
                            <h3 className="text-[16px] sm:text-[18px] lg:text-[20px] leading-snug font-semibold text-[#0d1c2e] mb-1.5 sm:mb-2">
                                Janji Temu
                            </h3>
                            <p className="text-[12px] sm:text-[13px] lg:text-[14px] leading-relaxed text-[#404751] mb-4 sm:mb-6">
                                Bagi tamu yang telah memiliki jadwal pertemuan. Masuk untuk melihat detail jadwal, atau daftar untuk mengajukan janji temu baru.
                            </p>
                        </div>
                        <Link
                            href={appointmentHref}
                            className="w-full inline-block text-center py-3 sm:py-3.5 lg:py-4 px-6 bg-[#f0f2f5] text-[#067ac1] neo-raised rounded-xl text-[11px] sm:text-[12px] leading-[16px] tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 uppercase border border-white/50"
                        >
                            Masuk atau Daftar
                        </Link>
                    </div>
                </div>

                {/* Section 4: Timeline */}
                <div className="w-full py-3 sm:py-4">
                    <div className="flex items-center justify-between relative max-w-2xl mx-auto">
                        <div className="absolute top-1/2 left-0 w-full h-[2px] -translate-y-1/2 neo-recessed rounded-full bg-[#f0f2f5] z-0" />
                        <div className="relative z-10 flex flex-col items-center gap-1.5 sm:gap-2">
                            <div className="w-9 h-9 sm:w-11 sm:h-11 rounded-full neo-raised bg-[#f0f2f5] flex items-center justify-center border border-white/50 text-[#067ac1]">
                                <span className="material-symbols-outlined !text-lg sm:!text-xl" data-icon="touch_app">
                                    touch_app
                                </span>
                            </div>
                            <span className="text-[10px] sm:text-[11px] lg:text-[12px] leading-tight tracking-[0.03em] font-semibold text-[#404751] text-center">
                                Pilih Keperluan
                            </span>
                        </div>
                        <div className="relative z-10 flex flex-col items-center gap-1.5 sm:gap-2">
                            <div className="w-9 h-9 sm:w-11 sm:h-11 rounded-full neo-raised bg-[#f0f2f5] flex items-center justify-center border border-white/50 text-[#067ac1]">
                                <span className="material-symbols-outlined !text-lg sm:!text-xl" data-icon="verified_user">
                                    verified_user
                                </span>
                            </div>
                            <span className="text-[10px] sm:text-[11px] lg:text-[12px] leading-tight tracking-[0.03em] font-semibold text-[#404751] text-center">
                                Verifikasi
                            </span>
                        </div>
                        <div className="relative z-10 flex flex-col items-center gap-1.5 sm:gap-2">
                            <div className="w-9 h-9 sm:w-11 sm:h-11 rounded-full neo-raised bg-[#f0f2f5] flex items-center justify-center border border-white/50 text-[#067ac1]">
                                <span className="material-symbols-outlined !text-lg sm:!text-xl" data-icon="support_agent">
                                    support_agent
                                </span>
                            </div>
                            <span className="text-[10px] sm:text-[11px] lg:text-[12px] leading-tight tracking-[0.03em] font-semibold text-[#404751] text-center">
                                Pelayanan
                            </span>
                        </div>
                        <div className="relative z-10 flex flex-col items-center gap-1.5 sm:gap-2">
                            <div className="w-9 h-9 sm:w-11 sm:h-11 rounded-full neo-raised bg-[#f0f2f5] flex items-center justify-center border border-white/50 text-[#fdab0c]">
                                <span className="material-symbols-outlined !text-lg sm:!text-xl" data-icon="thumb_up">
                                    thumb_up
                                </span>
                            </div>
                            <span className="text-[10px] sm:text-[11px] lg:text-[12px] leading-tight tracking-[0.03em] font-semibold text-[#404751] text-center">
                                Umpan Balik
                            </span>
                        </div>
                    </div>
                </div>

                {/* Section 5: Footer */}
                <footer className="w-full text-center pt-4 sm:pt-6 pb-2 sm:pb-3">
                    <p className="text-[10px] sm:text-[11px] lg:text-[12px] tracking-[0.03em] font-medium text-[#404751]/70">
                        © 2026 Direktorat Sumber Daya - Kementerian Pendidikan Tinggi, Sains, dan Teknologi                    </p>
                </footer>
            </main>

            <Dialog open={isRequirementModalOpen} onOpenChange={setIsRequirementModalOpen}>
                <DialogContent className="max-w-[420px] rounded-2xl border border-white/60 bg-[#f8f9ff] p-6 text-[#0d1c2e] shadow-[0_8px_24px_rgba(15,23,42,0.08)] sm:p-8">
                    <DialogHeader className="space-y-2 text-center sm:text-center">
                        <DialogTitle className="text-[20px] font-bold text-[#00609b]">Persyaratan Kunjungan</DialogTitle>
                        <DialogDescription className="text-[14px] leading-relaxed text-[#404751]">
                            Kunjungan langsung memerlukan surat tugas. Pastikan Anda telah memiliki dan mempersiapkan dokumen surat tugas sebelum melanjutkan pendaftaran.
                        </DialogDescription>
                    </DialogHeader>
                    <p className="text-center text-[13px] leading-relaxed text-[#404751]/80">
                        Jika Anda tidak memiliki surat tugas, silakan mendatangi Front Desk di lantai utama gedung untuk mendapatkan informasi lebih lanjut.
                    </p>
                    <DialogFooter className="mt-3 w-full gap-3 sm:flex-row">
                        <button
                            type="button"
                            onClick={() => setIsRequirementModalOpen(false)}
                            className="flex-1 rounded-lg border border-white/70 bg-[#f8f9ff] px-4 py-2.5 text-[14px] font-semibold text-[#00609b] shadow-[2px_2px_5px_#d1d9e6,-2px_-2px_5px_#ffffff] transition-all duration-200"
                        >
                            Kembali
                        </button>
                        <button
                            type="button"
                            onClick={() => router.visit('/guestbook')}
                            className="flex-1 rounded-lg bg-[#067ac1] px-4 py-2.5 text-[14px] font-semibold text-white shadow-[2px_2px_5px_#045282] transition-all duration-200 hover:bg-[#00609b] active:shadow-inner"
                        >
                            Saya Memiliki Surat Tugas
                        </button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog open={isClosedModalOpen} onOpenChange={setIsClosedModalOpen}>
                <DialogContent className="bg-[#f8f9ff] rounded-2xl border border-white/60 p-6 sm:p-8 max-w-[420px] text-[#0d1c2e] shadow-[0_8px_24px_rgba(15,23,42,0.08)]">
                    <div className="flex flex-col items-center text-center">
                        <div className="size-12 rounded-full bg-[#f0f2f5] border border-white/70 shadow-[2px_2px_6px_#d1d9e6,-2px_-2px_6px_#ffffff] p-2 flex items-center justify-center mb-4 text-[#ba1a1a]">
                            <span className="material-symbols-outlined text-2xl">event_busy</span>
                        </div>
                        <DialogHeader className="flex flex-col items-center text-center space-y-2">
                            <DialogTitle className="text-[20px] font-bold text-[#00609b]">Layanan Kunjungan Ditutup</DialogTitle>
                            <DialogDescription className="text-[14px] text-[#404751] leading-relaxed">{closedReason}</DialogDescription>
                        </DialogHeader>
                        <div className="w-full bg-[#f0f2f5] border border-white/80 shadow-[inset_1px_1px_3px_#d1d9e6,inset_-1px_-1px_3px_#ffffff] rounded-xl p-3.5 mt-4 text-left">
                            <span className="text-[11px] font-semibold text-[#00609b] uppercase tracking-wider block mb-1.5">Jadwal Layanan</span>
                            <p className="text-center text-[13px] font-semibold text-[#067ac1]">{scheduleSummary}</p>
                        </div>
                        <p className="text-[12px] text-[#404751]/80 mt-4 leading-relaxed">{closedMessage}</p>
                        <DialogFooter className="mt-6 w-full flex flex-row justify-center gap-3">
                            <button type="button" onClick={() => setIsClosedModalOpen(false)} className="flex-1 bg-[#f8f9ff] text-[#00609b] rounded-lg border border-white/70 shadow-[2px_2px_5px_#d1d9e6,-2px_-2px_5px_#ffffff] py-2.5 px-4 font-semibold text-[14px]">
                                Kembali
                            </button>
                            <button type="button" onClick={() => router.visit('/janji-temu')} className="flex-1 bg-[#067ac1] text-white rounded-lg shadow-[2px_2px_5px_#045282] py-2.5 px-4 font-semibold text-[14px] hover:bg-[#00609b] active:shadow-inner">
                                Ajukan Janji Temu
                            </button>
                        </DialogFooter>
                    </div>
                </DialogContent>
            </Dialog>
        </div>
    );
}
