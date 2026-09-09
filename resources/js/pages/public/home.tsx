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

export default function Home({
    isClosed,
    closedReason,
    closedMessage,
    scheduleSummary,
}: Props) {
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
        <div className="relative box-border flex min-h-screen w-full flex-col justify-between overflow-y-auto bg-[#f0f2f5] p-4 font-sans text-[#0d1c2e] select-none sm:p-6 md:p-8 lg:h-screen lg:max-h-screen lg:overflow-hidden lg:p-10">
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

            <main className="relative z-10 mx-auto flex h-full w-full max-w-[1100px] flex-1 flex-col justify-between">
                {/* Section 1 & 2: Brand and Header */}
                <div className="flex w-full flex-col items-center justify-center gap-3 pt-1 sm:gap-4 md:gap-5">
                    {/* Brand */}
                    <div className="flex w-full flex-col items-center gap-2.5 text-center sm:gap-3">
                        <div className="neo-raised flex h-16 w-16 items-center justify-center rounded-full bg-[#f0f2f5] p-2 sm:h-20 sm:w-20 lg:h-20 lg:w-20">
                            <img
                                alt="Logo Kemdiktisaintek"
                                className="h-full w-full rounded-full object-contain"
                                src="/logo-kemdiktisaintek.webp"
                            />
                        </div>
                        <div>
                            <h1 className="text-[18px] leading-[24px] font-bold tracking-tight text-[#067ac1] sm:text-[22px] sm:leading-[30px] lg:text-[26px] lg:leading-[34px]">
                                Direktorat Sumber Daya
                            </h1>
                            <p className="mt-0.5 text-[12px] leading-[16px] font-normal text-[#404751] sm:text-[14px] sm:leading-[20px] lg:text-[14px]">
                                Kementerian Pendidikan Tinggi, Sains, dan
                                Teknologi
                            </p>
                        </div>
                    </div>

                    {/* Header Text */}
                    <div className="mx-auto max-w-xl text-center">
                        <h2 className="text-[20px] leading-[28px] font-bold tracking-tight text-[#0d1c2e] sm:text-[26px] sm:leading-[34px] lg:text-[34px] lg:leading-[42px]">
                            Portal Layanan Buku Tamu
                        </h2>
                        <p className="mt-1 text-[12px] leading-relaxed text-[#404751] sm:text-[13px] lg:text-[14px]">
                            Portal Layanan buku tamu digital untuk Direktorat
                            Sumber Daya, <br />
                            Kementerian Pendidikan Tinggi, Sains, dan Teknologi
                        </p>
                    </div>
                </div>

                {/* Section 3: Service Cards */}
                <div className="my-auto flex w-full flex-col items-stretch justify-center gap-4 py-3 sm:gap-6 sm:py-4 md:flex-row lg:gap-8">
                    {/* Card 1: Kunjungan Langsung */}
                    <div className="neo-raised flex flex-1 flex-col items-center justify-between rounded-2xl border border-white/40 bg-[#f0f2f5] p-5 text-center transition-transform duration-200 hover:-translate-y-0.5 sm:rounded-3xl sm:p-6 lg:p-7">
                        <div className="flex flex-col items-center">
                            <div className="neo-recessed mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full text-[#067ac1] sm:mb-4 sm:h-14 sm:w-14 lg:mb-4 lg:h-16 lg:w-16">
                                <span
                                    className="material-symbols-outlined !text-3xl sm:!text-4xl"
                                    data-icon="directions_walk"
                                >
                                    directions_walk
                                </span>
                            </div>
                            <h3 className="mb-1.5 text-[16px] leading-snug font-semibold text-[#0d1c2e] sm:mb-2 sm:text-[18px] lg:text-[20px]">
                                Kunjungan Langsung
                            </h3>
                            <p className="mb-4 text-[12px] leading-relaxed text-[#404751] sm:mb-6 sm:text-[13px] lg:text-[14px]">
                                Bagi pengunjung tanpa janji temu <br />
                                atau kunjungan langsung ke lokasi.
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={handleStartVisit}
                            className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-block w-full rounded-xl bg-[#067ac1] px-6 py-3 text-center text-[11px] leading-[16px] font-semibold tracking-[0.05em] text-white uppercase transition-all duration-200 sm:py-3.5 sm:text-[12px] lg:py-4"
                        >
                            Isi Buku Tamu
                        </button>
                    </div>

                    {/* Card 2: Janji Temu */}
                    <div className="neo-raised relative flex flex-1 flex-col items-center justify-between overflow-hidden rounded-2xl border border-white/40 bg-[#f0f2f5] p-5 text-center transition-transform duration-200 hover:-translate-y-0.5 sm:rounded-3xl sm:p-6 lg:p-7">
                        <div className="pointer-events-none absolute top-0 right-0 h-28 w-28 rounded-bl-full bg-[#fdab0c]/10 sm:h-32 sm:w-32" />
                        <div className="flex flex-col items-center">
                            <div className="neo-recessed mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full text-[#fdab0c] sm:mb-4 sm:h-14 sm:w-14 lg:mb-4 lg:h-16 lg:w-16">
                                <span
                                    className="material-symbols-outlined !text-3xl sm:!text-4xl"
                                    data-icon="calendar_month"
                                >
                                    calendar_month
                                </span>
                            </div>
                            <h3 className="mb-1.5 text-[16px] leading-snug font-semibold text-[#0d1c2e] sm:mb-2 sm:text-[18px] lg:text-[20px]">
                                Janji Temu
                            </h3>
                            <p className="mb-4 text-[12px] leading-relaxed text-[#404751] sm:mb-6 sm:text-[13px] lg:text-[14px]">
                                Bagi tamu yang telah memiliki jadwal pertemuan.
                                Masuk untuk melihat detail jadwal, atau daftar
                                untuk mengajukan janji temu baru.
                            </p>
                        </div>
                        <Link
                            href={appointmentHref}
                            className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-block w-full rounded-xl border border-white/50 bg-[#f0f2f5] px-6 py-3 text-center text-[11px] leading-[16px] font-semibold tracking-[0.05em] text-[#067ac1] uppercase transition-all duration-200 sm:py-3.5 sm:text-[12px] lg:py-4"
                        >
                            Masuk atau Daftar
                        </Link>
                    </div>
                </div>

                {/* Section 4: Timeline */}
                <div className="w-full py-3 sm:py-4">
                    <div className="relative mx-auto flex max-w-2xl items-center justify-between">
                        <div className="neo-recessed absolute top-1/2 left-0 z-0 h-[2px] w-full -translate-y-1/2 rounded-full bg-[#f0f2f5]" />
                        <div className="relative z-10 flex flex-col items-center gap-1.5 sm:gap-2">
                            <div className="neo-raised flex h-9 w-9 items-center justify-center rounded-full border border-white/50 bg-[#f0f2f5] text-[#067ac1] sm:h-11 sm:w-11">
                                <span
                                    className="material-symbols-outlined !text-lg sm:!text-xl"
                                    data-icon="touch_app"
                                >
                                    touch_app
                                </span>
                            </div>
                            <span className="text-center text-[10px] leading-tight font-semibold tracking-[0.03em] text-[#404751] sm:text-[11px] lg:text-[12px]">
                                Pilih Keperluan
                            </span>
                        </div>
                        <div className="relative z-10 flex flex-col items-center gap-1.5 sm:gap-2">
                            <div className="neo-raised flex h-9 w-9 items-center justify-center rounded-full border border-white/50 bg-[#f0f2f5] text-[#067ac1] sm:h-11 sm:w-11">
                                <span
                                    className="material-symbols-outlined !text-lg sm:!text-xl"
                                    data-icon="verified_user"
                                >
                                    verified_user
                                </span>
                            </div>
                            <span className="text-center text-[10px] leading-tight font-semibold tracking-[0.03em] text-[#404751] sm:text-[11px] lg:text-[12px]">
                                Verifikasi
                            </span>
                        </div>
                        <div className="relative z-10 flex flex-col items-center gap-1.5 sm:gap-2">
                            <div className="neo-raised flex h-9 w-9 items-center justify-center rounded-full border border-white/50 bg-[#f0f2f5] text-[#067ac1] sm:h-11 sm:w-11">
                                <span
                                    className="material-symbols-outlined !text-lg sm:!text-xl"
                                    data-icon="support_agent"
                                >
                                    support_agent
                                </span>
                            </div>
                            <span className="text-center text-[10px] leading-tight font-semibold tracking-[0.03em] text-[#404751] sm:text-[11px] lg:text-[12px]">
                                Pelayanan
                            </span>
                        </div>
                        <div className="relative z-10 flex flex-col items-center gap-1.5 sm:gap-2">
                            <div className="neo-raised flex h-9 w-9 items-center justify-center rounded-full border border-white/50 bg-[#f0f2f5] text-[#fdab0c] sm:h-11 sm:w-11">
                                <span
                                    className="material-symbols-outlined !text-lg sm:!text-xl"
                                    data-icon="thumb_up"
                                >
                                    thumb_up
                                </span>
                            </div>
                            <span className="text-center text-[10px] leading-tight font-semibold tracking-[0.03em] text-[#404751] sm:text-[11px] lg:text-[12px]">
                                Umpan Balik
                            </span>
                        </div>
                    </div>
                </div>

                {/* Section 5: Footer */}
                <footer className="w-full pt-4 pb-2 text-center sm:pt-6 sm:pb-3">
                    <p className="text-[10px] font-medium tracking-[0.03em] text-[#404751]/70 sm:text-[11px] lg:text-[12px]">
                        © 2026 Direktorat Sumber Daya - Kementerian Pendidikan
                        Tinggi, Sains, dan Teknologi{' '}
                    </p>
                </footer>
            </main>

            <Dialog
                open={isRequirementModalOpen}
                onOpenChange={setIsRequirementModalOpen}
            >
                <DialogContent className="max-w-[420px] rounded-2xl border border-white/60 bg-[#f8f9ff] p-6 text-[#0d1c2e] shadow-[0_8px_24px_rgba(15,23,42,0.08)] sm:p-8">
                    <DialogHeader className="space-y-2 text-center sm:text-center">
                        <DialogTitle className="text-[20px] font-bold text-[#00609b]">
                            Persyaratan Kunjungan
                        </DialogTitle>
                        <DialogDescription className="text-[14px] leading-relaxed text-[#404751]">
                            Kunjungan langsung memerlukan surat tugas. Pastikan
                            Anda telah memiliki dan mempersiapkan dokumen surat
                            tugas sebelum melanjutkan pendaftaran.
                        </DialogDescription>
                    </DialogHeader>
                    <p className="text-center text-[13px] leading-relaxed text-[#404751]/80">
                        Jika Anda tidak memiliki surat tugas, silakan mendatangi
                        Front Desk di lantai utama gedung untuk mendapatkan
                        informasi lebih lanjut.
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

            <Dialog
                open={isClosedModalOpen}
                onOpenChange={setIsClosedModalOpen}
            >
                <DialogContent className="max-w-[420px] rounded-2xl border border-white/60 bg-[#f8f9ff] p-6 text-[#0d1c2e] shadow-[0_8px_24px_rgba(15,23,42,0.08)] sm:p-8">
                    <div className="flex flex-col items-center text-center">
                        <div className="mb-4 flex size-12 items-center justify-center rounded-full border border-white/70 bg-[#f0f2f5] p-2 text-[#ba1a1a] shadow-[2px_2px_6px_#d1d9e6,-2px_-2px_6px_#ffffff]">
                            <span className="material-symbols-outlined text-2xl">
                                event_busy
                            </span>
                        </div>
                        <DialogHeader className="flex flex-col items-center space-y-2 text-center">
                            <DialogTitle className="text-[20px] font-bold text-[#00609b]">
                                Layanan Kunjungan Ditutup
                            </DialogTitle>
                            <DialogDescription className="text-[14px] leading-relaxed text-[#404751]">
                                {closedReason}
                            </DialogDescription>
                        </DialogHeader>
                        <div className="mt-4 w-full rounded-xl border border-white/80 bg-[#f0f2f5] p-3.5 text-left shadow-[inset_1px_1px_3px_#d1d9e6,inset_-1px_-1px_3px_#ffffff]">
                            <span className="mb-1.5 block text-[11px] font-semibold tracking-wider text-[#00609b] uppercase">
                                Jadwal Layanan
                            </span>
                            <p className="text-center text-[13px] font-semibold text-[#067ac1]">
                                {scheduleSummary}
                            </p>
                        </div>
                        <p className="mt-4 text-[12px] leading-relaxed text-[#404751]/80">
                            {closedMessage}
                        </p>
                        <DialogFooter className="mt-6 flex w-full flex-row justify-center gap-3">
                            <button
                                type="button"
                                onClick={() => setIsClosedModalOpen(false)}
                                className="flex-1 rounded-lg border border-white/70 bg-[#f8f9ff] px-4 py-2.5 text-[14px] font-semibold text-[#00609b] shadow-[2px_2px_5px_#d1d9e6,-2px_-2px_5px_#ffffff]"
                            >
                                Kembali
                            </button>
                            <button
                                type="button"
                                onClick={() => router.visit('/janji-temu')}
                                className="flex-1 rounded-lg bg-[#067ac1] px-4 py-2.5 text-[14px] font-semibold text-white shadow-[2px_2px_5px_#045282] hover:bg-[#00609b] active:shadow-inner"
                            >
                                Ajukan Janji Temu
                            </button>
                        </DialogFooter>
                    </div>
                </DialogContent>
            </Dialog>
        </div>
    );
}
