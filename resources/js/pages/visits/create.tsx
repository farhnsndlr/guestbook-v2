import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ClipboardList,
    FileText,
    Info,
    Upload,
    User,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { Service, Staff as StaffType, Visitor } from '@/types';

type Props = {
    visitors: Visitor[];
    staff: StaffType[];
    services: Service[];
    visitDate: string;
    serviceId?: string | null;
    defaultStaffId: string | null;
    layout_variant: 'admin' | 'staff' | 'front_office';
    isBreakTime?: boolean;
    breakMessage?: string;
};

export default function VisitCreate({
    visitors = [],
    staff = [],
    services = [],
    visitDate,
    serviceId,
    defaultStaffId,
    layout_variant,
    isBreakTime,
    breakMessage,
}: Props) {
    const availableStaff = staff ?? [];
    const availableServices = services ?? [];
    const availableVisitors = visitors ?? [];
    const { data, setData, post, processing, errors } = useForm({
        visitor_id: '',
        appointment_id: '',
        staff_id: defaultStaffId ?? '',
        service_id: serviceId ?? '',
        visit_source: 'Walk-in',
        visit_date: visitDate,
        institution_name: '',
        visitor_position: '',
        institution_type: '',
        notes: '',
        letter: null as File | null,
    });

    const [letterFile, setLetterFile] = useState<File | null>(null);
    const [letterError, setLetterError] = useState<string | null>(null);
    const [isStaffInfoOpen, setIsStaffInfoOpen] = useState(false);
    const [staffError, setStaffError] = useState<string | null>(null);
    const [staffLoading, setStaffLoading] = useState(false);

    const validateLetterFile = (file: File): string | null => {
        if (file.type !== 'application/pdf') {
            return 'File harus berformat PDF.';
        }

        if (file.size > 10 * 1024 * 1024) {
            return 'Ukuran PDF maksimal 10 MB. Pilih file yang lebih kecil.';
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
            setLetterFile(null);
            setData('letter', null);
            e.target.value = '';
            toast.error(err);

            return;
        }

        setLetterError(null);
        setLetterFile(file);
        setData('letter', file);
        e.target.value = '';
    };

    const handleRemoveLetter = () => {
        setLetterFile(null);
        setLetterError(null);
        setData('letter', null);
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

    const selectedVisitor = availableVisitors.find(
        (v) => v.id === data.visitor_id,
    );

    const fetchAvailableStaff = (
        targetDate: string,
        targetServiceId: string,
    ) => {
        if (!targetServiceId) {
            return;
        }

        setStaffLoading(true);
        router.get(
            '/visits/create',
            {
                visit_date: targetDate,
                service_id: targetServiceId,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['staff', 'visitDate', 'defaultStaffId'],
                onSuccess: (page) =>
                    setData((current) =>
                        current.service_id === targetServiceId &&
                        current.visit_date === targetDate
                            ? {
                                  ...current,
                                  staff_id:
                                      (page.props.defaultStaffId as
                                          string | null) ?? '',
                              }
                            : current,
                    ),
                onFinish: () => setStaffLoading(false),
            },
        );
    };

    const handleVisitDateChange = (date: string) => {
        setData((current) => ({ ...current, visit_date: date, staff_id: '' }));

        if (date && data.service_id) {
            fetchAvailableStaff(date, data.service_id);
        }
    };

    const handleServiceChange = (selectedServiceId: string) => {
        setStaffError(null);
        setData((current) => ({
            ...current,
            service_id: selectedServiceId,
            staff_id: '',
        }));

        if (selectedServiceId && data.visit_date) {
            fetchAvailableStaff(data.visit_date, selectedServiceId);
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (data.visit_source === 'Walk-in' && isBreakTime) {
            toast.error(
                breakMessage ||
                    'Layanan sedang istirahat pada pukul 12.00–13.00 WIB.',
            );

            return;
        }

        if (
            data.visit_source !== 'Walk-in' &&
            data.service_id &&
            !data.staff_id
        ) {
            const message =
                availableStaff.length === 0
                    ? 'Tidak ada pegawai tersedia untuk layanan dan tanggal ini. Pilih layanan atau tanggal lain.'
                    : 'Pegawai Tujuan wajib dipilih.';
            setStaffError(message);
            toast.error(message);

            return;
        }

        if (!letterFile) {
            setLetterError('Surat tugas wajib dilampirkan.');

            return;
        }

        const fileError = validateLetterFile(letterFile);

        if (fileError) {
            setLetterError(fileError);
            toast.error(fileError);

            return;
        }

        post('/visits', {
            preserveState: true,
            onSuccess: () =>
                toast.success('Kunjungan langsung berhasil dibuat.'),
            onError: (submissionErrors) =>
                toast.error(
                    submissionErrors.letter ??
                        'Periksa kembali formulir yang diisi.',
                ),
        });
    };

    const inputClass =
        'h-11 w-full rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60';
    const labelClass = 'text-sm font-semibold text-muted-foreground';
    const textareaClass =
        'w-full rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60 resize-y';

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Tambah Kunjungan Langsung" />

            <main className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                {/* Header */}
                <section className="neo-subtle rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex items-center gap-3">
                        <Link
                            href="/visits"
                            aria-label="Kembali ke Kunjungan Langsung"
                            className="neo-raised active:neo-recessed flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-muted-foreground hover:text-primary"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-foreground">
                                Tambah Kunjungan Langsung
                            </h1>
                            <p className="mt-0.5 text-sm text-muted-foreground">
                                Buat data kunjungan langsung baru untuk
                                pengunjung.
                            </p>
                        </div>
                    </div>
                </section>

                {/* Break Time Alert */}
                {isBreakTime && data.visit_source === 'Walk-in' && (
                    <div className="neo-subtle flex items-start gap-3 rounded-xl border border-amber-300/60 bg-amber-500/10 p-4 text-amber-700 dark:text-amber-300">
                        <Info className="mt-0.5 h-5 w-5 shrink-0" />
                        <div>
                            <p className="text-sm font-semibold">
                                {breakMessage ||
                                    'Layanan sedang istirahat pada pukul 12.00–13.00 WIB.'}
                            </p>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                Pembuatan kunjungan langsung dibatasi selama jam
                                istirahat.
                            </p>
                        </div>
                    </div>
                )}

                {/* Form */}
                <form onSubmit={handleSubmit} className="flex flex-col gap-4">
                    {/* Informasi Pengunjung */}
                    <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                            <User className="h-4 w-4 text-primary" />
                            Informasi Pengunjung
                        </h2>
                        <div className="space-y-1.5">
                            <Label htmlFor="visitor_id" className={labelClass}>
                                Pengunjung{' '}
                                <span className="text-destructive">*</span>
                            </Label>
                            <Select
                                value={data.visitor_id}
                                onValueChange={(val) =>
                                    setData('visitor_id', val)
                                }
                            >
                                <SelectTrigger
                                    id="visitor_id"
                                    className={inputClass}
                                >
                                    <SelectValue placeholder="Pilih pengunjung..." />
                                </SelectTrigger>
                                <SelectContent>
                                    {availableVisitors.map((v) => (
                                        <SelectItem key={v.id} value={v.id}>
                                            {v.name} ({v.phone})
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.visitor_id} />
                        </div>

                        {selectedVisitor && (
                            <div className="neo-sunken mt-4 flex flex-wrap gap-x-6 gap-y-1 rounded-lg border border-border bg-card px-4 py-3">
                                <p className="text-sm text-foreground">
                                    <span className="font-medium text-muted-foreground">
                                        Nama:{' '}
                                    </span>
                                    {selectedVisitor.name}
                                </p>
                                <p className="text-sm text-foreground">
                                    <span className="font-medium text-muted-foreground">
                                        Instansi:{' '}
                                    </span>
                                    {selectedVisitor.institution_name || '—'}
                                </p>
                                <p className="text-sm text-foreground">
                                    <span className="font-medium text-muted-foreground">
                                        Telepon:{' '}
                                    </span>
                                    {selectedVisitor.phone || '—'}
                                </p>
                            </div>
                        )}
                    </section>

                    {/* Detail Kunjungan Langsung */}
                    <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                            <ClipboardList className="h-4 w-4 text-primary" />
                            Detail Kunjungan Langsung
                        </h2>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="visit_date"
                                    className={labelClass}
                                >
                                    Tanggal Kunjungan{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="visit_date"
                                    type="date"
                                    value={data.visit_date}
                                    onChange={(event) =>
                                        handleVisitDateChange(
                                            event.target.value,
                                        )
                                    }
                                    className={inputClass}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="visit_source"
                                    className={labelClass}
                                >
                                    Sumber Kunjungan{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <Select
                                    value={data.visit_source}
                                    onValueChange={(v) => {
                                        setData('visit_source', v);

                                        if (v !== 'Appointment') {
                                            setData('appointment_id', '');
                                        }
                                    }}
                                >
                                    <SelectTrigger
                                        id="visit_source"
                                        className={inputClass}
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="Walk-in">
                                            Walk-in
                                        </SelectItem>
                                        <SelectItem value="Appointment">
                                            Janji Temu
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.visit_source} />
                            </div>

                            {data.visit_source === 'Appointment' && (
                                <div className="space-y-1.5">
                                    <Label
                                        htmlFor="appointment_id"
                                        className={labelClass}
                                    >
                                        ID Janji Temu{' '}
                                        <span className="text-xs font-normal text-muted-foreground/70">
                                            (Opsional)
                                        </span>
                                    </Label>
                                    <Input
                                        id="appointment_id"
                                        type="text"
                                        placeholder="ID Janji Temu"
                                        value={data.appointment_id}
                                        onChange={(e) =>
                                            setData(
                                                'appointment_id',
                                                e.target.value,
                                            )
                                        }
                                        className={inputClass}
                                    />
                                    <InputError
                                        message={errors.appointment_id}
                                    />
                                </div>
                            )}

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="service_id"
                                    className={labelClass}
                                >
                                    Layanan{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <Select
                                    value={data.service_id}
                                    onValueChange={handleServiceChange}
                                >
                                    <SelectTrigger
                                        id="service_id"
                                        className={inputClass}
                                    >
                                        <SelectValue placeholder="Pilih layanan..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {availableServices.map((s) => (
                                            <SelectItem key={s.id} value={s.id}>
                                                {s.name} ({s.code})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.service_id} />
                            </div>

                            {data.visit_source !== 'Walk-in' && (
                                <div className="space-y-1.5">
                                    <div className="flex items-center gap-1">
                                        <Label
                                            htmlFor="staff_id"
                                            className={labelClass}
                                        >
                                            Pegawai Tujuan{' '}
                                            <span className="text-destructive">
                                                *
                                            </span>
                                        </Label>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setIsStaffInfoOpen(
                                                    (open) => !open,
                                                )
                                            }
                                            className="relative z-10 flex size-11 shrink-0 touch-manipulation items-center justify-center rounded-full text-muted-foreground hover:text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            aria-label="Informasi Pegawai Tujuan"
                                            aria-expanded={isStaffInfoOpen}
                                            aria-controls="staff-target-info"
                                        >
                                            <Info
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </div>
                                    {isStaffInfoOpen ? (
                                        <div
                                            id="staff-target-info"
                                            role="note"
                                            className="relative z-20 rounded-xl border border-border bg-card p-3 pr-12 text-sm text-muted-foreground shadow-sm"
                                        >
                                            PIC dipilih melalui penugasan
                                            setelah registrasi walk-in. Presensi
                                            individu tidak diwajibkan; tim
                                            pengampu harus tersedia pada tanggal
                                            kunjungan.
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setIsStaffInfoOpen(false)
                                                }
                                                className="absolute top-0 right-0 flex size-11 touch-manipulation items-center justify-center rounded-full hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                aria-label="Tutup informasi Pegawai Tujuan"
                                            >
                                                <X
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                            </button>
                                        </div>
                                    ) : null}
                                    <Select
                                        value={data.staff_id}
                                        onValueChange={(val) => {
                                            setStaffError(null);
                                            setData('staff_id', val);
                                        }}
                                        disabled={
                                            !data.service_id ||
                                            staffLoading ||
                                            availableStaff.length === 0
                                        }
                                    >
                                        <SelectTrigger
                                            id="staff_id"
                                            className={inputClass}
                                        >
                                            <SelectValue
                                                placeholder={
                                                    staffLoading
                                                        ? 'Memuat pegawai yang tersedia...'
                                                        : !data.service_id
                                                          ? 'Pilih layanan terlebih dahulu.'
                                                          : availableStaff.length ===
                                                              0
                                                            ? 'Tidak ada PIC eligible dari tim pengampu yang tersedia.'
                                                            : 'Pilih pegawai eligible...'
                                                }
                                            />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {staffLoading ? (
                                                <div className="flex items-center justify-center gap-2 px-2 py-4 text-sm text-muted-foreground">
                                                    <Spinner className="size-4" />
                                                    Memuat pegawai yang
                                                    tersedia...
                                                </div>
                                            ) : !data.service_id ? (
                                                <div className="px-2 py-4 text-center text-sm text-muted-foreground">
                                                    Pilih layanan terlebih
                                                    dahulu.
                                                </div>
                                            ) : availableStaff.length === 0 ? (
                                                <div className="px-2 py-4 text-center text-sm text-muted-foreground">
                                                    Tidak ada PIC eligible dari
                                                    tim pengampu yang tersedia.
                                                </div>
                                            ) : (
                                                availableStaff.map((s) => (
                                                    <SelectItem
                                                        key={s.id}
                                                        value={s.id}
                                                    >
                                                        {s.name}{' '}
                                                        {s.id === defaultStaffId
                                                            ? '(Penanggung Jawab Awal)'
                                                            : ''}
                                                    </SelectItem>
                                                ))
                                            )}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={
                                            errors.staff_id ??
                                            staffError ??
                                            undefined
                                        }
                                    />
                                    {data.service_id && !defaultStaffId && (
                                        <p
                                            role="status"
                                            className="text-sm text-amber-700"
                                        >
                                            Owner atau ketua tim eligible belum
                                            tersedia. Pilih PIC yang sah secara
                                            manual.
                                        </p>
                                    )}
                                    {!staffLoading &&
                                    data.service_id &&
                                    availableStaff.length === 0 ? (
                                        <p className="text-sm font-medium text-destructive">
                                            Tidak ada pegawai tersedia untuk
                                            layanan dan tanggal ini. Pilih
                                            layanan atau tanggal lain.
                                        </p>
                                    ) : null}
                                </div>
                            )}
                            {data.visit_source === 'Walk-in' && (
                                <p className="text-sm text-muted-foreground">
                                    PIC ditetapkan melalui penugasan oleh
                                    operator setelah registrasi.
                                </p>
                            )}

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="visitor_position"
                                    className={labelClass}
                                >
                                    Jabatan Pengunjung{' '}
                                    <span className="text-xs font-normal text-muted-foreground/70">
                                        (Opsional)
                                    </span>
                                </Label>
                                <Input
                                    id="visitor_position"
                                    type="text"
                                    placeholder="Jabatan di instansi"
                                    value={data.visitor_position}
                                    onChange={(e) =>
                                        setData(
                                            'visitor_position',
                                            e.target.value,
                                        )
                                    }
                                    className={inputClass}
                                />
                                <InputError message={errors.visitor_position} />
                            </div>

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="institution_name"
                                    className={labelClass}
                                >
                                    Instansi{' '}
                                    <span className="text-xs font-normal text-muted-foreground/70">
                                        (Opsional)
                                    </span>
                                </Label>
                                <Input
                                    id="institution_name"
                                    type="text"
                                    placeholder="Nama instansi"
                                    value={data.institution_name}
                                    onChange={(e) =>
                                        setData(
                                            'institution_name',
                                            e.target.value,
                                        )
                                    }
                                    className={inputClass}
                                />
                                <InputError message={errors.institution_name} />
                            </div>

                            <div className="space-y-1.5 sm:col-span-2">
                                <Label
                                    htmlFor="institution_type"
                                    className={labelClass}
                                >
                                    Jenis Instansi{' '}
                                    <span className="text-xs font-normal text-muted-foreground/70">
                                        (Opsional)
                                    </span>
                                </Label>
                                <Input
                                    id="institution_type"
                                    type="text"
                                    placeholder="Jenis instansi"
                                    value={data.institution_type}
                                    onChange={(e) =>
                                        setData(
                                            'institution_type',
                                            e.target.value,
                                        )
                                    }
                                    className={inputClass}
                                />
                                <InputError message={errors.institution_type} />
                            </div>
                        </div>
                    </section>

                    {/* Catatan */}
                    <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                            <ClipboardList className="h-4 w-4 text-primary" />
                            Catatan
                        </h2>
                        <div className="space-y-1.5">
                            <Label htmlFor="notes" className={labelClass}>
                                Catatan{' '}
                                <span className="text-xs font-normal text-muted-foreground/70">
                                    (Opsional)
                                </span>
                            </Label>
                            <Textarea
                                id="notes"
                                placeholder="Catatan kunjungan..."
                                value={data.notes}
                                onChange={(e) =>
                                    setData('notes', e.target.value)
                                }
                                rows={3}
                                className={textareaClass}
                            />
                            <InputError message={errors.notes} />
                        </div>
                    </section>

                    {/* Surat Tugas */}
                    <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                            <FileText className="h-4 w-4 text-primary" />
                            Surat Tugas
                        </h2>
                        <div className="space-y-1.5">
                            <Label htmlFor="letter" className={labelClass}>
                                Surat Tugas{' '}
                                <span className="text-destructive">*</span>
                            </Label>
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
                            <p className="text-xs text-muted-foreground/70">
                                Unggah surat tugas dalam format PDF, maksimal 10
                                MB.
                            </p>
                            {(errors.letter ||
                                letterError ||
                                (!letterFile && !processing)) && (
                                <p className="text-sm font-medium text-destructive">
                                    {errors.letter ??
                                        letterError ??
                                        'Surat tugas wajib dilampirkan.'}
                                </p>
                            )}
                            {!errors.letter && !letterError && letterFile && (
                                <p className="text-xs text-muted-foreground/70">
                                    Tidak punya surat tugas? Silakan menuju
                                    Front Desk di lantai utama gedung.
                                </p>
                            )}
                        </div>
                    </section>

                    {/* Actions */}
                    <section className="flex flex-col-reverse items-stretch gap-3 sm:flex-row sm:items-center sm:justify-end">
                        <Link
                            href="/visits"
                            className="neo-raised active:neo-recessed inline-flex h-11 items-center justify-center rounded-xl border border-border bg-card px-5 text-sm font-medium text-muted-foreground hover:text-foreground"
                        >
                            Batal
                        </Link>
                        <Button
                            type="submit"
                            disabled={
                                processing ||
                                (data.visit_source === 'Walk-in' && isBreakTime)
                            }
                            className="neo-raised active:neo-recessed h-11 rounded-xl bg-primary px-5 text-sm font-medium text-primary-foreground hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {processing ? (
                                <Spinner className="mr-2 h-4 w-4" />
                            ) : (
                                <ClipboardList className="mr-2 h-4 w-4" />
                            )}
                            {processing
                                ? 'Menyimpan...'
                                : data.visit_source === 'Walk-in' && isBreakTime
                                  ? 'Jam Istirahat'
                                  : 'Tambah Kunjungan Langsung'}
                        </Button>
                    </section>
                </form>
            </main>
        </AdminDashboardLayout>
    );
}
