import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, CalendarPlus, User } from 'lucide-react';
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
import type { Appointment, Service, Staff as StaffType } from '@/types';

type Props = {
    appointment: Appointment;
    staff: StaffType[];
    defaultStaffId: string | null;
    services: Service[];
    layout_variant: 'admin' | 'staff';
};

function initials(name?: string | null): string {
    return (
        (name ?? '')
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part[0]?.toUpperCase() ?? '')
            .join('') || '?'
    );
}

export default function AppointmentEdit({
    appointment,
    staff,
    services,
    defaultStaffId,
    layout_variant,
}: Props) {
    const { data, setData, put, processing, errors, transform } = useForm({
        staff_id: appointment.staff_id,
        service_id: appointment.service_id,
        scheduled_at: appointment.scheduled_at.slice(0, 16),
        purpose: appointment.purpose || '',
        description: appointment.description || '',
    });

    const availableStaff = staff;

    const handleServiceChange = (val: string) => {
        setData('service_id', val);
        router.get(
            `/appointments/${appointment.id}/edit`,
            { service_id: val },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onSuccess: (page) =>
                    setData((current) =>
                        current.service_id === val
                            ? {
                                  ...current,
                                  staff_id: (
                                      page.props.staff as StaffType[]
                                  ).some(
                                      (member) =>
                                          member.id === current.staff_id,
                                  )
                                      ? current.staff_id
                                      : null,
                              }
                            : current,
                    ),
            },
        );
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        transform((fields) => ({ ...fields, staff_id: undefined }));
        put(`/appointments/${appointment.id}`, {
            onSuccess: () => toast.success('Janji temu berhasil diperbarui.'),
            onError: () => toast.error('Periksa kembali formulir yang diisi.'),
        });
    };

    const inputClass =
        'h-11 w-full rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60';
    const labelClass = 'text-sm font-semibold text-muted-foreground';
    const textareaClass =
        'w-full rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60 resize-y';

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title={`Ubah Janji Temu - ${appointment.visitor?.name}`} />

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
                                Ubah Janji Temu
                            </h1>
                            <p className="mt-0.5 text-sm text-muted-foreground">
                                Perbarui informasi janji temu.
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
                        <div className="neo-sunken flex items-center gap-3 rounded-lg border border-border bg-card px-4 py-3">
                            <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border border-border bg-card text-xs font-semibold text-primary">
                                {initials(appointment.visitor?.name)}
                            </div>
                            <div className="min-w-0">
                                <p className="truncate text-sm font-medium text-foreground">
                                    {appointment.visitor?.name ?? '—'}
                                </p>
                                <p className="truncate text-xs text-muted-foreground/70">
                                    {[
                                        appointment.visitor?.institution_name,
                                        appointment.visitor?.phone,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ') || '—'}
                                </p>
                            </div>
                        </div>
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
                                    onValueChange={handleServiceChange}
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
                                    value={data.staff_id ?? undefined}
                                    onValueChange={(val) =>
                                        setData('staff_id', val)
                                    }
                                    disabled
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
                                <p className="text-sm text-muted-foreground">
                                    Perubahan PIC melalui penugasan resmi pada
                                    detail janji temu. Layanan baru dapat
                                    melepas penugasan yang tidak sesuai.
                                </p>
                                {data.service_id && !defaultStaffId && (
                                    <p
                                        role="status"
                                        className="text-sm text-amber-700"
                                    >
                                        Owner atau ketua tim eligible belum
                                        tersedia. Tidak ada PIC otomatis.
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

                    {/* Actions */}
                    <section className="flex flex-col-reverse items-stretch gap-3 sm:flex-row sm:items-center sm:justify-end">
                        <Link
                            href={`/appointments/${appointment.id}`}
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
                            {processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                        </Button>
                    </section>
                </form>
            </main>
        </AdminDashboardLayout>
    );
}
