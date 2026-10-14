import { Head, Link, useForm } from '@inertiajs/react';
import {
    Calendar,
    CalendarPlus,
    CheckCircle,
    Clock,
    FileText,
    Lock,
    Upload,
    X,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { DateTimePicker } from '@/components/ui/date-time-picker';
import { Spinner } from '@/components/ui/spinner';
import VisitorConfirmModal from '@/components/visitor-confirm-modal';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import { store } from '@/routes/appointments';
import type { Service, Visitor } from '@/types';

type Props = {
    services: Service[];
    visitor: Visitor;
    isBreak?: boolean;
    breakMessage?: string;
    isClosed?: boolean;
    closedReason?: string | null;
    closedMessage?: string | null;
    isUnavailable?: boolean;
    unavailableTitle?: string;
    unavailableDescription?: string;
    scheduleSummary?: string;
    serverTime?: string;
};

export default function CreateVisitorAppointment({
    services,
    visitor,
    isBreak = false,
    breakMessage = '',
    isUnavailable = false,
    unavailableTitle = 'Layanan Janji Temu Sedang Tidak Tersedia',
    unavailableDescription = 'Pengajuan janji temu hanya dapat dilakukan pada jam layanan aktif.',
    scheduleSummary = 'Senin–Kamis, 08.00–16.00 WIB',
    serverTime,
}: Props) {
    const { data, setData, post, processing, errors, clearErrors } = useForm<{
        service_id: string;
        scheduled_at: string;
        purpose: string;
        description: string;
        letter: File | null;
    }>({
        service_id: '',
        scheduled_at: '',
        purpose: '',
        description: '',
        letter: null,
    });
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [successOpen, setSuccessOpen] = useState(false);
    const [letterFile, setLetterFile] = useState<File | null>(null);
    const [letterError, setLetterError] = useState<string | null>(null);
    const [serverError, setServerError] = useState<string | null>(null);
    const selectedService = services.find((s) => s.id === data.service_id);
    const isScheduledAtValid = useMemo(() => {
        if (!data.scheduled_at) {
            return false;
        }

        const [d, t] = data.scheduled_at.replace(' ', 'T').split('T');

        if (!d) {
            return false;
        }

        const [y, m, day] = d.split('-').map(Number);

        if (isNaN(y) || isNaN(m) || isNaN(day)) {
            return false;
        }

        const date = new Date(y, m - 1, day);
        const dayOfWeek = date.getDay();

        // 1 (Monday) to 4 (Thursday)
        if (dayOfWeek < 1 || dayOfWeek > 4) {
            return false;
        }

        // If time is provided, check operating hours (08:00 - 16:00) and break time (12:00 - 13:00)
        if (t) {
            const [hours, minutes] = t.split(':').map(Number);

            if (!isNaN(hours) && !isNaN(minutes)) {
                const totalMinutes = hours * 60 + minutes;

                if (totalMinutes < 480 || totalMinutes > 960) {
                    return false;
                }

                if (totalMinutes >= 720 && totalMinutes < 780) {
                    return false;
                }
            }
        }

        return true;
    }, [data.scheduled_at]);

    const isFormValid =
        data.service_id !== '' &&
        data.scheduled_at !== '' &&
        isScheduledAtValid &&
        letterFile !== null;
    const formatDateTime = (iso: string) => {
        if (!iso) {
return '';
}

        const d = new Date(iso);

        if (isNaN(d.getTime())) {
return iso;
}

        return d.toLocaleDateString('id-ID', {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    };
    const handleOpenConfirm = (e: React.FormEvent) => {
        e.preventDefault();

        if (!isFormValid) {
            return;
        }

        setServerError(null);
        setConfirmOpen(true);
    };
    const handleConfirmSubmit = () => {
        setConfirmOpen(false);

        if (letterFile) {
            setData('letter', letterFile as any);
        }

        post(store().url, {
            forceFormData: true,
            onSuccess: () => {
                setSuccessOpen(true);
            },
            onError: (err) => {
                const msg =
                    err.error ??
                    'Terjadi kendala saat mengajukan janji temu. Silakan coba lagi.';
                setServerError(
                    typeof msg === 'string'
                        ? msg
                        : Object.values(err).flat().join(' '),
                );
            },
            preserveScroll: true,
        });
    };
    const validateLetterFile = (file: File): string | null => {
        if (file.type !== 'application/pdf') {
return 'File harus berformat PDF.';
}

        if (file.size > 10 * 1024 * 1024) {
return 'Ukuran file maksimal 10 MB.';
}

        return null;
    };
    const handleLetterSelect = (e: React.ChangeEvent<HTMLInputElement>) => {
        const file = e.target.files?.[0];

        if (!file) {
return;
}

        const err = validateLetterFile(file);

        if (err) {
            setLetterError(err);

            return;
        }

        setLetterError(null);
        setLetterFile(file);
        e.target.value = '';
    };
    const handleRemoveLetter = () => {
        setLetterFile(null);
        setLetterError(null);
    };
    const formatFileSize = (bytes: number) => {
        if (bytes < 1024) {
return bytes + ' B';
}

        if (bytes < 1024 * 1024) {
return (bytes / 1024).toFixed(1) + ' KB';
}

        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    };
    // Map backend English errors to Indonesian
    const translatedErrors = useMemo(() => {
        const result: Record<string, string> = {};

        for (const [key, msg] of Object.entries(errors)) {
            const m = String(msg);

            if (key === 'letter') {
result[key] = 'Surat tugas wajib dilampirkan.';
} else if (m.includes('required')) {
result[key] = 'Kolom ini wajib diisi.';
} else if (m.includes('after:now')) {
result[key] =
                    'Jadwal pertemuan harus berada di masa mendatang.';
} else {
result[key] = m;
}
        }

        return result;
    }, [errors]);

    return (
        <VisitorDashboardLayout>
            <Head title={isUnavailable ? unavailableTitle : 'Ajukan Janji Temu'} />
            {/* Success Modal */}
            <VisitorConfirmModal
                open={successOpen}
                onClose={() => setSuccessOpen(false)}
                title="Pengajuan Berhasil"
                description="Pengajuan janji temu Anda telah berhasil dikirim dan sedang menunggu verifikasi."
                dismissOnly
                dismissLabel="Tutup"
                icon={
                    <CheckCircle
                        className="h-8 w-8 sm:h-10 sm:w-10"
                        strokeWidth={1.5}
                    />
                }
            >
                <Link
                    href="/appointments"
                    className="neo-raised hover:shadow-neo-subtle active:neo-recessed mb-4 flex h-[52px] w-full items-center justify-center gap-2 rounded-xl bg-primary px-6 text-sm font-semibold tracking-[0.05em] text-primary-foreground transition-all duration-200 hover:bg-primary/90 focus:ring-2 focus:ring-ring focus:outline-none"
                >
                    Lihat Janji Temu
                </Link>
            </VisitorConfirmModal>
            {/* Confirmation Modal */}
            <VisitorConfirmModal
                open={confirmOpen}
                onClose={() => !processing && setConfirmOpen(false)}
                title="Konfirmasi Pengajuan"
                description="Pastikan informasi janji temu yang Anda masukkan sudah benar sebelum dikirim."
                confirmLabel="Ajukan Janji Temu"
                onConfirm={handleConfirmSubmit}
                processing={processing}
                processingLabel="Mengajukan..."
                icon={
                    <CalendarPlus
                        className="h-8 w-8 sm:h-10 sm:w-10"
                        strokeWidth={1.5}
                    />
                }
            >
                <div className="mb-6 w-full space-y-3 text-sm text-muted-foreground">
                    <div className="flex justify-between border-b border-border pb-2">
                        <span className="text-muted-foreground/70">
                            Layanan
                        </span>
                        <span className="text-right font-semibold text-foreground">
                            {selectedService?.name ?? '-'}
                        </span>
                    </div>
                    <div className="flex justify-between">
                        <span className="text-muted-foreground/70">
                            Tanggal/Waktu
                        </span>
                        <span className="text-right font-semibold text-foreground">
                            {formatDateTime(data.scheduled_at)}
                        </span>
                    </div>
                </div>
            </VisitorConfirmModal>

            {isUnavailable ? (
                /* Unavailable State Screen - Form is completely blocked */
                <div className="mx-auto flex w-full max-w-2xl min-w-0 flex-col p-3 sm:p-6 md:p-8">
                    <div className="neo-subtle flex-1 rounded-2xl border border-border bg-card p-6 text-center sm:rounded-3xl sm:p-10">
                        <div className="neo-sunken mx-auto mb-5 flex h-20 w-20 items-center justify-center rounded-full border border-amber-500/20 bg-amber-500/10 text-amber-600 sm:h-24 sm:w-24">
                            <Clock className="h-10 w-10 sm:h-12 sm:w-12" strokeWidth={1.75} />
                        </div>

                        <h2 className="mb-2 text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                            {unavailableTitle}
                        </h2>

                        <p className="mx-auto mb-6 max-w-lg text-sm leading-relaxed text-muted-foreground sm:text-base">
                            {unavailableDescription}
                        </p>

                        {/* Operational Schedule & Timezone Information Card */}
                        <div className="neo-sunken mx-auto mb-8 w-full max-w-md rounded-2xl border border-border bg-card p-4 sm:p-5 text-left">
                            <div className="mb-3 flex items-center gap-2 border-b border-border pb-2 text-xs font-semibold uppercase tracking-wider text-primary">
                                <Calendar className="h-4 w-4" />
                                <span>Informasi Operasional</span>
                            </div>

                            <div className="space-y-2.5 text-xs sm:text-sm">
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">Jadwal Layanan:</span>
                                    <span className="font-semibold text-foreground">{scheduleSummary}</span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">Jam Istirahat:</span>
                                    <span className="font-semibold text-amber-600">12.00–13.00 WIB</span>
                                </div>
                                {serverTime && (
                                    <div className="flex items-center justify-between border-t border-border pt-2 text-[11px] sm:text-xs text-muted-foreground/80">
                                        <span>Waktu Server Saat Ini:</span>
                                        <span className="font-mono font-medium text-foreground">{serverTime}</span>
                                    </div>
                                )}
                            </div>
                        </div>

                        <div className="flex flex-col sm:flex-row items-center justify-center gap-3">
                            <Link
                                href="/dashboard"
                                className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex h-11 w-full sm:w-auto items-center justify-center gap-2 rounded-xl bg-primary px-8 text-sm font-semibold text-primary-foreground transition-all hover:bg-primary/90"
                            >
                                Kembali ke Dashboard
                            </Link>
                        </div>
                    </div>
                </div>
            ) : (
                /* Main Form */
                <div className="mx-auto flex w-full max-w-3xl min-w-0 flex-col p-3 sm:p-6 md:p-8">
                    <div className="neo-subtle flex-1 rounded-2xl border border-border bg-card p-5 sm:rounded-3xl sm:p-6 md:p-8">
                        <div className="relative mb-6 flex items-start">
                            <div className="relative z-10 -mt-1 -ml-2 shrink-0">
                                <Link
                                    href="/dashboard"
                                    className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex h-10 w-10 items-center justify-center rounded-full bg-card text-muted-foreground transition-all hover:text-primary focus:ring-2 focus:ring-ring focus:outline-none"
                                    aria-label="Kembali"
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
                                    Ajukan Janji Temu
                                </h2>
                                <p className="px-4 text-sm text-muted-foreground">
                                    Lengkapi data berikut untuk mengajukan jadwal pertemuan layanan. Anda dapat memilih jadwal kunjungan yang tersedia.
                                </p>
                            </div>
                        </div>
                        {/* Information Guide Banner */}
                        <div className="neo-sunken mb-6 rounded-xl border border-primary/20 bg-primary/5 p-4 text-xs sm:text-sm text-muted-foreground">
                            <div className="flex items-start gap-2.5">
                                <Calendar className="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                                <div>
                                    <p className="font-semibold text-foreground">
                                        Anda dapat memilih jadwal kunjungan yang tersedia.
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground/80">
                                        Jadwal layanan tatap muka: <span className="font-medium text-foreground">{scheduleSummary}</span>. Jam istirahat: <span className="font-medium text-foreground">12.00–13.00 WIB</span>.
                                    </p>
                                </div>
                            </div>
                        </div>
                        {isBreak && (
                            <div
                                role="alert"
                                className="mb-6 rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-center text-sm font-medium text-amber-900 dark:text-amber-200"
                            >
                                {breakMessage}
                            </div>
                        )}
                        {/* Server Error Banner */}
                        {serverError && (
                            <div className="mb-6 rounded-xl border border-destructive/20 bg-destructive/10 p-4 text-center text-sm font-medium text-destructive shadow-sm">
                                {serverError}
                            </div>
                        )}
                        <form
                            onSubmit={handleOpenConfirm}
                            className="flex flex-col gap-5"
                        >
                        {/* Informasi Pengunjung (read-only, from profile) */}
                        <div className="neo-sunken rounded-xl border border-border bg-card p-4">
                            <div className="mb-3 flex items-center justify-between">
                                <h3 className="text-sm font-semibold text-foreground">
                                    Informasi Pengunjung
                                </h3>
                                <Link
                                    href="/settings/profile"
                                    className="inline-flex items-center gap-1 text-[11px] font-medium text-primary hover:underline"
                                >
                                    <Lock className="h-3 w-3" />
                                    Ubah dari Profil
                                </Link>
                            </div>
                            <div className="grid grid-cols-1 gap-x-4 gap-y-2 text-sm sm:grid-cols-2">
                                <div className="flex items-center justify-between gap-2 border-b border-border pb-1.5">
                                    <span className="text-xs text-muted-foreground/70">
                                        Nama
                                    </span>
                                    <span className="truncate font-medium text-foreground">
                                        {visitor.name}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between gap-2 border-b border-border pb-1.5">
                                    <span className="text-xs text-muted-foreground/70">
                                        Jenis Kelamin
                                    </span>
                                    <span className="font-medium text-foreground">
                                        {visitor.gender === 'L'
                                            ? 'Laki-laki'
                                            : visitor.gender === 'P'
                                              ? 'Perempuan'
                                              : '-'}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between gap-2 border-b border-border pb-1.5">
                                    <span className="text-xs text-muted-foreground/70">
                                        Jenis Identitas
                                    </span>
                                    <span className="font-medium text-foreground">
                                        {visitor.identification_type ?? '-'}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between gap-2 border-b border-border pb-1.5">
                                    <span className="text-xs text-muted-foreground/70">
                                        Nomor Identitas
                                    </span>
                                    <span className="truncate font-mono font-medium text-foreground">
                                        {visitor.identification_number ?? '-'}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between gap-2 border-b border-border pb-1.5">
                                    <span className="text-xs text-muted-foreground/70">
                                        Nomor Telepon
                                    </span>
                                    <span className="font-medium text-foreground">
                                        {visitor.phone}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between gap-2 border-b border-border pb-1.5">
                                    <span className="text-xs text-muted-foreground/70">
                                        Instansi
                                    </span>
                                    <span className="truncate font-medium text-foreground">
                                        {visitor.institution_name ?? '-'}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between gap-2 border-b border-border pb-1.5 sm:col-span-2">
                                    <span className="text-xs text-muted-foreground/70">
                                        Alamat
                                    </span>
                                    <span className="max-w-[60%] text-right font-medium break-words text-foreground">
                                        {visitor.address || '-'}
                                    </span>
                                </div>
                            </div>
                            <p className="mt-3 text-[11px] text-muted-foreground/60">
                                Data ini diambil dari profil Anda dan tidak
                                dapat diubah di sini.
                            </p>
                        </div>
                        {/* Layanan */}
                        <div className="grid gap-2">
                            <label
                                htmlFor="service_id"
                                className="pl-1 text-xs font-semibold text-muted-foreground/70"
                            >
                                Layanan{' '}
                                <span className="text-destructive">*</span>
                            </label>
                            <select
                                id="service_id"
                                value={data.service_id}
                                onChange={(e) => {
                                    const val = e.target.value;
                                    setData('service_id', val);
                                    setServerError(null);
                                    clearErrors();
                                }}
                                className={`neo-sunken w-full rounded-xl border bg-card px-4 py-3 text-sm transition-all focus:ring-2 focus:ring-ring focus:outline-none ${translatedErrors.service_id ? 'border-destructive/50 focus:ring-destructive/20' : 'border-border'}`}
                                aria-invalid={
                                    translatedErrors.service_id
                                        ? 'true'
                                        : 'false'
                                }
                            >
                                <option value="">Pilih layanan...</option>
                                {services.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </select>
                            {translatedErrors.service_id && (
                                <p className="mt-1 text-sm font-medium text-destructive">
                                    {translatedErrors.service_id}
                                </p>
                            )}
                        </div>
                        {/* Tujuan/Keperluan */}
                        <div className="grid gap-2">
                            <label
                                htmlFor="purpose"
                                className="pl-1 text-xs font-semibold text-muted-foreground/70"
                            >
                                Tujuan / Keperluan{' '}
                                <span className="text-destructive">*</span>
                            </label>
                            <input
                                id="purpose"
                                type="text"
                                placeholder="Misal: Konsultasi akademik"
                                value={data.purpose}
                                onChange={(e) =>
                                    setData('purpose', e.target.value)
                                }
                                className={`neo-sunken w-full rounded-xl border bg-card px-4 py-3 text-sm transition-all focus:ring-2 focus:ring-ring focus:outline-none ${translatedErrors.purpose ? 'border-destructive/50 focus:ring-destructive/20' : 'border-border'}`}
                            />
                            {translatedErrors.purpose && (
                                <p className="mt-1 text-sm font-medium text-destructive">
                                    {translatedErrors.purpose}
                                </p>
                            )}
                        </div>
                        {/* Keterangan */}
                        <div className="grid gap-2">
                            <label
                                htmlFor="description"
                                className="pl-1 text-xs font-semibold text-muted-foreground/70"
                            >
                                Keterangan{' '}
                                <span className="text-xs text-muted-foreground/60">
                                    (Opsional)
                                </span>
                            </label>
                            <textarea
                                id="description"
                                rows={3}
                                placeholder="Detail keperluan..."
                                value={data.description}
                                onChange={(e) =>
                                    setData('description', e.target.value)
                                }
                                className="neo-sunken w-full resize-none rounded-xl border border-border bg-card px-4 py-3 text-sm transition-all focus:ring-2 focus:ring-ring focus:outline-none"
                            />
                        </div>
                        {/* Jadwal Pertemuan */}
                        <div className="grid gap-2">
                            <DateTimePicker
                                value={data.scheduled_at}
                                onChange={(val) => {
                                    setData('scheduled_at', val);
                                    setServerError(null);
                                    clearErrors();
                                }}
                                disabled={processing}
                                error={translatedErrors.scheduled_at}
                            />
                        </div>
                        {/* Dokumen Pendukung */}
                        <div className="grid gap-2">
                            <label
                                htmlFor="letter"
                                className="pl-1 text-xs font-semibold text-muted-foreground/70"
                            >
                                Surat Tugas{' '}
                                <span className="text-destructive">*</span>
                            </label>
                            <p className="-mt-1 pl-1 text-[11px] text-muted-foreground/60">
                                Unggah surat tugas dalam format PDF, maksimal 10
                                MB.
                            </p>
                            {!letterFile ? (
                                <label className="neo-sunken flex w-full cursor-pointer items-center gap-3 rounded-xl border border-border bg-card px-4 py-3 text-sm transition-colors hover:border-primary/30">
                                    <Upload className="h-4 w-4 shrink-0 text-muted-foreground/60" />
                                    <span className="text-muted-foreground/60">
                                        Pilih File
                                    </span>
                                    <input
                                        id="letter"
                                        type="file"
                                        accept="application/pdf"
                                        className="hidden"
                                        onChange={handleLetterSelect}
                                        disabled={processing}
                                        aria-required="true"
                                    />
                                </label>
                            ) : (
                                <div className="neo-sunken flex items-center justify-between rounded-xl border border-border bg-card px-4 py-3">
                                    <div className="flex min-w-0 items-center gap-3">
                                        <FileText className="h-4 w-4 shrink-0 text-primary" />
                                        <div className="truncate text-sm text-muted-foreground">
                                            <span className="font-medium text-foreground">
                                                {letterFile.name}
                                            </span>
                                            <span className="ml-2 text-xs text-muted-foreground/60">
                                                {formatFileSize(
                                                    letterFile.size,
                                                )}
                                            </span>
                                        </div>
                                    </div>
                                    <button
                                        type="button"
                                        onClick={handleRemoveLetter}
                                        className="ml-2 shrink-0 text-muted-foreground/60 transition-colors hover:text-destructive"
                                        aria-label="Hapus file"
                                    >
                                        <X className="h-4 w-4" />
                                    </button>
                                </div>
                            )}
                            {(translatedErrors.letter || letterError) && (
                                <p className="mt-1 text-sm font-medium text-destructive">
                                    {translatedErrors.letter ?? letterError}
                                </p>
                            )}
                            <p className="pl-1 text-[11px] text-muted-foreground/60">
                                Tidak memiliki surat tugas? Silakan menuju Front
                                Desk di lantai utama gedung.
                            </p>
                        </div>
                        <div className="mt-4">
                            <button
                                type="submit"
                                disabled={processing || !isFormValid}
                                className="neo-raised hover:shadow-neo-subtle active:neo-recessed flex h-[52px] w-full items-center justify-center gap-2 rounded-xl bg-primary px-6 text-sm font-semibold tracking-[0.05em] text-primary-foreground uppercase transition-all duration-200 hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {processing && <Spinner className="h-4 w-4" />}
                                {processing
                                    ? 'MENGAJUKAN...'
                                    : 'AJUKAN JANJI TEMU'}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
            )}
        </VisitorDashboardLayout>
    );
}
CreateVisitorAppointment.layout = null;
