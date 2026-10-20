import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarDays,
    CalendarPlus,
    FileText,
    Upload,
    User,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { DateTimePicker } from '@/components/ui/date-time-picker';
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
    selectedServiceId?: string | null;
    defaultStaffId: string | null;
    layout_variant: 'admin' | 'staff';
};

export default function AppointmentCreate({
    visitors,
    staff,
    services,
    selectedServiceId,
    defaultStaffId,
}: Props) {
    const { data, setData, post, processing, errors } = useForm({
        visitor_id: '',
        staff_id: defaultStaffId ?? '',
        service_id: selectedServiceId ?? '',
        scheduled_at: '',
        purpose: '',
        description: '',
        letter: null as File | null,
    });

    const [letterFile, setLetterFile] = useState<File | null>(null);
    const [letterError, setLetterError] = useState<string | null>(null);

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

    const availableStaff = staff;

    const selectedVisitor = visitors.find((v) => v.id === data.visitor_id);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (!letterFile) {
            setLetterError('Surat tugas wajib dilampirkan.');

            return;
        }

        setData('letter', letterFile);
        post('/appointments', {
            onSuccess: () => toast.success('Janji temu berhasil dibuat.'),
            onError: () => toast.error('Periksa kembali formulir yang diisi.'),
        });
    };

    const inputClass =
        'h-11 w-full rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60';
    const labelClass = 'text-sm font-semibold text-muted-foreground';
    const textareaClass =
        'w-full rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60 resize-y';

    return (
        <AdminDashboardLayout>
            <Head title="Tambah Janji Temu" />

            <main className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                {/* Header */}
                <section className="neo-subtle rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex items-center gap-3">
                        <Link
                            href="/appointments"
                            aria-label="Kembali ke Janji Temu"
                            className="neo-raised active:neo-recessed flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-muted-foreground hover:text-primary"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-foreground">
                                Tambah Janji Temu
                            </h1>
                            <p className="mt-0.5 text-sm text-muted-foreground">
                                Buat janji temu baru untuk pengunjung.
                            </p>
                        </div>
                    </div>
                </section>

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
                                    {visitors.map((v) => (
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

                    {/* Detail Janji Temu */}
                    <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                            <CalendarDays className="h-4 w-4 text-primary" />
                            Detail Janji Temu
                        </h2>
                        <div className="grid gap-4 sm:grid-cols-2">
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
                                    onValueChange={(val) => {
                                        setData((current) => ({
                                            ...current,
                                            service_id: val,
                                            staff_id: '',
                                        }));
                                        router.get(
                                            '/appointments/create',
                                            { service_id: val },
                                            {
                                                preserveState: true,
                                                preserveScroll: true,
                                                replace: true,
                                                onSuccess: (page) =>
                                                    setData((current) =>
                                                        current.service_id ===
                                                        val
                                                            ? {
                                                                  ...current,
                                                                  staff_id:
                                                                      (page
                                                                          .props
                                                                          .defaultStaffId as
                                                                          | string
                                                                          | null) ??
                                                                      '',
                                                              }
                                                            : current,
                                                    ),
                                            },
                                        );
                                    }}
                                >
                                    <SelectTrigger
                                        id="service_id"
                                        className={inputClass}
                                    >
                                        <SelectValue placeholder="Pilih layanan..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {services.map((s) => (
                                            <SelectItem key={s.id} value={s.id}>
                                                {s.name} ({s.code})
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.service_id} />
                            </div>

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="staff_id"
                                    className={labelClass}
                                >
                                    Pegawai{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <Select
                                    value={data.staff_id}
                                    onValueChange={(val) =>
                                        setData('staff_id', val)
                                    }
                                    disabled={!data.service_id}
                                >
                                    <SelectTrigger
                                        id="staff_id"
                                        className={inputClass}
                                    >
                                        <SelectValue
                                            placeholder={
                                                !data.service_id
                                                    ? 'Pilih layanan terlebih dahulu.'
                                                    : 'Pilih pegawai...'
                                            }
                                        />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {!data.service_id ? (
                                            <div className="px-2 py-4 text-center text-sm text-muted-foreground">
                                                Pilih layanan terlebih dahulu.
                                            </div>
                                        ) : availableStaff.length === 0 ? (
                                            <div className="px-2 py-4 text-center text-sm text-muted-foreground">
                                                Belum ada pegawai yang tersedia
                                                untuk layanan ini.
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
                                <InputError message={errors.staff_id} />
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
                            </div>
                        </div>
                    </section>

                    {/* Jadwal & Keterangan */}
                    <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                            <CalendarPlus className="h-4 w-4 text-primary" />
                            Jadwal &amp; Keterangan
                        </h2>
                        <div className="space-y-4">
                            <div>
                                <DateTimePicker
                                    value={data.scheduled_at}
                                    onChange={(val) =>
                                        setData('scheduled_at', val)
                                    }
                                    disabled={processing}
                                    error={errors.scheduled_at}
                                />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="purpose" className={labelClass}>
                                    Tujuan{' '}
                                    <span className="text-xs font-normal text-muted-foreground/70">
                                        (Opsional)
                                    </span>
                                </Label>
                                <Input
                                    id="purpose"
                                    type="text"
                                    placeholder="Tujuan singkat janji temu"
                                    value={data.purpose}
                                    onChange={(e) =>
                                        setData('purpose', e.target.value)
                                    }
                                    className={inputClass}
                                />
                                <InputError message={errors.purpose} />
                            </div>

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="description"
                                    className={labelClass}
                                >
                                    Keterangan{' '}
                                    <span className="text-xs font-normal text-muted-foreground/70">
                                        (Opsional)
                                    </span>
                                </Label>
                                <Textarea
                                    id="description"
                                    placeholder="Keterangan detail keperluan..."
                                    value={data.description}
                                    onChange={(e) =>
                                        setData('description', e.target.value)
                                    }
                                    rows={3}
                                    className={textareaClass}
                                />
                                <InputError message={errors.description} />
                            </div>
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
                                            <span className="font-medium">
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
                            href="/appointments"
                            className="neo-raised active:neo-recessed inline-flex h-11 items-center justify-center rounded-xl border border-border bg-card px-5 text-sm font-medium text-muted-foreground hover:text-foreground"
                        >
                            Batal
                        </Link>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="neo-raised active:neo-recessed h-11 rounded-xl bg-primary px-5 text-sm font-medium text-primary-foreground hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {processing ? (
                                <Spinner className="mr-2 h-4 w-4" />
                            ) : (
                                <CalendarPlus className="mr-2 h-4 w-4" />
                            )}
                            {processing ? 'Menyimpan...' : 'Tambah Janji Temu'}
                        </Button>
                    </section>
                </form>
            </main>
        </AdminDashboardLayout>
    );
}
