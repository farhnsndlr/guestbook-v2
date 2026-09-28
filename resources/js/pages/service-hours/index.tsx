import { Head, useForm } from '@inertiajs/react';
import { CheckCircle2, RotateCcw, Save, XCircle } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Spinner } from '@/components/ui/spinner';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';

type ScheduleItem = {
    id: number;
    day_of_week: number;
    day_name: string;
    is_active: boolean;
    open_time: string;
    close_time: string;
    notes: string | null;
};
type CurrentStatus = {
    is_open: boolean;
    reason: string | null;
    message: string | null;
};
type Props = {
    schedules: ScheduleItem[];
    summary: string;
    currentStatus: CurrentStatus;
    layout_variant?: 'admin' | 'front_office';
};
type ScheduleForm = {
    day_of_week: number;
    day_name: string;
    is_active: boolean;
    open_time: string;
    close_time: string;
    notes: string;
};

export default function ServiceHoursIndex({
    schedules,
    summary,
    currentStatus,
    layout_variant = 'admin',
}: Props) {
    const [resetOpen, setResetOpen] = useState(false);
    const { data, setData, put, processing, errors } = useForm<{
        schedules: ScheduleForm[];
    }>({
        schedules: schedules.map((item) => ({
            ...item,
            open_time: item.open_time?.substring(0, 5) || '08:00',
            close_time: item.close_time?.substring(0, 5) || '16:00',
            notes: item.notes || '',
        })),
    });

    const updateSchedule = (index: number, values: Partial<ScheduleForm>) =>
        setData(
            'schedules',
            data.schedules.map((schedule, scheduleIndex) =>
                scheduleIndex === index ? { ...schedule, ...values } : schedule,
            ),
        );
    const resetDefault = () => {
        setData(
            'schedules',
            data.schedules.map((schedule) => {
                const isActive =
                    schedule.day_of_week >= 1 && schedule.day_of_week <= 4;

                return {
                    ...schedule,
                    is_active: isActive,
                    open_time: '08:00',
                    close_time: '16:00',
                    notes: isActive
                        ? 'Layanan reguler'
                        : schedule.day_of_week === 5
                          ? 'Hari nonaktif'
                          : 'Hari libur',
                };
            }),
        );
        setResetOpen(false);
        toast.info(
            'Jadwal default siap diterapkan. Klik Simpan Perubahan untuk menyimpan.',
        );
    };
    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        put('/service-hours', {
            preserveScroll: true,
            onSuccess: () =>
                toast.success('Jadwal layanan berhasil diperbarui.'),
            onError: () =>
                toast.error(
                    'Jadwal layanan gagal diperbarui. Silakan coba lagi.',
                ),
        });
    };

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Kelola Waktu Layanan" />
            <main className="flex w-full min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Kelola Waktu Layanan
                            </h1>
                            <p className="mt-1 text-xs text-muted-foreground sm:text-sm">
                                Atur hari dan jam operasional untuk pendaftaran
                                kunjungan langsung (walk-in).
                            </p>
                        </div>
                        <button
                            type="button"
                            onClick={() => setResetOpen(true)}
                            disabled={processing}
                            className="neo-raised active:neo-recessed inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl border border-border bg-card px-5 text-sm font-semibold transition-colors hover:bg-secondary disabled:opacity-50"
                        >
                            <RotateCcw className="size-4" />
                            Reset Default
                        </button>
                    </div>
                </section>

                <section className="neo-sunken rounded-2xl border border-border bg-card p-4 sm:p-5">
                    <h2 className="text-sm font-semibold">
                        Status Layanan Saat Ini
                    </h2>
                    <div className="mt-3 flex items-start gap-3">
                        <span
                            className={`mt-1 size-2.5 shrink-0 rounded-full ${currentStatus.is_open ? 'bg-emerald-500' : 'bg-amber-500'}`}
                            aria-hidden="true"
                        />
                        <div>
                            <p
                                className={`font-semibold ${currentStatus.is_open ? 'text-emerald-700' : 'text-amber-800'}`}
                            >
                                {currentStatus.is_open
                                    ? 'Layanan Buka'
                                    : 'Layanan Tutup'}
                            </p>
                            <p className="mt-0.5 text-sm text-foreground">
                                {summary}
                            </p>
                            {!currentStatus.is_open && currentStatus.reason && (
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {currentStatus.reason}
                                </p>
                            )}
                            <p className="mt-2 text-xs leading-5 text-muted-foreground">
                                Jadwal aktif digunakan untuk menentukan apakah
                                pendaftaran kunjungan langsung tersedia.
                            </p>
                        </div>
                    </div>
                </section>

                <form onSubmit={submit} className="flex flex-col gap-4">
                    <section className="neo-sunken overflow-hidden rounded-xl border border-border bg-card">
                        <header className="border-b border-border px-4 py-4 sm:px-5">
                            <h2 className="font-bold">Jadwal Operasional</h2>
                            <p className="mt-1 text-xs text-muted-foreground sm:text-sm">
                                Tentukan hari dan jam layanan yang tersedia
                                untuk pendaftaran kunjungan langsung.
                            </p>
                        </header>
                        <div className="hidden lg:block">
                            <table className="w-full table-fixed text-left text-sm">
                                <thead>
                                    <tr className="border-b border-border bg-muted/30 text-xs font-semibold tracking-[0.05em] text-muted-foreground/80 uppercase">
                                        <th className="w-[18%] px-5 py-3.5">
                                            Hari
                                        </th>
                                        <th className="w-[16%] px-5 py-3.5">
                                            Jam Buka
                                        </th>
                                        <th className="w-[16%] px-5 py-3.5">
                                            Jam Tutup
                                        </th>
                                        <th className="px-5 py-3.5">
                                            Keterangan
                                        </th>
                                        <th className="w-[13%] px-5 py-3.5">
                                            Status
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border/50">
                                    {data.schedules.map((schedule, index) => (
                                        <ScheduleTableRow
                                            key={schedule.day_of_week}
                                            schedule={schedule}
                                            index={index}
                                            processing={processing}
                                            errors={errors}
                                            update={updateSchedule}
                                        />
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <div className="divide-y divide-border/60 lg:hidden">
                            {data.schedules.map((schedule, index) => (
                                <ScheduleCard
                                    key={schedule.day_of_week}
                                    schedule={schedule}
                                    index={index}
                                    processing={processing}
                                    errors={errors}
                                    update={updateSchedule}
                                />
                            ))}
                        </div>
                    </section>
                    <div className="flex justify-end">
                        <button
                            type="submit"
                            disabled={processing}
                            className="neo-raised active:neo-recessed inline-flex h-11 w-full items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:opacity-60 sm:w-auto"
                        >
                            {processing ? (
                                <Spinner className="size-4" />
                            ) : (
                                <Save className="size-4" />
                            )}
                            {processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                        </button>
                    </div>
                </form>
            </main>
            <ConfirmationDialog
                open={resetOpen}
                onOpenChange={setResetOpen}
                title="Reset Jadwal?"
                description="Jadwal operasional akan dikembalikan ke pengaturan default."
                confirmText="Reset Jadwal"
                cancelText="Batal"
                variant="default"
                loading={false}
                onConfirm={resetDefault}
            />
        </AdminDashboardLayout>
    );
}

type RowProps = {
    schedule: ScheduleForm;
    index: number;
    processing: boolean;
    errors: Record<string, string>;
    update: (index: number, values: Partial<ScheduleForm>) => void;
};
function Toggle({
    schedule,
    index,
    processing,
    update,
}: Pick<RowProps, 'schedule' | 'index' | 'processing' | 'update'>) {
    return (
        <button
            type="button"
            role="switch"
            aria-label={`${schedule.is_active ? 'Nonaktifkan' : 'Aktifkan'} layanan hari ${schedule.day_name}`}
            aria-checked={schedule.is_active}
            disabled={processing}
            onClick={() => update(index, { is_active: !schedule.is_active })}
            className={`relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:opacity-50 ${schedule.is_active ? 'bg-primary' : 'bg-muted-foreground/30'}`}
        >
            <span
                className={`pointer-events-none mt-0.5 size-5 rounded-full bg-white shadow-sm transition-transform ${schedule.is_active ? 'translate-x-5' : 'translate-x-0.5'}`}
            />
        </button>
    );
}
function Status({ active }: { active: boolean }) {
    return active ? (
        <span className="neo-sunken inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-2.5 py-1 text-xs font-semibold text-emerald-700">
            <CheckCircle2 className="size-3 text-emerald-500" />
            Aktif
        </span>
    ) : (
        <span className="neo-sunken inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-2.5 py-1 text-xs font-semibold text-muted-foreground">
            <XCircle className="size-3" />
            Nonaktif
        </span>
    );
}
function Field({
    id,
    label,
    type,
    value,
    disabled,
    onChange,
}: {
    id: string;
    label: string;
    type: 'time' | 'text';
    value: string;
    disabled: boolean;
    onChange: (value: string) => void;
}) {
    return (
        <label htmlFor={id} className="block min-w-0">
            <span className="mb-1.5 block text-xs font-semibold text-muted-foreground lg:sr-only">
                {label}
            </span>
            <input
                id={id}
                type={type}
                value={value}
                disabled={disabled}
                placeholder={
                    type === 'text' ? 'Contoh: Layanan reguler' : undefined
                }
                onChange={(event) => onChange(event.target.value)}
                className="form-control h-10"
            />
        </label>
    );
}
function ErrorMessage({ errors, index }: Pick<RowProps, 'errors' | 'index'>) {
    const message =
        errors[`schedules.${index}.open_time`] ||
        errors[`schedules.${index}.close_time`] ||
        errors[`schedules.${index}.is_active`];

    return message ? (
        <p role="alert" className="mt-2 text-xs font-semibold text-destructive">
            {message}
        </p>
    ) : null;
}
function ScheduleTableRow({
    schedule,
    index,
    processing,
    errors,
    update,
}: RowProps) {
    return (
        <tr
            className={`transition-colors ${schedule.is_active ? 'hover:bg-muted/20' : 'bg-muted/25'}`}
        >
            <td className="px-5 py-4">
                <div className="flex items-center gap-3">
                    <Toggle
                        schedule={schedule}
                        index={index}
                        processing={processing}
                        update={update}
                    />
                    <strong>{schedule.day_name}</strong>
                </div>
            </td>
            <td className="px-5 py-4">
                <Field
                    id={`open-${index}`}
                    label="Jam Buka"
                    type="time"
                    value={schedule.open_time}
                    disabled={!schedule.is_active || processing}
                    onChange={(open_time) => update(index, { open_time })}
                />
            </td>
            <td className="px-5 py-4">
                <Field
                    id={`close-${index}`}
                    label="Jam Tutup"
                    type="time"
                    value={schedule.close_time}
                    disabled={!schedule.is_active || processing}
                    onChange={(close_time) => update(index, { close_time })}
                />
            </td>
            <td className="px-5 py-4">
                <Field
                    id={`notes-${index}`}
                    label="Keterangan"
                    type="text"
                    value={schedule.notes}
                    disabled={!schedule.is_active || processing}
                    onChange={(notes) => update(index, { notes })}
                />
                <ErrorMessage errors={errors} index={index} />
            </td>
            <td className="px-5 py-4">
                <Status active={schedule.is_active} />
            </td>
        </tr>
    );
}
function ScheduleCard({
    schedule,
    index,
    processing,
    errors,
    update,
}: RowProps) {
    return (
        <article
            className={`p-4 ${schedule.is_active ? 'bg-card' : 'bg-muted/25'}`}
        >
            <div className="flex items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                    <Toggle
                        schedule={schedule}
                        index={index}
                        processing={processing}
                        update={update}
                    />
                    <strong>{schedule.day_name}</strong>
                </div>
                <Status active={schedule.is_active} />
            </div>
            <div className="mt-4 grid grid-cols-2 gap-3">
                <Field
                    id={`mobile-open-${index}`}
                    label="Jam Buka"
                    type="time"
                    value={schedule.open_time}
                    disabled={!schedule.is_active || processing}
                    onChange={(open_time) => update(index, { open_time })}
                />
                <Field
                    id={`mobile-close-${index}`}
                    label="Jam Tutup"
                    type="time"
                    value={schedule.close_time}
                    disabled={!schedule.is_active || processing}
                    onChange={(close_time) => update(index, { close_time })}
                />
                <div className="col-span-2">
                    <Field
                        id={`mobile-notes-${index}`}
                        label="Keterangan"
                        type="text"
                        value={schedule.notes}
                        disabled={!schedule.is_active || processing}
                        onChange={(notes) => update(index, { notes })}
                    />
                </div>
            </div>
            <ErrorMessage errors={errors} index={index} />
        </article>
    );
}
