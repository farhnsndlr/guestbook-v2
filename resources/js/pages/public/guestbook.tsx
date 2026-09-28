import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { CircleCheck, Info } from 'lucide-react';
import React, { useId, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type ServiceItem = {
    id: string;
    code: string;
    name: string;
};

type StaffItem = {
    id: string;
    name: string;
    email: string;
    services?: ServiceItem[];
};

type CurrentServiceSchedule = {
    is_active: boolean;
    open_time: string;
    close_time: string;
};

type GuestbookVisit = {
    queue_number: number;
    queue_type: string;
    queue_date: string;
    service_name: string;
    staff_name: string | null;
};

type Props = {
    services: ServiceItem[];
    staff: StaffItem[];
    identificationTypes?: string[];
    isClosed?: boolean;
    closedReason?: string | null;
    closedMessage?: string | null;
    currentServiceSchedule?: CurrentServiceSchedule | null;
};

export default function GuestbookCreate({
    services,
    staff,
    isClosed,
    closedReason,
    closedMessage,
    currentServiceSchedule,
}: Props) {
    const fileInputRef = useRef<HTMLInputElement>(null);
    const staffInfoButtonRef = useRef<HTMLButtonElement>(null);
    const dateInputId = useId();
    const timeInputId = useId();
    const { flash } = usePage<{
        flash?: {
            success?: string;
            error?: string;
            guestbookVisit?: GuestbookVisit;
        };
    }>().props;
    const successfulVisit = flash?.guestbookVisit;

    // Realtime live clock for current guestbook submission
    const [isStaffInfoOpen, setIsStaffInfoOpen] = useState(false);
    const [currentTime, setCurrentTime] = React.useState(() => {
        const d = new Date();

        return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}:${String(d.getSeconds()).padStart(2, '0')} WIB`;
    });

    // Determine if schedule is closed based on backend configuration
    const scheduleStatus = useMemo(() => {
        if (isClosed !== undefined) {
            return {
                isClosed,
                reason:
                    closedReason ||
                    (isClosed
                        ? 'Maaf, layanan kunjungan langsung saat ini tidak tersedia.'
                        : ''),
                actionText:
                    closedMessage ||
                    (isClosed
                        ? 'Jika Anda ingin mengatur kunjungan di luar jam layanan, Anda dapat mengajukan janji temu.'
                        : ''),
            };
        }

        return { isClosed: false, reason: '', actionText: '' };
    }, [isClosed, closedReason, closedMessage]);

    // Automatically open closed modal on initial visit if service is closed
    const [isClosedModalOpen, setIsClosedModalOpen] = useState(
        scheduleStatus.isClosed,
    );

    const handleBackToHome = () => {
        setIsClosedModalOpen(false);
        router.visit('/');
    };

    const handleGoToAppointment = () => {
        setIsClosedModalOpen(false);
        router.visit('/janji-temu');
    };

    React.useEffect(() => {
        const timer = setInterval(() => {
            const d = new Date();
            setCurrentTime(
                `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}:${String(d.getSeconds()).padStart(2, '0')} WIB`,
            );
        }, 1000);

        return () => clearInterval(timer);
    }, []);

    const { data, setData, post, processing, errors, reset, clearErrors } =
        useForm<{
            nama_lengkap: string;
            jenis_kelamin: string;
            alamat: string;
            jenis_identitas: string;
            nomor_identitas: string;
            telepon: string;
            email: string;
            instansi: string;
            jabatan: string;
            layanan_id: string;
            pegawai_id: string;
            catatan: string;
            surat_tugas: File | null;
        }>({
            nama_lengkap: '',
            jenis_kelamin: '',
            alamat: '',
            jenis_identitas: '',
            nomor_identitas: '',
            telepon: '',
            email: '',
            instansi: '',
            jabatan: '',
            layanan_id: '',
            pegawai_id: '',
            catatan: '',
            surat_tugas: null,
        });

    const [clientErrors, setClientErrors] = useState<Record<string, string>>(
        {},
    );
    const [isConfirmOpen, setIsConfirmOpen] = useState(false);

    const mergedErrors = useMemo(
        () => ({
            ...errors,
            ...clientErrors,
        }),
        [errors, clientErrors],
    );

    const clearFieldError = (field: string) => {
        if (clientErrors[field]) {
            setClientErrors((prev) => {
                const next = { ...prev };
                delete next[field];

                return next;
            });
        }

        if (errors[field as keyof typeof errors]) {
            clearErrors(field as keyof typeof errors);
        }
    };

    const validateForm = () => {
        const newErrors: Record<string, string> = {};

        if (!data.nama_lengkap.trim()) {
            newErrors.nama_lengkap = 'Nama lengkap wajib diisi.';
        }

        if (!data.jenis_kelamin) {
            newErrors.jenis_kelamin = 'Jenis kelamin wajib dipilih.';
        }

        if (!data.alamat.trim()) {
            newErrors.alamat = 'Alamat tempat tinggal wajib diisi.';
        }

        if (!data.jenis_identitas) {
            newErrors.jenis_identitas = 'Jenis identitas wajib dipilih.';
        }

        if (!data.nomor_identitas.trim()) {
            newErrors.nomor_identitas = 'Nomor identitas wajib diisi.';
        } else if (/[^0-9]/.test(data.nomor_identitas)) {
            newErrors.nomor_identitas =
                'Nomor identitas hanya boleh berisi angka (0–9).';
        } else if (data.nomor_identitas.length !== 16) {
            newErrors.nomor_identitas =
                'Nomor identitas harus terdiri dari 16 digit angka.';
        }

        if (!data.telepon.trim()) {
            newErrors.telepon = 'Nomor telepon wajib diisi.';
        } else if (/[^0-9]/.test(data.telepon)) {
            newErrors.telepon = 'Nomor telepon hanya boleh berisi angka (0–9).';
        }

        if (!data.email.trim()) {
            newErrors.email = 'Alamat email wajib diisi.';
        } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(data.email.trim())) {
            newErrors.email = 'Format alamat email tidak valid.';
        }

        if (!data.instansi.trim()) {
            newErrors.instansi = 'Nama instansi wajib diisi.';
        }

        if (!data.jabatan.trim()) {
            newErrors.jabatan = 'Jabatan wajib diisi.';
        }

        if (!data.layanan_id) {
            newErrors.layanan_id = 'Layanan wajib dipilih.';
        } else if (!data.pegawai_id) {
            newErrors.pegawai_id = 'Pegawai tujuan wajib dipilih.';
        }

        if (data.catatan.length > 5000) {
            newErrors.catatan = 'Keperluan maksimal 5000 karakter.';
        }

        if (!data.surat_tugas) {
            newErrors.surat_tugas = 'Surat tugas wajib diunggah.';
        }

        setClientErrors(newErrors);

        return Object.keys(newErrors).length === 0;
    };

    // Display currentDate (formatted in Indonesian)
    const todayFormatted = useMemo(() => {
        const d = new Date();
        const days = [
            'Minggu',
            'Senin',
            'Selasa',
            'Rabu',
            'Kamis',
            'Jumat',
            'Sabtu',
        ];
        const months = [
            'Januari',
            'Februari',
            'Maret',
            'April',
            'Mei',
            'Juni',
            'Juli',
            'Agustus',
            'September',
            'Oktober',
            'November',
            'Desember',
        ];

        return `${days[d.getDay()]}, ${String(d.getDate()).padStart(2, '0')} ${months[d.getMonth()]} ${d.getFullYear()}`;
    }, []);

    // Filter staff according to selected service
    const filteredStaff = useMemo(() => {
        if (!data.layanan_id) {
            return [];
        }

        return staff.filter((s) =>
            s.services?.some((srv) => srv.id === data.layanan_id),
        );
    }, [data.layanan_id, staff]);

    const handleServiceChange = (newServiceId: string) => {
        clearFieldError('layanan_id');
        clearFieldError('pegawai_id');
        setData((prev) => ({
            ...prev,
            layanan_id: newServiceId,
            pegawai_id: '', // reset staff when service changes
        }));
    };

    const handleFileChange = (e: React.ChangeEvent<HTMLInputElement>) => {
        if (e.target.files && e.target.files[0]) {
            clearFieldError('surat_tugas');
            setData('surat_tugas', e.target.files[0]);
        }
    };

    const handleFormSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (scheduleStatus.isClosed) {
            toast.error(
                scheduleStatus.reason ||
                    'Layanan pendaftaran kunjungan langsung saat ini sedang ditutup.',
            );

            return;
        }

        if (processing) {
            return;
        }

        if (validateForm()) {
            setIsConfirmOpen(true);
        }
    };

    const handleConfirmSubmit = () => {
        if (scheduleStatus.isClosed) {
            setIsConfirmOpen(false);
            toast.error(
                scheduleStatus.reason ||
                    'Layanan pendaftaran kunjungan langsung saat ini sedang ditutup.',
            );

            return;
        }

        if (processing) {
            return;
        }

        post('/guestbook', {
            forceFormData: true,
            onSuccess: () => {
                setIsConfirmOpen(false);
                setClientErrors({});
                reset();

                if (fileInputRef.current) {
                    fileInputRef.current.value = '';
                }

                toast.success('Buku tamu berhasil diisi.');
            },
            onError: () => {
                setIsConfirmOpen(false);
                toast.error('Mohon periksa kembali isian formulir.');
            },
        });
    };

    if (successfulVisit) {
        return (
            <div className="bg-pattern flex min-h-dvh bg-background px-4 py-5 font-sans text-foreground sm:px-6 sm:py-8">
                <Head title="Kunjungan Berhasil - Direktorat Sumber Daya" />
                <main className="mx-auto my-auto flex w-full max-w-[580px] flex-col items-center">
                    <header className="flex flex-col items-center text-center">
                        <img
                            alt="Logo Kemdiktisaintek"
                            className="size-16 object-contain sm:size-[72px]"
                            src="/logo-kemdiktisaintek.webp"
                        />
                        <p className="mt-2 text-lg font-bold tracking-tight text-primary sm:text-xl">
                            Direktorat Sumber Daya
                        </p>
                        <p className="mt-0.5 max-w-md text-xs leading-relaxed text-muted-foreground sm:text-sm">
                            Kementerian Pendidikan Tinggi, Sains, dan Teknologi
                        </p>
                    </header>

                    <section className="neo-sunken mt-5 w-full rounded-2xl bg-background p-5 text-center sm:mt-6 sm:p-7">
                        <div className="mx-auto flex size-9 items-center justify-center rounded-full bg-emerald-100/70 text-emerald-700">
                            <CircleCheck
                                className="size-5"
                                aria-hidden="true"
                            />
                        </div>
                        <h1 className="mt-3 text-xl font-bold text-primary sm:text-2xl">
                            Kunjungan Berhasil Dicatat
                        </h1>
                        <p className="mt-1.5 text-sm leading-relaxed text-muted-foreground">
                            Terima kasih, kunjungan Anda telah berhasil
                            terdaftar.
                        </p>

                        <div className="my-5" aria-label="Nomor antrean Anda">
                            <p className="text-xs font-bold tracking-[0.18em] text-muted-foreground">
                                NOMOR ANTREAN ANDA
                            </p>
                            <p className="mt-1 text-5xl font-extrabold tracking-tight text-primary sm:text-6xl">
                                {successfulVisit.queue_type === 'appointment'
                                    ? 'B'
                                    : 'A'}
                                -
                                {String(successfulVisit.queue_number).padStart(
                                    2,
                                    '0',
                                )}
                            </p>
                        </div>

                        <dl className="grid min-w-0 gap-3 rounded-xl bg-muted/35 p-4 text-left sm:grid-cols-2">
                            <div className="min-w-0">
                                <dt className="text-xs font-semibold text-muted-foreground">
                                    Layanan
                                </dt>
                                <dd className="mt-1 text-sm font-bold break-words text-foreground">
                                    {successfulVisit.service_name}
                                </dd>
                            </div>
                            <div className="min-w-0">
                                <dt className="text-xs font-semibold text-muted-foreground">
                                    Pegawai Tujuan
                                </dt>
                                <dd className="mt-1 text-sm font-bold break-words text-foreground">
                                    {successfulVisit.staff_name ??
                                        'Front Office Ditdaya'}
                                </dd>
                            </div>
                        </dl>

                        <p className="mt-4 text-sm leading-relaxed text-muted-foreground">
                            Silakan menuju meja resepsionis untuk verifikasi
                            data, kemudian tunggu giliran pelayanan.
                        </p>
                        {!successfulVisit.staff_name && (
                            <p className="mt-1 text-xs leading-relaxed text-muted-foreground">
                                Konsultasi Anda akan dibantu oleh Front Office.
                            </p>
                        )}
                        <p className="mt-4 text-xs leading-relaxed text-muted-foreground">
                            Kunjungan Anda telah tersimpan. Untuk melihat
                            riwayat dan hasil pelayanan, masuk atau daftar
                            menggunakan email yang digunakan pada kunjungan ini.
                        </p>
                        <div className="mt-3 flex justify-center gap-4 text-sm font-semibold">
                            <Link
                                href="/login"
                                className="text-primary hover:underline"
                            >
                                Masuk
                            </Link>
                            <Link
                                href="/register"
                                className="text-primary hover:underline"
                            >
                                Daftar
                            </Link>
                        </div>
                        <Link
                            href="/"
                            className="neo-raised mt-5 inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none sm:w-auto sm:min-w-32"
                        >
                            Selesai
                        </Link>
                    </section>
                </main>
            </div>
        );
    }

    return (
        <div className="bg-pattern flex min-h-screen flex-col justify-between bg-[#f8f9ff] font-sans text-[#0d1c2e]">
            <Head>
                <title>Kunjungan Langsung - Buku Tamu Kemdiktisaintek</title>
                <link
                    rel="stylesheet"
                    href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0&display=swap"
                />
            </Head>

            <div className="mx-auto flex w-full max-w-[1200px] flex-1 flex-col gap-4 px-4 pt-4 sm:gap-6 sm:px-6 sm:pt-6">
                {/* Top Compact Navbar / Header */}
                <header className="w-full">
                    <div className="neo-raised flex h-14 items-center justify-between rounded-xl border border-white/40 bg-[#f8f9ff] px-6 sm:h-16 sm:px-8 md:px-10">
                        <div className="flex items-center gap-3">
                            <div className="neo-raised flex size-9 shrink-0 items-center justify-center rounded-full bg-[#f0f2f5] p-1 sm:size-10">
                                <img
                                    alt="Logo Kemdiktisaintek"
                                    className="size-full rounded-full object-contain"
                                    src="/logo-kemdiktisaintek.webp"
                                />
                            </div>
                            <div className="flex flex-col">
                                <span className="text-[13px] leading-tight font-bold text-[#00609b] sm:text-[15px]">
                                    Direktorat Sumber Daya
                                </span>
                                <span className="text-[10px] leading-tight text-[#404751] sm:text-[12px]">
                                    Kementerian Pendidikan Tinggi, Sains, dan
                                    Teknologi
                                </span>
                            </div>
                        </div>
                    </div>
                </header>

                <main className="w-full pb-6">
                    {/* Main Form Container */}
                    <div className="neo-raised rounded-xl border border-white/40 bg-[#f8f9ff] p-6 sm:p-8 md:p-10">
                        {/* Header Section */}
                        <div className="mb-8 flex items-start gap-4 border-b border-[#d5e3fc] pb-5">
                            <Link
                                href="/"
                                aria-label="Kembali"
                                className="neo-raised hover:shadow-neo-subtle active:neo-sunken mt-1 flex items-center justify-center rounded-full bg-[#f8f9ff] p-2 text-[#00609b] transition-all"
                            >
                                <span className="material-symbols-outlined">
                                    arrow_back
                                </span>
                            </Link>
                            <div>
                                <h1 className="mb-1 text-[22px] font-bold text-[#00609b] md:text-[28px]">
                                    Kunjungan Langsung
                                </h1>
                                <p className="text-[13px] text-[#404751] md:text-[15px]">
                                    Lengkapi data berikut untuk mencatat
                                    kunjungan Anda.
                                </p>
                            </div>
                        </div>

                        {/* Informational Schedule Banner */}
                        <div className="mb-6 flex flex-col items-start justify-between gap-2 rounded-xl border border-[#d5e3fc]/80 bg-[#eaf2ff] px-4 py-3 text-xs text-[#00609b] shadow-xs sm:flex-row sm:items-center">
                            <div className="flex min-w-0 items-start gap-2 sm:items-center">
                                <span className="material-symbols-outlined shrink-0 text-base text-[#00609b]">
                                    schedule
                                </span>
                                <span className="leading-relaxed">
                                    <strong>Waktu Layanan Hari Ini:</strong>{' '}
                                    {currentServiceSchedule?.is_active
                                        ? `${currentServiceSchedule.open_time}–${currentServiceSchedule.close_time} WIB`
                                        : 'Layanan kunjungan langsung tidak beroperasi hari ini.'}
                                </span>
                            </div>
                            <span className="shrink-0 text-[11px] font-medium text-[#404751] tabular-nums">
                                Waktu sekarang: {currentTime}
                            </span>
                        </div>

                        {/* Closed Service Warning Alert */}
                        {scheduleStatus.isClosed && (
                            <div className="mb-8 rounded-xl border border-amber-200/80 bg-amber-50/90 p-4 text-amber-900 shadow-xs">
                                <div className="flex items-start gap-3">
                                    <span className="material-symbols-outlined mt-0.5 text-amber-600">
                                        warning
                                    </span>
                                    <div className="flex-1">
                                        <p className="text-[14px] font-bold text-amber-950">
                                            {scheduleStatus.reason}
                                        </p>
                                        <p className="mt-1 text-xs leading-relaxed text-amber-800">
                                            {scheduleStatus.actionText}
                                        </p>
                                        <div className="mt-3">
                                            <Link
                                                href="/janji-temu"
                                                className="inline-flex items-center gap-1.5 rounded-lg bg-amber-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-xs transition-colors hover:bg-amber-700"
                                            >
                                                <span>Ajukan Janji Temu</span>
                                                <span className="material-symbols-outlined text-xs">
                                                    arrow_forward
                                                </span>
                                            </Link>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        )}

                        {flash?.success && (
                            <div className="mb-8 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm font-medium text-emerald-800">
                                {flash.success}
                            </div>
                        )}

                        {flash?.error && (
                            <div className="mb-8 rounded-lg border border-rose-200 bg-rose-50 p-4 text-sm font-medium text-rose-800">
                                {flash.error}
                            </div>
                        )}

                        <form
                            onSubmit={handleFormSubmit}
                            noValidate
                            className="space-y-8 [&_.form-control]:box-border [&_.form-control]:!w-full [&_.form-control]:border [&_.form-control]:border-white/40 [&_.form-control:disabled]:border-white/30 [&_.form-control:disabled]:bg-[#e8ebf0] [&_.form-control:disabled]:text-[#68717d] [&_.form-control:disabled]:opacity-100 [&_.form-control:disabled]:shadow-[inset_1px_1px_3px_rgb(190_199_210/0.45),inset_-1px_-1px_3px_rgb(255_255_255/0.65)]"
                        >
                            {/* SECTION 1: DATA PENGUNJUNG */}
                            <div>
                                <h2 className="mt-4 mb-6 flex items-center gap-2 text-[18px] font-semibold text-[#00609b] md:text-[20px]">
                                    <span className="material-symbols-outlined text-xl">
                                        person
                                    </span>
                                    Data Pengunjung
                                </h2>
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3 [&>*]:min-w-0">
                                    {/* Nama Lengkap */}
                                    <div className="flex flex-col">
                                        <label
                                            className="mb-2 block text-[12px] font-semibold tracking-wider text-[#404751]"
                                            htmlFor="nama_lengkap"
                                        >
                                            Nama Lengkap{' '}
                                            <span className="text-[#ba1a1a]">
                                                *
                                            </span>
                                        </label>
                                        <input
                                            className="form-control"
                                            id="nama_lengkap"
                                            name="nama_lengkap"
                                            type="text"
                                            placeholder="Masukkan nama lengkap"
                                            value={data.nama_lengkap}
                                            aria-invalid={Boolean(
                                                mergedErrors.nama_lengkap,
                                            )}
                                            aria-describedby={
                                                mergedErrors.nama_lengkap
                                                    ? 'nama_lengkap-error'
                                                    : undefined
                                            }
                                            onChange={(e) => {
                                                clearFieldError('nama_lengkap');
                                                setData(
                                                    'nama_lengkap',
                                                    e.target.value,
                                                );
                                            }}
                                        />
                                        {mergedErrors.nama_lengkap && (
                                            <span
                                                id="nama_lengkap-error"
                                                role="alert"
                                                className="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#ba1a1a]"
                                            >
                                                <span className="material-symbols-outlined !text-sm">
                                                    error
                                                </span>
                                                {mergedErrors.nama_lengkap}
                                            </span>
                                        )}
                                    </div>

                                    {/* Jenis Kelamin */}
                                    <div className="flex flex-col">
                                        <label
                                            className="mb-2 block text-[12px] font-semibold tracking-wider text-[#404751]"
                                            htmlFor="jenis_kelamin"
                                        >
                                            Jenis Kelamin{' '}
                                            <span className="text-[#ba1a1a]">
                                                *
                                            </span>
                                        </label>
                                        <Select
                                            name="jenis_kelamin"
                                            value={data.jenis_kelamin}
                                            onValueChange={(value) => {
                                                clearFieldError(
                                                    'jenis_kelamin',
                                                );
                                                setData('jenis_kelamin', value);
                                            }}
                                        >
                                            <SelectTrigger
                                                id="jenis_kelamin"
                                                className="form-control"
                                                aria-invalid={Boolean(
                                                    mergedErrors.jenis_kelamin,
                                                )}
                                                aria-describedby={
                                                    mergedErrors.jenis_kelamin
                                                        ? 'jenis_kelamin-error'
                                                        : undefined
                                                }
                                            >
                                                <SelectValue placeholder="-- Pilih Jenis Kelamin --" />
                                            </SelectTrigger>
                                            <SelectContent align="start">
                                                <SelectItem value="L">
                                                    Laki-laki
                                                </SelectItem>
                                                <SelectItem value="P">
                                                    Perempuan
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                        {mergedErrors.jenis_kelamin && (
                                            <span
                                                id="jenis_kelamin-error"
                                                role="alert"
                                                className="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#ba1a1a]"
                                            >
                                                <span className="material-symbols-outlined !text-sm">
                                                    error
                                                </span>
                                                {mergedErrors.jenis_kelamin}
                                            </span>
                                        )}
                                    </div>

                                    {/* Alamat */}
                                    <div className="flex flex-col">
                                        <label
                                            className="mb-2 block text-[12px] font-semibold tracking-wider text-[#404751]"
                                            htmlFor="alamat"
                                        >
                                            Alamat Tempat Tinggal{' '}
                                            <span className="text-[#ba1a1a]">
                                                *
                                            </span>
                                        </label>
                                        <input
                                            className="form-control"
                                            id="alamat"
                                            name="alamat"
                                            type="text"
                                            placeholder="Masukkan alamat tempat tinggal..."
                                            value={data.alamat}
                                            aria-invalid={Boolean(
                                                mergedErrors.alamat,
                                            )}
                                            aria-describedby={
                                                mergedErrors.alamat
                                                    ? 'alamat-error'
                                                    : undefined
                                            }
                                            onChange={(e) => {
                                                clearFieldError('alamat');
                                                setData(
                                                    'alamat',
                                                    e.target.value,
                                                );
                                            }}
                                        />
                                        {mergedErrors.alamat && (
                                            <span
                                                id="alamat-error"
                                                role="alert"
                                                className="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#ba1a1a]"
                                            >
                                                <span className="material-symbols-outlined !text-sm">
                                                    error
                                                </span>
                                                {mergedErrors.alamat}
                                            </span>
                                        )}
                                    </div>

                                    {/* Jenis Identitas (ONLY KTP/NIK & NUPTK) */}
                                    <div className="flex flex-col">
                                        <label
                                            className="mb-2 block text-[12px] font-semibold tracking-wider text-[#404751]"
                                            htmlFor="jenis_identitas"
                                        >
                                            Jenis Identitas{' '}
                                            <span className="text-[#ba1a1a]">
                                                *
                                            </span>
                                        </label>
                                        <Select
                                            name="jenis_identitas"
                                            value={data.jenis_identitas}
                                            onValueChange={(value) => {
                                                clearFieldError(
                                                    'jenis_identitas',
                                                );
                                                clearFieldError(
                                                    'nomor_identitas',
                                                );
                                                setData((prev) => ({
                                                    ...prev,
                                                    jenis_identitas: value,
                                                    nomor_identitas: '',
                                                }));
                                            }}
                                        >
                                            <SelectTrigger
                                                id="jenis_identitas"
                                                className="form-control"
                                                aria-invalid={Boolean(
                                                    mergedErrors.jenis_identitas,
                                                )}
                                                aria-describedby={
                                                    mergedErrors.jenis_identitas
                                                        ? 'jenis_identitas-error'
                                                        : undefined
                                                }
                                            >
                                                <SelectValue placeholder="Pilih Jenis Identitas" />
                                            </SelectTrigger>
                                            <SelectContent align="start">
                                                <SelectItem value="NIK">
                                                    NIK
                                                </SelectItem>
                                                <SelectItem value="NUPTK">
                                                    NUPTK
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                        {mergedErrors.jenis_identitas && (
                                            <span
                                                id="jenis_identitas-error"
                                                role="alert"
                                                className="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#ba1a1a]"
                                            >
                                                <span className="material-symbols-outlined !text-sm">
                                                    error
                                                </span>
                                                {mergedErrors.jenis_identitas}
                                            </span>
                                        )}
                                    </div>

                                    {/* Nomor Identitas */}
                                    <div className="flex flex-col">
                                        <div className="mb-2 flex items-center justify-between">
                                            <label
                                                className="block text-[12px] font-semibold tracking-wider text-[#404751]"
                                                htmlFor="nomor_identitas"
                                            >
                                                Nomor Identitas{' '}
                                                <span className="text-[#ba1a1a]">
                                                    *
                                                </span>
                                            </label>
                                            {data.nomor_identitas ? (
                                                <span
                                                    className={`text-[11px] tabular-nums transition-colors ${
                                                        data.nomor_identitas
                                                            .length === 16 &&
                                                        /^\d+$/.test(
                                                            data.nomor_identitas,
                                                        )
                                                            ? 'font-medium text-[#00609b]'
                                                            : 'font-medium text-[#ba1a1a]'
                                                    }`}
                                                >
                                                    {
                                                        data.nomor_identitas
                                                            .length
                                                    }
                                                    /16 digit
                                                </span>
                                            ) : null}
                                        </div>
                                        <input
                                            className="form-control"
                                            id="nomor_identitas"
                                            name="nomor_identitas"
                                            type="text"
                                            inputMode="numeric"
                                            autoComplete="off"
                                            placeholder={
                                                data.jenis_identitas
                                                    ? 'Masukkan 16 digit angka'
                                                    : 'Pilih jenis identitas terlebih dahulu.'
                                            }
                                            value={data.nomor_identitas}
                                            disabled={!data.jenis_identitas}
                                            aria-invalid={Boolean(
                                                mergedErrors.nomor_identitas,
                                            )}
                                            aria-describedby={
                                                mergedErrors.nomor_identitas
                                                    ? 'nomor_identitas-error'
                                                    : undefined
                                            }
                                            onChange={(e) => {
                                                const val = e.target.value;
                                                setData('nomor_identitas', val);

                                                if (!val) {
                                                    clearFieldError(
                                                        'nomor_identitas',
                                                    );
                                                } else if (/[^0-9]/.test(val)) {
                                                    setClientErrors((prev) => ({
                                                        ...prev,
                                                        nomor_identitas:
                                                            'Nomor identitas hanya boleh berisi angka (0–9).',
                                                    }));
                                                } else if (val.length !== 16) {
                                                    setClientErrors((prev) => ({
                                                        ...prev,
                                                        nomor_identitas:
                                                            'Nomor identitas harus terdiri dari 16 digit angka.',
                                                    }));
                                                } else {
                                                    clearFieldError(
                                                        'nomor_identitas',
                                                    );
                                                }
                                            }}
                                        />
                                        {mergedErrors.nomor_identitas && (
                                            <span
                                                id="nomor_identitas-error"
                                                role="alert"
                                                className="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#ba1a1a]"
                                            >
                                                <span className="material-symbols-outlined !text-sm">
                                                    error
                                                </span>
                                                {mergedErrors.nomor_identitas}
                                            </span>
                                        )}
                                    </div>

                                    {/* Email */}
                                    <div className="flex flex-col">
                                        <label
                                            className="mb-2 block text-[12px] font-semibold tracking-wider text-[#404751]"
                                            htmlFor="email"
                                        >
                                            Alamat Email{' '}
                                            <span className="text-[#ba1a1a]">
                                                *
                                            </span>
                                        </label>
                                        <input
                                            className="form-control"
                                            id="email"
                                            name="email"
                                            type="email"
                                            inputMode="email"
                                            autoComplete="email"
                                            required
                                            placeholder="nama@email.com"
                                            value={data.email}
                                            aria-invalid={Boolean(
                                                mergedErrors.email,
                                            )}
                                            aria-describedby={
                                                mergedErrors.email
                                                    ? 'email-error'
                                                    : undefined
                                            }
                                            onChange={(e) => {
                                                clearFieldError('email');
                                                setData(
                                                    'email',
                                                    e.target.value,
                                                );
                                            }}
                                        />
                                        {mergedErrors.email && (
                                            <span
                                                id="email-error"
                                                role="alert"
                                                className="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#ba1a1a]"
                                            >
                                                <span className="material-symbols-outlined !text-sm">
                                                    error
                                                </span>
                                                {mergedErrors.email}
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </div>

                            {/* SECTION 2: INFORMASI PENGUNJUNG */}
                            <div>
                                <h2 className="mt-8 mb-6 flex items-center gap-2 text-[18px] font-semibold text-[#00609b] md:text-[20px]">
                                    <span className="material-symbols-outlined text-xl">
                                        business_center
                                    </span>
                                    Informasi Pengunjung
                                </h2>
                                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 sm:gap-6 lg:grid-cols-3 [&>*]:min-w-0">
                                    {/* Instansi */}
                                    <div className="flex flex-col">
                                        <label
                                            className="mb-2 block text-[12px] font-semibold tracking-wider text-[#404751]"
                                            htmlFor="instansi"
                                        >
                                            Nama Instansi{' '}
                                            <span className="text-[#ba1a1a]">
                                                *
                                            </span>
                                        </label>
                                        <input
                                            className="form-control"
                                            id="instansi"
                                            name="instansi"
                                            type="text"
                                            placeholder="Masukkan nama instansi/organisasi"
                                            value={data.instansi}
                                            aria-invalid={Boolean(
                                                mergedErrors.instansi,
                                            )}
                                            aria-describedby={
                                                mergedErrors.instansi
                                                    ? 'instansi-error'
                                                    : undefined
                                            }
                                            onChange={(e) => {
                                                clearFieldError('instansi');
                                                setData(
                                                    'instansi',
                                                    e.target.value,
                                                );
                                            }}
                                        />
                                        {mergedErrors.instansi && (
                                            <span
                                                id="instansi-error"
                                                role="alert"
                                                className="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#ba1a1a]"
                                            >
                                                <span className="material-symbols-outlined !text-sm">
                                                    error
                                                </span>
                                                {mergedErrors.instansi}
                                            </span>
                                        )}
                                    </div>

                                    {/* Jabatan */}
                                    <div className="flex flex-col">
                                        <label
                                            className="mb-2 block text-[12px] font-semibold tracking-wider text-[#404751]"
                                            htmlFor="jabatan"
                                        >
                                            Jabatan{' '}
                                            <span className="text-[#ba1a1a]">
                                                *
                                            </span>
                                        </label>
                                        <input
                                            className="form-control"
                                            id="jabatan"
                                            name="jabatan"
                                            type="text"
                                            placeholder="Masukkan jabatan/posisi"
                                            value={data.jabatan}
                                            aria-invalid={Boolean(
                                                mergedErrors.jabatan,
                                            )}
                                            aria-describedby={
                                                mergedErrors.jabatan
                                                    ? 'jabatan-error'
                                                    : undefined
                                            }
                                            onChange={(e) => {
                                                clearFieldError('jabatan');
                                                setData(
                                                    'jabatan',
                                                    e.target.value,
                                                );
                                            }}
                                        />
                                        {mergedErrors.jabatan && (
                                            <span
                                                id="jabatan-error"
                                                role="alert"
                                                className="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#ba1a1a]"
                                            >
                                                <span className="material-symbols-outlined !text-sm">
                                                    error
                                                </span>
                                                {mergedErrors.jabatan}
                                            </span>
                                        )}
                                    </div>

                                    {/* Telepon */}
                                    <div className="flex flex-col">
                                        <label
                                            className="mb-2 block text-[12px] font-semibold tracking-wider text-[#404751]"
                                            htmlFor="telepon"
                                        >
                                            Nomor Telepon{' '}
                                            <span className="text-[#ba1a1a]">
                                                *
                                            </span>
                                        </label>
                                        <input
                                            className="form-control"
                                            id="telepon"
                                            name="telepon"
                                            type="tel"
                                            inputMode="numeric"
                                            autoComplete="tel"
                                            placeholder="08xxxxxxx"
                                            value={data.telepon}
                                            aria-invalid={Boolean(
                                                mergedErrors.telepon,
                                            )}
                                            aria-describedby={
                                                mergedErrors.telepon
                                                    ? 'telepon-error'
                                                    : undefined
                                            }
                                            onChange={(e) => {
                                                const val = e.target.value;
                                                setData('telepon', val);

                                                if (!val) {
                                                    clearFieldError('telepon');
                                                } else if (/[^0-9]/.test(val)) {
                                                    setClientErrors((prev) => ({
                                                        ...prev,
                                                        telepon:
                                                            'Nomor telepon hanya boleh berisi angka (0–9).',
                                                    }));
                                                } else {
                                                    clearFieldError('telepon');
                                                }
                                            }}
                                        />
                                        {mergedErrors.telepon && (
                                            <span
                                                id="telepon-error"
                                                role="alert"
                                                className="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#ba1a1a]"
                                            >
                                                <span className="material-symbols-outlined !text-sm">
                                                    error
                                                </span>
                                                {mergedErrors.telepon}
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </div>

                            {/* SECTION 3: KEPERLUAN KUNJUNGAN */}
                            <div>
                                <h2 className="mt-8 mb-6 flex items-center gap-2 text-[18px] font-semibold text-[#00609b] md:text-[20px]">
                                    <span className="material-symbols-outlined text-xl">
                                        assignment
                                    </span>
                                    Keperluan Kunjungan
                                </h2>
                                <div className="grid grid-cols-1 gap-4 md:grid-cols-2 md:gap-6 [&>*]:min-w-0">
                                    {/* Layanan (Dynamic from backend) */}
                                    <div className="flex flex-col">
                                        <div className="mb-2 flex h-5 items-center">
                                            <label
                                                className="text-[12px] font-semibold tracking-wider text-[#404751]"
                                                htmlFor="layanan"
                                            >
                                                Layanan{' '}
                                                <span className="text-[#ba1a1a]">
                                                    *
                                                </span>
                                            </label>
                                        </div>
                                        <Select
                                            name="layanan_id"
                                            value={data.layanan_id}
                                            onValueChange={handleServiceChange}
                                        >
                                            <SelectTrigger
                                                id="layanan"
                                                className="form-control"
                                                aria-invalid={Boolean(
                                                    mergedErrors.layanan_id,
                                                )}
                                                aria-describedby={
                                                    mergedErrors.layanan_id
                                                        ? 'layanan_id-error'
                                                        : undefined
                                                }
                                            >
                                                <SelectValue placeholder="-- Pilih Layanan --" />
                                            </SelectTrigger>
                                            <SelectContent align="start">
                                                {services.map((service) => (
                                                    <SelectItem
                                                        key={service.id}
                                                        value={service.id}
                                                    >
                                                        {service.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        {mergedErrors.layanan_id && (
                                            <span
                                                id="layanan_id-error"
                                                role="alert"
                                                className="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#ba1a1a]"
                                            >
                                                <span className="material-symbols-outlined !text-sm">
                                                    error
                                                </span>
                                                {mergedErrors.layanan_id}
                                            </span>
                                        )}
                                    </div>

                                    {/* Pegawai (Dynamic filtered by service) */}
                                    <div className="flex min-w-0 flex-col">
                                        <div className="mb-2 flex h-5 items-center gap-2">
                                            <label
                                                className="text-[12px] font-semibold tracking-wider text-[#404751]"
                                                htmlFor="pegawai"
                                            >
                                                Pegawai Tujuan{' '}
                                                <span className="text-[#ba1a1a]">
                                                    *
                                                </span>
                                            </label>
                                            <button
                                                ref={staffInfoButtonRef}
                                                type="button"
                                                className="inline-flex size-11 shrink-0 touch-manipulation items-center justify-center rounded-full text-[#00609b] focus-visible:ring-2 focus-visible:ring-[#00609b] focus-visible:ring-offset-1 focus-visible:outline-none"
                                                aria-label="Informasi konsultasi pegawai tujuan"
                                                aria-expanded={isStaffInfoOpen}
                                                aria-controls="pegawai-info"
                                                onClick={() =>
                                                    setIsStaffInfoOpen(
                                                        (open) => !open,
                                                    )
                                                }
                                            >
                                                <Info
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                            </button>
                                        </div>
                                        <Dialog
                                            open={isStaffInfoOpen}
                                            onOpenChange={setIsStaffInfoOpen}
                                        >
                                            <DialogContent
                                                id="pegawai-info"
                                                className="max-w-[calc(100%-2rem)] sm:max-w-sm"
                                                onCloseAutoFocus={(event) => {
                                                    event.preventDefault();
                                                    staffInfoButtonRef.current?.focus();
                                                }}
                                            >
                                                <DialogHeader>
                                                    <DialogTitle>
                                                        Pegawai Tujuan
                                                    </DialogTitle>
                                                    <DialogDescription className="leading-relaxed">
                                                        Untuk bertemu dengan pegawai atau membuat janji temu, silakan berkonsultasi terlebih dahulu dengan Front Office Ditdaya.
                                                    </DialogDescription>
                                                </DialogHeader>
                                            </DialogContent>
                                        </Dialog>
                                        <Select
                                            name="pegawai_id"
                                            disabled={
                                                !data.layanan_id ||
                                                filteredStaff.length === 0
                                            }
                                            value={data.pegawai_id}
                                            onValueChange={(value) => {
                                                clearFieldError('pegawai_id');
                                                setData('pegawai_id', value);
                                            }}
                                        >
                                            <SelectTrigger
                                                id="pegawai"
                                                className="form-control"
                                                aria-invalid={Boolean(
                                                    mergedErrors.pegawai_id,
                                                )}
                                                aria-describedby={
                                                    mergedErrors.pegawai_id
                                                        ? 'pegawai_id-error'
                                                        : undefined
                                                }
                                            >
                                                <SelectValue
                                                    placeholder={
                                                        data.layanan_id
                                                            ? filteredStaff.length >
                                                              0
                                                                ? '-- Pilih Pegawai --'
                                                                : '-- Belum ada pegawai tersedia --'
                                                            : 'Pilih layanan terlebih dahulu.'
                                                    }
                                                />
                                            </SelectTrigger>
                                            <SelectContent align="start">
                                                {filteredStaff.map(
                                                    (staffMember) => (
                                                        <SelectItem
                                                            key={staffMember.id}
                                                            value={
                                                                staffMember.id
                                                            }
                                                        >
                                                            {staffMember.name}
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                        {data.layanan_id &&
                                            filteredStaff.length === 0 && (
                                                <p className="mt-2 rounded-lg bg-[#00609b]/5 p-3 text-[12px] leading-relaxed text-[#404751]">
                                                    Saat ini belum ada pegawai
                                                    yang tersedia untuk layanan
                                                    yang Anda pilih. Anda tetap
                                                    dapat melanjutkan kunjungan
                                                    dan berkonsultasi dengan
                                                    Front Office Ditdaya.
                                                </p>
                                            )}
                                        {mergedErrors.pegawai_id && (
                                            <span
                                                id="pegawai_id-error"
                                                role="alert"
                                                className="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#ba1a1a]"
                                            >
                                                <span className="material-symbols-outlined !text-sm">
                                                    error
                                                </span>
                                                {mergedErrors.pegawai_id}
                                            </span>
                                        )}
                                    </div>

                                    {/* Tanggal Pertemuan (Display only for Walk-in) */}
                                    <div className="flex flex-col">
                                        <label
                                            className="mb-2 block text-[12px] font-semibold tracking-wider text-[#404751]"
                                            htmlFor={dateInputId}
                                        >
                                            Tanggal Pertemuan{' '}
                                            <span className="text-[#ba1a1a]">
                                                *
                                            </span>
                                        </label>
                                        <input
                                            className="form-control form-control-readonly"
                                            id={dateInputId}
                                            name="tanggal_pertemuan"
                                            readOnly
                                            tabIndex={-1}
                                            aria-readonly="true"
                                            type="text"
                                            value={todayFormatted}
                                        />
                                        <span className="mt-1 text-[11px] leading-relaxed text-[#404751]/80">
                                            Tanggal ditentukan secara otomatis
                                            sesuai hari kedatangan Anda.
                                        </span>
                                    </div>

                                    {/* Waktu Pertemuan (Display real-time / saat registrasi) */}
                                    <div className="flex flex-col">
                                        <label
                                            className="mb-2 block text-[12px] font-semibold tracking-wider text-[#404751]"
                                            htmlFor={timeInputId}
                                        >
                                            Waktu Pertemuan{' '}
                                            <span className="text-[#ba1a1a]">
                                                *
                                            </span>
                                        </label>
                                        <input
                                            className="form-control form-control-readonly tabular-nums"
                                            id={timeInputId}
                                            name="waktu_pertemuan"
                                            readOnly
                                            tabIndex={-1}
                                            aria-readonly="true"
                                            type="text"
                                            value={currentTime}
                                        />
                                        <span className="mt-1 text-[11px] leading-relaxed text-[#404751]/80">
                                            {scheduleStatus.isClosed
                                                ? 'Layanan kunjungan saat ini telah ditutup.'
                                                : currentServiceSchedule?.is_active
                                                  ? `Waktu real-time kedatangan. Layanan tersedia hingga pukul ${currentServiceSchedule.close_time} WIB.`
                                                  : 'Waktu real-time kedatangan.'}
                                        </span>
                                    </div>

                                    <div className="flex min-w-0 flex-col md:col-span-2">
                                        <label
                                            className="mb-2 block text-[12px] font-semibold tracking-wider text-[#404751]"
                                            htmlFor="catatan"
                                        >
                                            Keperluan
                                        </label>
                                        <textarea
                                            className="box-border form-textarea h-36 w-full resize-none border border-white/40"
                                            id="catatan"
                                            name="catatan"
                                            placeholder="Jelaskan keperluan kunjungan Anda..."
                                            maxLength={5000}
                                            value={data.catatan}
                                            aria-invalid={Boolean(
                                                mergedErrors.catatan,
                                            )}
                                            aria-describedby={
                                                mergedErrors.catatan
                                                    ? 'catatan-error'
                                                    : undefined
                                            }
                                            onChange={(e) => {
                                                clearFieldError('catatan');
                                                setData(
                                                    'catatan',
                                                    e.target.value,
                                                );
                                            }}
                                        />
                                        {mergedErrors.catatan && (
                                            <span
                                                id="catatan-error"
                                                role="alert"
                                                className="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#ba1a1a]"
                                            >
                                                <span className="material-symbols-outlined !text-sm">
                                                    error
                                                </span>
                                                {mergedErrors.catatan}
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </div>

                            {/* SECTION 4: DOKUMEN */}
                            <div>
                                <h2 className="mt-8 mb-6 flex items-center gap-2 text-[18px] font-semibold text-[#00609b] md:text-[20px]">
                                    <span className="material-symbols-outlined text-xl">
                                        attach_file
                                    </span>
                                    Dokumen Tambahan
                                </h2>
                                <div className="grid grid-cols-1 gap-4">
                                    <div className="flex flex-col">
                                        <label className="mb-2 block text-[12px] font-semibold tracking-wider text-[#404751]">
                                            Surat Tugas{' '}
                                            <span className="text-[#ba1a1a]">
                                                *
                                            </span>
                                        </label>
                                        <div
                                            role="button"
                                            tabIndex={0}
                                            onClick={() =>
                                                fileInputRef.current?.click()
                                            }
                                            onKeyDown={(e) => {
                                                if (
                                                    e.key === 'Enter' ||
                                                    e.key === ' '
                                                ) {
                                                    e.preventDefault();
                                                    fileInputRef.current?.click();
                                                }
                                            }}
                                            aria-invalid={Boolean(
                                                mergedErrors.surat_tugas,
                                            )}
                                            aria-describedby={
                                                mergedErrors.surat_tugas
                                                    ? 'surat_tugas-error'
                                                    : undefined
                                            }
                                            className={`neo-sunken flex w-full cursor-pointer flex-col items-center justify-center rounded-lg border-2 border-dashed bg-[#f0f2f5] p-8 transition-colors hover:bg-[#f8f9ff] focus:ring-2 focus:outline-none ${
                                                mergedErrors.surat_tugas
                                                    ? 'border-[#ba1a1a] focus:ring-[#ba1a1a]/30'
                                                    : 'border-[#dce9ff] focus:ring-[#00609b]/30'
                                            }`}
                                        >
                                            <span className="material-symbols-outlined mb-3 text-4xl text-[#00609b] opacity-80">
                                                upload_file
                                            </span>
                                            <span className="mb-1 text-[16px] font-semibold text-[#0d1c2e]">
                                                {data.surat_tugas
                                                    ? data.surat_tugas.name
                                                    : 'Unggah Surat Tugas'}
                                            </span>
                                            <span className="text-[12px] text-[#404751]">
                                                {data.surat_tugas
                                                    ? `${(data.surat_tugas.size / 1024 / 1024).toFixed(2)} MB - Klik untuk mengganti`
                                                    : 'Format PDF, maksimal 10 MB.'}
                                            </span>
                                            <input
                                                ref={fileInputRef}
                                                accept=".pdf"
                                                className="hidden"
                                                id="surat_tugas"
                                                name="surat_tugas"
                                                type="file"
                                                onChange={handleFileChange}
                                            />
                                        </div>
                                        {mergedErrors.surat_tugas && (
                                            <span
                                                id="surat_tugas-error"
                                                role="alert"
                                                className="mt-1.5 flex items-center gap-1 text-xs font-medium text-[#ba1a1a]"
                                            >
                                                <span className="material-symbols-outlined !text-sm">
                                                    error
                                                </span>
                                                {mergedErrors.surat_tugas}
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </div>

                            {/* Bottom Actions */}
                            <div className="mt-4 flex flex-col items-center justify-end gap-4 border-t border-[#d5e3fc] pt-8 md:flex-row">
                                <Link
                                    href="/"
                                    className="neo-raised hover:shadow-neo-subtle active:neo-sunken w-full rounded-lg bg-[#f8f9ff] px-8 py-3 text-center text-[16px] font-semibold text-[#00609b] transition-all duration-200 md:w-auto"
                                >
                                    Kembali
                                </Link>
                                <button
                                    className="neo-raised hover:shadow-neo-subtle active:neo-sunken w-full rounded-lg bg-[#067ac1] px-8 py-3 text-[16px] font-semibold text-white transition-all duration-200 disabled:cursor-not-allowed disabled:opacity-50 md:w-auto"
                                    disabled={
                                        processing || scheduleStatus.isClosed
                                    }
                                    type="submit"
                                >
                                    {processing
                                        ? 'Menyimpan...'
                                        : scheduleStatus.isClosed
                                          ? 'Layanan Ditutup'
                                          : 'Simpan Kunjungan'}
                                </button>
                            </div>
                        </form>
                    </div>
                </main>

                {/* Custom Neumorphic Confirmation Dialog */}
                <Dialog open={isConfirmOpen} onOpenChange={setIsConfirmOpen}>
                    <DialogContent className="neo-subtle max-w-[440px] rounded-2xl border border-white/60 bg-[#f8f9ff] p-6 text-[#0d1c2e] sm:p-8">
                        <div className="flex flex-col items-center text-center">
                            {/* Subtle confirmation icon matching page theme */}
                            <div className="neo-subtle mb-4 flex size-12 items-center justify-center rounded-full border border-white/70 bg-[#f0f2f5] p-2 text-[#00609b]">
                                <span className="material-symbols-outlined text-2xl">
                                    help_outline
                                </span>
                            </div>

                            <DialogHeader className="flex flex-col items-center space-y-2 text-center">
                                <DialogTitle className="text-[20px] font-bold text-[#00609b]">
                                    Konfirmasi Kunjungan
                                </DialogTitle>
                                <DialogDescription className="text-[14px] leading-relaxed text-[#404751]">
                                    Apakah Anda yakin data kunjungan yang Anda
                                    masukkan sudah benar?
                                </DialogDescription>
                            </DialogHeader>

                            <p className="mt-2 text-[12px] text-[#404751]/80">
                                Pastikan seluruh data sudah sesuai sebelum
                                menyimpan kunjungan.
                            </p>

                            <DialogFooter className="mt-6 flex w-full flex-row justify-center gap-3">
                                <button
                                    type="button"
                                    onClick={() => setIsConfirmOpen(false)}
                                    disabled={processing}
                                    className="neo-raised active:neo-recessed flex-1 rounded-lg border border-white/70 bg-[#f8f9ff] px-4 py-2.5 text-[14px] font-semibold text-[#00609b] transition-all duration-200 disabled:opacity-50"
                                >
                                    Batal
                                </button>
                                <button
                                    type="button"
                                    onClick={handleConfirmSubmit}
                                    disabled={processing}
                                    className="neo-raised active:neo-recessed flex flex-1 items-center justify-center gap-2 rounded-lg bg-[#067ac1] px-4 py-2.5 text-[14px] font-semibold text-white transition-all duration-200 hover:bg-[#00609b] disabled:opacity-50"
                                >
                                    {processing && (
                                        <span className="material-symbols-outlined animate-spin text-sm">
                                            progress_activity
                                        </span>
                                    )}
                                    {processing
                                        ? 'Menyimpan...'
                                        : 'Simpan Kunjungan'}
                                </button>
                            </DialogFooter>
                        </div>
                    </DialogContent>
                </Dialog>

                {/* Custom Neumorphic Service Closed Information Dialog */}
                <Dialog
                    open={isClosedModalOpen}
                    onOpenChange={(open) => {
                        if (!open) {
                            handleBackToHome();
                        } else {
                            setIsClosedModalOpen(true);
                        }
                    }}
                >
                    <DialogContent className="neo-subtle max-w-[420px] rounded-2xl border border-white/60 bg-[#f8f9ff] p-6 text-[#0d1c2e] sm:p-8">
                        <div className="flex flex-col items-center text-center">
                            {/* Warning/info icon */}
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
                                    {scheduleStatus.reason}
                                </DialogDescription>
                            </DialogHeader>

                            {/* Schedule Info Box */}
                            <div className="neo-sunken mt-4 w-full rounded-xl border border-white/80 bg-[#f0f2f5] p-3.5 text-left">
                                <span className="mb-1.5 block text-[11px] font-semibold tracking-wider text-[#00609b] uppercase">
                                    Jadwal Layanan
                                </span>
                                <div className="flex items-center justify-between text-[13px] font-medium text-[#0d1c2e]">
                                    <span>Senin–Kamis</span>
                                    <span className="font-semibold text-[#067ac1]">
                                        08.00–16.00 WIB
                                    </span>
                                </div>
                            </div>

                            <p className="mt-4 text-[12px] leading-relaxed text-[#404751]/80">
                                {scheduleStatus.actionText}
                            </p>

                            <DialogFooter className="mt-6 flex w-full flex-row justify-center gap-3">
                                <button
                                    type="button"
                                    onClick={handleBackToHome}
                                    className="neo-raised active:neo-recessed flex-1 rounded-lg border border-white/70 bg-[#f8f9ff] px-4 py-2.5 text-[14px] font-semibold text-[#00609b] transition-all duration-200"
                                >
                                    Kembali
                                </button>
                                <button
                                    type="button"
                                    onClick={handleGoToAppointment}
                                    className="neo-raised active:neo-recessed flex-1 rounded-lg bg-[#067ac1] px-4 py-2.5 text-[14px] font-semibold text-white transition-all duration-200 hover:bg-[#00609b]"
                                >
                                    Ajukan Janji Temu
                                </button>
                            </DialogFooter>
                        </div>
                    </DialogContent>
                </Dialog>
            </div>

            <footer className="w-full pt-4 pb-4 text-center">
                <p className="text-[12px] font-medium text-[#404751]/60">
                    © 2026 Direktorat Sumber Daya - Kementerian Pendidikan
                    Tinggi, Sains, dan Teknologi{' '}
                </p>
            </footer>
        </div>
    );
}
