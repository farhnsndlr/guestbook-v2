import { Head, useForm } from '@inertiajs/react';
import { Info, RotateCcw, Save } from 'lucide-react';
import React from 'react';
import { toast } from 'sonner';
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

export default function ServiceHoursIndex({
    schedules: initialSchedules,
    summary,
    currentStatus,
    layout_variant = 'admin',
}: Props) {
    const normalizedSchedules = initialSchedules.map((item) => ({
        ...item,
        open_time: item.open_time ? item.open_time.substring(0, 5) : '08:00',
        close_time: item.close_time ? item.close_time.substring(0, 5) : '16:00',
        notes: item.notes || '',
    }));

    const { data, setData, put, processing, errors } = useForm<{
        schedules: {
            day_of_week: number;
            day_name: string;
            is_active: boolean;
            open_time: string;
            close_time: string;
            notes: string;
        }[];
    }>({
        schedules: normalizedSchedules,
    });

    const handleToggleActive = (index: number) => {
        const next = [...data.schedules];
        next[index].is_active = !next[index].is_active;
        setData('schedules', next);
    };

    const handleTimeChange = (
        index: number,
        field: 'open_time' | 'close_time' | 'notes',
        value: string,
    ) => {
        const next = [...data.schedules];
        next[index][field] = value;
        setData('schedules', next);
    };

    const handleResetDefault = () => {
        const defaults = data.schedules.map((item) => {
            const isMonToThu = item.day_of_week >= 1 && item.day_of_week <= 4;

            return {
                ...item,
                is_active: isMonToThu,
                open_time: '08:00',
                close_time: '16:00',
                notes: isMonToThu
                    ? 'Layanan reguler'
                    : item.day_of_week === 5
                      ? 'Hari nonaktif'
                      : 'Hari libur',
            };
        });

        setData('schedules', defaults);
        toast.info(
            'Formulir diatur ulang ke jadwal standar (Senin–Kamis 08:00–16:00). Klik Simpan untuk menerapkan.',
        );
    };

    const handleSubmit = (event: React.FormEvent) => {
        event.preventDefault();
        put('/service-hours', {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Pengaturan waktu layanan berhasil disimpan.');
            },
            onError: () => {
                toast.error(
                    'Gagal menyimpan pengaturan. Mohon periksa kembali input Anda.',
                );
            },
        });
    };

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Kelola Waktu Layanan" />

            <div className="mx-auto flex w-full max-w-6xl min-w-0 flex-1 flex-col gap-5 p-3 sm:p-4 md:p-6">
                <header className="flex flex-col gap-4 rounded-xl border border-border bg-card px-4 py-5 shadow-sm sm:flex-row sm:items-center sm:justify-between sm:px-6">
                    <div className="min-w-0">
                        <p className="text-xs font-semibold tracking-[0.08em] text-primary uppercase">
                            Pengaturan Layanan
                        </p>
                        <h1 className="mt-1 text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            Kelola Waktu Layanan
                        </h1>
                        <p className="mt-2 max-w-2xl text-sm leading-6 text-muted-foreground">
                            Atur hari dan jam operasional untuk pendaftaran
                            kunjungan langsung (walk-in).
                        </p>
                    </div>

                    <button
                        type="button"
                        onClick={handleResetDefault}
                        disabled={processing}
                        className="inline-flex h-10 shrink-0 items-center justify-center gap-2 self-start rounded-lg border border-border bg-card px-4 text-sm font-semibold text-foreground shadow-sm transition-colors hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-50 sm:self-center"
                    >
                        <RotateCcw className="h-4 w-4 text-muted-foreground" />
                        Reset Default
                    </button>
                </header>

                <section
                    aria-label="Ringkasan waktu layanan"
                    className="grid grid-cols-1 gap-4 sm:grid-cols-2"
                >
                    <article className="rounded-xl border border-border bg-card p-5 shadow-sm">
                        <p className="text-xs font-semibold tracking-[0.06em] text-muted-foreground uppercase">
                            Jadwal Aktif Saat Ini
                        </p>
                        <p className="mt-2 text-lg font-bold text-foreground sm:text-xl">
                            {summary}
                        </p>
                        <p className="mt-2 text-sm leading-5 text-muted-foreground">
                            Berlaku otomatis pada formulir buku tamu publik.
                        </p>
                    </article>

                    <article className="rounded-xl border border-border bg-card p-5 shadow-sm">
                        <p className="text-xs font-semibold tracking-[0.06em] text-muted-foreground uppercase">
                            Status Pelayanan Sekarang
                        </p>
                        <div className="mt-2 flex flex-wrap items-center gap-2">
                            <span
                                className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-semibold ${
                                    currentStatus.is_open
                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                        : 'border-amber-200 bg-amber-50 text-amber-800'
                                }`}
                            >
                                <span
                                    className={`h-1.5 w-1.5 rounded-full ${
                                        currentStatus.is_open
                                            ? 'bg-emerald-500'
                                            : 'bg-amber-500'
                                    }`}
                                    aria-hidden="true"
                                />
                                {currentStatus.is_open
                                    ? 'Layanan Buka'
                                    : 'Layanan Tutup'}
                            </span>
                        </div>
                        {!currentStatus.is_open && currentStatus.reason ? (
                            <p className="mt-2 text-sm leading-5 text-muted-foreground">
                                {currentStatus.reason}
                            </p>
                        ) : (
                            <p className="mt-2 text-sm leading-5 text-muted-foreground">
                                Layanan berjalan sesuai jadwal yang aktif.
                            </p>
                        )}
                    </article>
                </section>

                <form onSubmit={handleSubmit} className="flex flex-col gap-5">
                    <section className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
                        <div className="border-b border-border bg-card px-4 py-5 sm:px-6">
                            <h2 className="text-lg font-bold text-foreground">
                                Konfigurasi Hari &amp; Jam Layanan
                            </h2>
                            <p className="mt-1 text-sm leading-5 text-muted-foreground">
                                Aktifkan hari yang tersedia dan tentukan rentang
                                jam layanan.
                            </p>
                        </div>

                        <div className="divide-y divide-border">
                            {data.schedules.map((schedule, index) => {
                                const openError =
                                    errors[
                                        `schedules.${index}.open_time` as keyof typeof errors
                                    ];
                                const closeError =
                                    errors[
                                        `schedules.${index}.close_time` as keyof typeof errors
                                    ];
                                const activeError =
                                    errors[
                                        `schedules.${index}.is_active` as keyof typeof errors
                                    ];

                                return (
                                    <div
                                        key={schedule.day_of_week}
                                        className={
                                            schedule.is_active
                                                ? 'bg-card px-4 py-5 sm:px-6'
                                                : 'bg-secondary/55 px-4 py-5 sm:px-6'
                                        }
                                    >
                                        <div className="grid min-w-0 grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-[minmax(10.5rem,1.05fr)_minmax(7.5rem,0.7fr)_minmax(7.5rem,0.7fr)_minmax(13rem,1.45fr)_auto] xl:items-end">
                                            <div className="flex min-w-0 items-center justify-between gap-3 sm:col-span-2 xl:col-span-1 xl:self-center">
                                                <div className="flex min-w-0 items-center gap-3">
                                                    <button
                                                        type="button"
                                                        role="switch"
                                                        aria-label={`${schedule.is_active ? 'Nonaktifkan' : 'Aktifkan'} layanan hari ${schedule.day_name}`}
                                                        aria-checked={
                                                            schedule.is_active
                                                        }
                                                        onClick={() =>
                                                            handleToggleActive(
                                                                index,
                                                            )
                                                        }
                                                        className={`relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none ${
                                                            schedule.is_active
                                                                ? 'bg-primary'
                                                                : 'bg-slate-300'
                                                        }`}
                                                    >
                                                        <span
                                                            className={`pointer-events-none mt-0.5 inline-block h-5 w-5 rounded-full bg-white shadow-sm transition-transform ${
                                                                schedule.is_active
                                                                    ? 'translate-x-5'
                                                                    : 'translate-x-0.5'
                                                            }`}
                                                        />
                                                    </button>
                                                    <span className="truncate text-base font-bold text-foreground">
                                                        {schedule.day_name}
                                                    </span>
                                                </div>

                                                <span
                                                    className={`inline-flex shrink-0 items-center rounded-full border px-2.5 py-1 text-xs font-semibold xl:hidden ${
                                                        schedule.is_active
                                                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                                            : 'border-slate-200 bg-slate-100 text-slate-600'
                                                    }`}
                                                >
                                                    {schedule.is_active
                                                        ? 'Aktif'
                                                        : 'Nonaktif'}
                                                </span>
                                            </div>

                                            <div className="flex min-w-0 flex-col gap-1.5">
                                                <label
                                                    htmlFor={`open_time_${index}`}
                                                    className="text-xs font-semibold text-slate-700"
                                                >
                                                    Jam Buka
                                                </label>
                                                <input
                                                    type="time"
                                                    id={`open_time_${index}`}
                                                    value={schedule.open_time}
                                                    disabled={
                                                        !schedule.is_active ||
                                                        processing
                                                    }
                                                    onChange={(event) =>
                                                        handleTimeChange(
                                                            index,
                                                            'open_time',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-10 min-w-0 rounded-lg border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-900 shadow-xs transition-colors outline-none focus:border-primary focus:ring-2 focus:ring-ring disabled:cursor-not-allowed disabled:border-slate-200 disabled:bg-slate-100 disabled:text-slate-500"
                                                />
                                            </div>

                                            <div className="flex min-w-0 flex-col gap-1.5">
                                                <label
                                                    htmlFor={`close_time_${index}`}
                                                    className="text-xs font-semibold text-slate-700"
                                                >
                                                    Jam Tutup
                                                </label>
                                                <input
                                                    type="time"
                                                    id={`close_time_${index}`}
                                                    value={schedule.close_time}
                                                    disabled={
                                                        !schedule.is_active ||
                                                        processing
                                                    }
                                                    onChange={(event) =>
                                                        handleTimeChange(
                                                            index,
                                                            'close_time',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className="h-10 min-w-0 rounded-lg border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-900 shadow-xs transition-colors outline-none focus:border-primary focus:ring-2 focus:ring-ring disabled:cursor-not-allowed disabled:border-slate-200 disabled:bg-slate-100 disabled:text-slate-500"
                                                />
                                            </div>

                                            <div className="flex min-w-0 flex-col gap-1.5 sm:col-span-2 xl:col-span-1">
                                                <label
                                                    htmlFor={`notes_${index}`}
                                                    className="text-xs font-semibold text-slate-700"
                                                >
                                                    Keterangan
                                                </label>
                                                <input
                                                    type="text"
                                                    id={`notes_${index}`}
                                                    placeholder="Contoh: Layanan reguler"
                                                    value={schedule.notes}
                                                    disabled={processing}
                                                    onChange={(event) =>
                                                        handleTimeChange(
                                                            index,
                                                            'notes',
                                                            event.target.value,
                                                        )
                                                    }
                                                    className={`h-10 min-w-0 rounded-lg border px-3 text-sm text-slate-900 shadow-xs transition-colors outline-none placeholder:text-slate-400 focus:border-primary focus:ring-2 focus:ring-ring disabled:cursor-not-allowed disabled:opacity-60 ${
                                                        schedule.is_active
                                                            ? 'border-slate-300 bg-white'
                                                            : 'border-slate-200 bg-slate-50'
                                                    }`}
                                                />
                                            </div>

                                            <span
                                                className={`hidden items-center self-center rounded-full border px-2.5 py-1 text-xs font-semibold xl:inline-flex ${
                                                    schedule.is_active
                                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                                        : 'border-slate-200 bg-slate-100 text-slate-600'
                                                }`}
                                            >
                                                {schedule.is_active
                                                    ? 'Aktif'
                                                    : 'Nonaktif'}
                                            </span>
                                        </div>

                                        {openError ||
                                        closeError ||
                                        activeError ? (
                                            <p
                                                className="mt-3 text-xs font-semibold text-destructive"
                                                role="alert"
                                            >
                                                {openError ||
                                                    closeError ||
                                                    activeError}
                                            </p>
                                        ) : null}
                                    </div>
                                );
                            })}
                        </div>
                    </section>

                    <aside className="flex items-start gap-3 rounded-xl border border-blue-100 bg-blue-50/70 p-4 text-slate-700">
                        <Info className="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                        <div className="min-w-0">
                            <p className="text-sm font-semibold text-foreground">
                                Informasi Penerapan Jadwal
                            </p>
                            <p className="mt-1 text-xs leading-5 text-muted-foreground sm:text-sm">
                                Perubahan jadwal langsung diterapkan pada
                                validasi formulir buku tamu walk-in setelah
                                disimpan.
                            </p>
                        </div>
                    </aside>

                    <div className="flex justify-end pb-3">
                        <button
                            type="submit"
                            disabled={processing}
                            className="inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg bg-primary px-5 text-sm font-semibold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-60 sm:w-auto"
                        >
                            {processing ? (
                                <Spinner className="h-4 w-4" />
                            ) : (
                                <Save className="h-4 w-4" />
                            )}
                            {processing
                                ? 'Menyimpan...'
                                : 'Simpan Perubahan Jadwal'}
                        </button>
                    </div>
                </form>
            </div>
        </AdminDashboardLayout>
    );
}
