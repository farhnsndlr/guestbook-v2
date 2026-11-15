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
        <div className="relative box-border flex min-h-dvh w-full flex-col overflow-hidden bg-background px-4 py-6 font-sans text-foreground sm:px-6 sm:py-8 lg:px-10">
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

            <main className="portal-enter relative z-10 mx-auto my-auto flex w-full max-w-[1100px] shrink-0 flex-col">
                {/* Section 1 & 2: Brand and Header */}
                <header className="flex w-full flex-col items-center justify-center gap-3 text-center">
                    <div className="flex w-full flex-col items-center gap-2 text-center">
                        <div className="flex h-16 w-16 items-center justify-center p-2 sm:h-20 sm:w-20">
                            <img
                                alt="Logo Kemdiktisaintek"
                                className="h-full w-full rounded-full object-contain"
                                src="/logo-kemdiktisaintek.webp"
                            />
                        </div>
                        <div>
                            <p className="text-xs leading-5 font-medium text-muted-foreground sm:text-sm">
                                Direktorat Jenderal Pendidikan Tinggi
                            </p>
                            <h1 className="mt-1 text-lg leading-6 font-bold tracking-tight text-primary sm:text-2xl sm:leading-8">
                                Direktorat Sumber Daya
                            </h1>
                            <p className="mt-1 text-xs leading-5 text-muted-foreground sm:text-sm">
                                Kementerian Pendidikan Tinggi, Sains, dan
                                Teknologi
                            </p>
                        </div>
                    </div>
                    <div className="mx-auto max-w-xl text-center">
                        <h2 className="text-xl leading-7 font-bold tracking-tight text-foreground sm:text-3xl sm:leading-10">
                            Portal Layanan Buku Tamu
                        </h2>
                        <p className="mt-2 text-xs leading-relaxed text-muted-foreground sm:text-sm">
                            Portal layanan buku tamu digital untuk Direktorat
                            Sumber Daya, Kementerian Pendidikan Tinggi, Sains,
                            dan Teknologi
                        </p>
                    </div>
                </header>

                <section
                    aria-label="Pilihan layanan"
                    className="mt-4 grid w-full grid-cols-1 items-stretch gap-4 sm:mt-6 sm:gap-6 md:grid-cols-2 lg:gap-8"
                >
                    <article className="neo-sunken flex min-h-full flex-col items-center justify-between rounded-2xl bg-background p-5 text-center sm:p-7">
                        <div className="flex flex-col items-center">
                            <div className="neo-raised mx-auto mb-4 flex size-14 items-center justify-center rounded-full bg-background text-primary sm:size-16">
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
                            <p className="mb-6 text-xs leading-relaxed text-muted-foreground sm:text-sm">
                                Bagi pengunjung tanpa janji temu atau kunjungan
                                langsung ke lokasi.
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={handleStartVisit}
                            className="neo-raised active:neo-recessed transition-neo min-h-11 w-full rounded-xl bg-primary px-6 py-3 text-center text-xs leading-4 font-semibold tracking-[0.05em] text-primary-foreground uppercase hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                        >
                            Isi Buku Tamu
                        </button>
                    </article>
                    <article className="neo-sunken relative flex min-h-full flex-col items-center justify-between overflow-hidden rounded-2xl bg-background p-5 text-center sm:p-7">
                        <div className="flex flex-col items-center">
                            <div className="neo-raised mx-auto mb-4 flex size-14 items-center justify-center rounded-full bg-background text-[#fdab0c] sm:size-16">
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
                            <p className="mb-6 text-xs leading-relaxed text-muted-foreground sm:text-sm">
                                Bagi tamu yang telah memiliki jadwal pertemuan.
                                Masuk untuk melihat detail jadwal, atau daftar
                                untuk mengajukan janji temu baru.
                            </p>
                        </div>
                        <Link
                            href={appointmentHref}
                            className="neo-raised active:neo-recessed transition-neo flex min-h-11 w-full items-center justify-center rounded-xl bg-background px-6 py-3 text-center text-xs leading-4 font-semibold tracking-[0.05em] text-primary uppercase hover:text-primary/80 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
                        >
                            Masuk atau Daftar
                        </Link>
                    </article>
                </section>

                <section
                    aria-label="Tahapan layanan"
                    className="mt-8 w-full sm:mt-9 lg:mt-10"
                >
                    <div className="mx-auto grid w-full max-w-2xl grid-cols-4 gap-x-1 sm:gap-x-4">
                        {[
                            ['touch_app', 'Pilih Keperluan', 'text-primary'],
                            ['verified_user', 'Verifikasi', 'text-primary'],
                            ['support_agent', 'Pelayanan', 'text-primary'],
                            ['thumb_up', 'Umpan Balik', 'text-[#fdab0c]'],
                        ].map(([icon, label, color], index) => (
                            <div
                                key={label}
                                className={`relative flex min-w-0 flex-col items-center gap-1.5 px-0.5 sm:gap-2 ${index < 3 ? "after:absolute after:top-3 after:left-[calc(50%+0.9rem)] after:h-px after:w-[calc(100%-1.8rem)] after:bg-muted-foreground/30 after:content-[''] sm:after:top-4 sm:after:left-[calc(50%+1.25rem)] sm:after:w-[calc(100%-2.5rem)]" : ''}`}
                            >
                                <span
                                    className={`material-symbols-outlined !text-2xl sm:!text-3xl ${color}`}
                                    aria-hidden="true"
                                >
                                    {icon}
                                </span>
                                <span className="w-full text-center text-[9px] leading-[1.25] font-semibold break-words text-foreground min-[375px]:text-[10px] sm:text-xs sm:tracking-[0.03em]">
                                    {label}
                                </span>
                            </div>
                        ))}
                    </div>
                </section>

                <footer className="mt-9 w-full pb-2 text-center sm:mt-10 lg:mt-11">
                    <p className="text-[10px] font-medium tracking-[0.03em] text-[#404751]/70 sm:text-[11px] lg:text-[12px]">
                        {'\u00A9'} 2026 Direktorat Sumber Daya - Kementerian
                        Pendidikan Tinggi, Sains, dan Teknologi{' '}
                    </p>
                </footer>
            </main>

            <Dialog
                open={isRequirementModalOpen}
                onOpenChange={setIsRequirementModalOpen}
            >
                <DialogContent className="max-w-[420px] rounded-2xl border border-white/40 bg-background p-6 text-foreground sm:p-8">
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
                            className="neo-recessed flex-1 rounded-xl border border-white/40 bg-background px-4 py-2.5 text-[14px] font-semibold text-primary transition-[color,background-color,box-shadow] duration-150"
                        >
                            Kembali
                        </button>
                        <button
                            type="button"
                            onClick={() => router.visit('/guestbook')}
                            className="neo-raised active:neo-recessed flex-1 rounded-xl bg-primary px-4 py-2.5 text-[14px] font-semibold text-primary-foreground transition-[color,background-color,box-shadow] duration-150 hover:bg-primary/90"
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
                <DialogContent className="max-w-[420px] rounded-2xl border border-white/40 bg-background p-6 text-foreground sm:p-8">
                    <div className="flex flex-col items-center text-center">
                        <div className="neo-subtle mb-4 flex size-12 items-center justify-center rounded-full border border-white/70 bg-[#f0f2f5] p-2 text-[#ba1a1a]">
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
                        <div className="neo-sunken mt-4 w-full rounded-xl border border-white/40 bg-background p-3.5 text-left">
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
                                className="neo-recessed flex-1 rounded-xl border border-white/40 bg-background px-4 py-2.5 text-[14px] font-semibold text-primary"
                            >
                                Kembali
                            </button>
                            <button
                                type="button"
                                onClick={() => router.visit('/janji-temu')}
                                className="neo-raised active:neo-recessed flex-1 rounded-xl bg-primary px-4 py-2.5 text-[14px] font-semibold text-primary-foreground hover:bg-primary/90"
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
