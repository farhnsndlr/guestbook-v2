import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Check,
    ChevronLeft,
    ChevronRight,
    Circle,
    Download,
    LoaderCircle,
    Search,
    SlidersHorizontal,
    UserRound,
    X,
} from 'lucide-react';
import { FormEvent, useState } from 'react';
import { toast } from 'sonner';
import { Pagination } from '@/components/pagination';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { PaginatedData } from '@/types';

type ServiceRow = {
    id: string;
    name: string;
    staff_count: number;
    present_count: number;
    absent_count: number;
    unrecorded_count: number;
    status: 'all_present' | 'partially_present' | 'unrecorded' | 'no_staff';
};
type Filters = {
    mode: 'daily' | 'range';
    date: string;
    start_date: string | null;
    end_date: string | null;
    search: string | null;
    service_id: string | null;
    status: string | null;
};
type Props = {
    services: PaginatedData<ServiceRow>;
    serviceOptions: { id: string; name: string }[];
    filters: Filters;
    layout_variant: 'admin' | 'front_office';
};

const dateValue = (date: string) => new Date(`${date}T00:00:00+07:00`);
const toDateString = (date: Date) =>
    new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(date);
const readableDate = (date: string) =>
    new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        weekday: 'long',
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    }).format(dateValue(date));
const statusLabel = {
    all_present: 'Semua Hadir',
    partially_present: 'Sebagian Hadir',
    unrecorded: 'Belum Diabsen',
    no_staff: 'Tidak Ada Pegawai',
};

export default function StaffAttendanceIndex({
    services,
    serviceOptions,
    filters,
    layout_variant,
}: Props) {
    const [form, setForm] = useState({
        search: filters.search ?? '',
        service_id: filters.service_id ?? 'all',
        status: filters.status ?? 'all',
        period: filters.mode === 'range' ? 'custom' : 'today',
        start_date: filters.start_date ?? '',
        end_date: filters.end_date ?? '',
    });
    const [loading, setLoading] = useState(false);
    const [exporting, setExporting] = useState(false);
    const today = toDateString(new Date());
    const counts = services.data.reduce(
        (total, service) => ({
            staff: total.staff + service.staff_count,
            present: total.present + service.present_count,
            absent: total.absent + service.absent_count,
            unrecorded: total.unrecorded + service.unrecorded_count,
        }),
        { staff: 0, present: 0, absent: 0, unrecorded: 0 },
    );
    const percentage = (value: number) =>
        counts.staff ? Math.round((value / counts.staff) * 100) : 0;
    const activePeriod =
        filters.mode === 'range'
            ? `${filters.start_date} – ${filters.end_date}`
            : readableDate(filters.date);

    const periodDates = (period: string) => {
        const end = new Date();
        const start = new Date();
        if (period === '7_days') start.setDate(end.getDate() - 6);
        if (period === 'this_month') start.setDate(1);
        if (period === 'this_year') {
            start.setMonth(0);
            start.setDate(1);
        }
        return { start_date: toDateString(start), end_date: toDateString(end) };
    };
    const query = (overrides: Record<string, string | undefined> = {}) => {
        const isRange = form.period !== 'today';
        const dates =
            form.period === 'custom'
                ? { start_date: form.start_date, end_date: form.end_date }
                : periodDates(form.period);
        return {
            mode: isRange ? 'range' : 'daily',
            date: filters.date,
            start_date: isRange ? dates.start_date : undefined,
            end_date: isRange ? dates.end_date : undefined,
            search: form.search || undefined,
            service_id: form.service_id === 'all' ? undefined : form.service_id,
            status: form.status === 'all' ? undefined : form.status,
            ...overrides,
        };
    };
    const visit = (data: Record<string, string | undefined>) =>
        router.get('/staff-attendances', data, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        if (
            form.period === 'custom' &&
            (!form.start_date ||
                !form.end_date ||
                form.start_date > form.end_date)
        ) {
            toast.error('Tanggal mulai tidak boleh setelah tanggal akhir.');
            return;
        }
        visit(query());
    };
    const shiftDate = (days: number) => {
        const next = dateValue(filters.date);
        next.setDate(next.getDate() + days);
        setForm({ ...form, period: 'today' });
        visit(
            query({
                mode: 'daily',
                date: toDateString(next),
                start_date: undefined,
                end_date: undefined,
            }),
        );
    };
    const reset = () => {
        setForm({
            search: '',
            service_id: 'all',
            status: 'all',
            period: 'today',
            start_date: '',
            end_date: '',
        });
        visit({ mode: 'daily', date: today });
    };
    const exportExcel = async () => {
        if (
            form.period === 'custom' &&
            (!form.start_date ||
                !form.end_date ||
                form.start_date > form.end_date)
        ) {
            toast.error('Tanggal mulai tidak boleh setelah tanggal akhir.');
            return;
        }
        setExporting(true);
        try {
            const params = new URLSearchParams(
                Object.entries(query()).filter(
                    (entry): entry is [string, string] => Boolean(entry[1]),
                ),
            );
            const response = await fetch(
                `/staff-attendances/export?${params}`,
                {
                    headers: {
                        Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    },
                },
            );
            if (!response.ok) throw new Error();
            const blob = await response.blob();
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download =
                response.headers
                    .get('content-disposition')
                    ?.match(/filename="?([^";]+)"?/)?.[1] ??
                'Kehadiran_Pegawai.xlsx';
            link.click();
            URL.revokeObjectURL(url);
        } catch {
            toast.error('Export gagal. Silakan coba kembali.');
        } finally {
            setExporting(false);
        }
    };
    const attention = services.data.filter(
        (service) => service.absent_count || service.unrecorded_count,
    );

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Kehadiran Pegawai" />
            <main className="mx-auto flex w-full max-w-7xl min-w-0 flex-col gap-5 p-3 sm:p-5 md:p-6">
                <header className="p-1 sm:flex sm:items-center sm:justify-between sm:gap-5 sm:p-2">
                    <div className="min-w-0">
                        <h1 className="text-xl font-bold tracking-tight sm:text-2xl">
                            Kehadiran Pegawai
                        </h1>
                        <p className="mt-1 max-w-3xl text-sm text-muted-foreground">
                            Kelola dan pantau kehadiran pegawai untuk mendukung
                            pelayanan dan konsultasi pengunjung.
                        </p>
                    </div>
                    <button
                        type="button"
                        disabled={exporting || loading}
                        onClick={exportExcel}
                        className="mt-4 inline-flex h-10 w-full shrink-0 items-center justify-center gap-2 rounded-lg border border-border bg-background px-4 text-sm font-semibold text-foreground transition-colors hover:bg-muted disabled:pointer-events-none disabled:opacity-50 sm:mt-0 sm:w-auto"
                    >
                        {exporting ? (
                            <LoaderCircle className="size-4 animate-spin motion-reduce:animate-none" />
                        ) : (
                            <Download className="size-4" />
                        )}
                        {exporting ? 'Menyiapkan Excel...' : 'Export Excel'}
                    </button>
                </header>

                <section className="neo-sunken rounded-2xl bg-card p-3 sm:p-4">
                    <div className="grid grid-cols-[2.5rem_minmax(0,1fr)_2.5rem] items-center gap-2 sm:flex sm:justify-center">
                        <button
                            type="button"
                            aria-label="Hari sebelumnya"
                            disabled={filters.mode === 'range'}
                            onClick={() => shiftDate(-1)}
                            className="flex size-10 items-center justify-center rounded-lg border border-border bg-background transition-colors hover:bg-muted disabled:opacity-40"
                        >
                            <ChevronLeft className="size-4" />
                        </button>
                        <strong className="min-w-0 text-center text-sm capitalize sm:min-w-72 sm:text-base">
                            {activePeriod}
                        </strong>
                        <button
                            type="button"
                            aria-label="Hari berikutnya"
                            disabled={filters.mode === 'range'}
                            onClick={() => shiftDate(1)}
                            className="flex size-10 items-center justify-center rounded-lg border border-border bg-background transition-colors hover:bg-muted disabled:opacity-40"
                        >
                            <ChevronRight className="size-4" />
                        </button>
                        <button
                            type="button"
                            onClick={() => {
                                setForm({ ...form, period: 'today' });
                                visit(
                                    query({
                                        mode: 'daily',
                                        date: today,
                                        start_date: undefined,
                                        end_date: undefined,
                                    }),
                                );
                            }}
                            className="col-span-3 h-10 rounded-lg border border-border bg-background px-3 text-sm font-semibold transition-colors hover:bg-muted sm:col-span-1"
                        >
                            Hari Ini
                        </button>
                    </div>
                </section>

                {loading ? (
                    <Skeleton />
                ) : (
                    <>
                        <section className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                            <Stat
                                icon={UserRound}
                                value={counts.staff}
                                label="Pegawai"
                                tone="blue"
                            />
                            <Stat
                                icon={Check}
                                value={counts.present}
                                label="Hadir"
                                tone="green"
                            />
                            <Stat
                                icon={X}
                                value={counts.absent}
                                label="Tidak Hadir"
                                tone="red"
                            />
                            <Stat
                                icon={Circle}
                                value={counts.unrecorded}
                                label="Belum Diabsen"
                                tone="amber"
                            />
                        </section>
                        <section className="neo-subtle rounded-2xl bg-card p-4">
                            <h2 className="font-semibold">
                                Ringkasan Kehadiran
                            </h2>
                            <div className="mt-4 grid gap-3 md:grid-cols-3">
                                <AttendanceBar
                                    label="Hadir"
                                    value={percentage(counts.present)}
                                    color="bg-emerald-500"
                                />
                                <AttendanceBar
                                    label="Tidak Hadir"
                                    value={percentage(counts.absent)}
                                    color="bg-rose-500"
                                />
                                <AttendanceBar
                                    label="Belum Diabsen"
                                    value={percentage(counts.unrecorded)}
                                    color="bg-amber-400"
                                />
                            </div>
                        </section>
                    </>
                )}

                <form
                    onSubmit={apply}
                    className="neo-subtle rounded-2xl bg-card p-4"
                >
                    <div className="mb-3">
                        <h2 className="font-semibold">Filter Kehadiran</h2>
                        <p className="text-xs text-muted-foreground">
                            Periode dan filter berlaku untuk daftar layanan
                            serta export.
                        </p>
                    </div>
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_14rem_12rem_12rem_auto_auto]">
                        <label className="relative sm:col-span-2 xl:col-span-1">
                            <Search className="absolute top-3.5 left-3 size-4 text-muted-foreground" />
                            <input
                                value={form.search}
                                onChange={(event) =>
                                    setForm({
                                        ...form,
                                        search: event.target.value,
                                    })
                                }
                                placeholder="Cari layanan atau pegawai"
                                className="form-control pl-10"
                            />
                        </label>
                        <Select
                            value={form.service_id}
                            onValueChange={(service_id) =>
                                setForm({ ...form, service_id })
                            }
                        >
                            <SelectTrigger className="h-11 w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Semua Layanan
                                </SelectItem>
                                {serviceOptions.map((service) => (
                                    <SelectItem
                                        key={service.id}
                                        value={service.id}
                                    >
                                        {service.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Select
                            value={form.status}
                            onValueChange={(status) =>
                                setForm({ ...form, status })
                            }
                        >
                            <SelectTrigger className="h-11 w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Semua Status
                                </SelectItem>
                                <SelectItem value="present">Hadir</SelectItem>
                                <SelectItem value="absent">
                                    Tidak Hadir
                                </SelectItem>
                                <SelectItem value="unrecorded">
                                    Belum Diabsen
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <Select
                            value={form.period}
                            onValueChange={(period) =>
                                setForm({ ...form, period })
                            }
                        >
                            <SelectTrigger className="h-11 w-full">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="today">Hari Ini</SelectItem>
                                <SelectItem value="7_days">
                                    7 Hari Terakhir
                                </SelectItem>
                                <SelectItem value="this_month">
                                    Bulan Ini
                                </SelectItem>
                                <SelectItem value="this_year">
                                    Tahun Ini
                                </SelectItem>
                                <SelectItem value="custom">
                                    Custom Range
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <button className="h-11 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground">
                            <SlidersHorizontal className="mr-2 inline size-4" />
                            Filter
                        </button>
                        <button
                            type="button"
                            disabled={exporting}
                            onClick={exportExcel}
                            className="h-11 rounded-lg border px-4 text-sm font-semibold disabled:opacity-50"
                        >
                            <Download className="mr-2 inline size-4" />
                            Export Excel
                        </button>
                    </div>
                    {form.period === 'custom' && (
                        <div className="mt-3 grid gap-3 sm:grid-cols-2">
                            <label className="text-xs font-medium text-muted-foreground">
                                Tanggal Mulai
                                <input
                                    type="date"
                                    value={form.start_date}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            start_date: event.target.value,
                                        })
                                    }
                                    className="mt-1 form-control"
                                />
                            </label>
                            <label className="text-xs font-medium text-muted-foreground">
                                Tanggal Akhir
                                <input
                                    type="date"
                                    value={form.end_date}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            end_date: event.target.value,
                                        })
                                    }
                                    className="mt-1 form-control"
                                />
                            </label>
                        </div>
                    )}
                </form>

                {loading ? (
                    <ServiceSkeleton />
                ) : services.data.length === 0 ? (
                    <section className="neo-sunken rounded-2xl bg-card p-10 text-center">
                        <UserRound className="mx-auto size-9 text-muted-foreground/50" />
                        <h2 className="mt-3 font-semibold">
                            Tidak Ada Data Kehadiran
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Belum ada data kehadiran pada periode dan filter
                            yang dipilih.
                        </p>
                        <button
                            onClick={reset}
                            className="mt-4 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground"
                        >
                            Reset Filter
                        </button>
                    </section>
                ) : (
                    <section className="min-w-0">
                        <div className="mb-3">
                            <h2 className="font-semibold">
                                Status Kehadiran per Layanan
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Pilih layanan untuk melihat pegawai dan status
                                detail.
                            </p>
                        </div>
                        <div className="space-y-3">
                            {services.data.map((service) => (
                                <ServiceItem
                                    key={service.id}
                                    service={service}
                                    query={query()}
                                    onNavigate={() => setLoading(true)}
                                />
                            ))}
                        </div>
                        <Pagination {...services} className="mt-4" />
                    </section>
                )}

                {!loading && attention.length > 0 && (
                    <section className="rounded-xl bg-amber-50/70 p-4">
                        <div className="flex gap-3">
                            <AlertTriangle className="mt-0.5 size-5 shrink-0 text-amber-700" />
                            <div>
                                <h2 className="font-semibold text-amber-900">
                                    Perlu Perhatian
                                </h2>
                                <div className="mt-1 space-y-1 text-sm text-amber-900/75">
                                    {attention.slice(0, 3).map((service) => (
                                        <p key={service.id}>
                                            {service.name}:{' '}
                                            {service.absent_count > 0 &&
                                                `${service.absent_count} tidak hadir`}
                                            {service.absent_count > 0 &&
                                                service.unrecorded_count > 0 &&
                                                ', '}
                                            {service.unrecorded_count > 0 &&
                                                `${service.unrecorded_count} belum diabsen`}
                                            .
                                        </p>
                                    ))}
                                </div>
                            </div>
                        </div>
                    </section>
                )}
            </main>
        </AdminDashboardLayout>
    );
}

function Stat({
    icon: Icon,
    value,
    label,
    tone,
}: {
    icon: React.ComponentType<{ className?: string }>;
    value: number;
    label: string;
    tone: 'blue' | 'green' | 'red' | 'amber';
}) {
    const colors = {
        blue: 'bg-blue-50 text-blue-600',
        green: 'bg-emerald-50 text-emerald-600',
        red: 'bg-rose-50 text-rose-600',
        amber: 'bg-amber-50 text-amber-700',
    };
    return (
        <article className="neo-subtle rounded-2xl bg-card p-4">
            <span
                className={`mb-3 flex size-8 items-center justify-center rounded-lg ${colors[tone]}`}
            >
                <Icon className="size-4" />
            </span>
            <strong className="block text-xl tabular-nums">{value}</strong>
            <span className="text-xs text-muted-foreground">{label}</span>
        </article>
    );
}
function AttendanceBar({
    label,
    value,
    color,
}: {
    label: string;
    value: number;
    color: string;
}) {
    return (
        <div>
            <div className="mb-1.5 flex justify-between text-xs">
                <span>{label}</span>
                <strong>{value}%</strong>
            </div>
            <div className="h-2 overflow-hidden rounded-full bg-muted">
                <div
                    className={`h-full rounded-full ${color}`}
                    style={{ width: `${value}%` }}
                />
            </div>
        </div>
    );
}
function ServiceItem({
    service,
    query,
    onNavigate,
}: {
    service: ServiceRow;
    query: Record<string, string | undefined>;
    onNavigate: () => void;
}) {
    const params = new URLSearchParams(
        Object.entries(query).filter((entry): entry is [string, string] =>
            Boolean(entry[1]),
        ),
    );
    return (
        <article className="neo-subtle rounded-2xl bg-card p-4 sm:p-5">
            <div className="flex flex-col gap-4 lg:flex-row lg:items-center">
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 className="font-semibold">{service.name}</h3>
                            <p className="text-xs text-muted-foreground">
                                {service.staff_count
                                    ? `${service.staff_count} Pegawai`
                                    : 'Belum ada pegawai pada layanan ini.'}
                            </p>
                        </div>
                        <span className="text-xs font-semibold text-muted-foreground">
                            {statusLabel[service.status]}
                        </span>
                    </div>
                    <div className="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm">
                        <span className="flex items-center gap-1.5">
                            <UserRound className="size-4 text-primary" />
                            <strong>{service.staff_count}</strong> Pegawai
                        </span>
                        <span className="flex items-center gap-1.5">
                            <Check className="size-4 text-emerald-600" />
                            <strong>{service.present_count}</strong> Hadir
                        </span>
                        <span className="flex items-center gap-1.5">
                            <X className="size-4 text-rose-600" />
                            <strong>{service.absent_count}</strong> Tidak Hadir
                        </span>
                        <span className="flex items-center gap-1.5">
                            <Circle className="size-3 text-amber-600" />
                            <strong>{service.unrecorded_count}</strong> Belum
                            Diabsen
                        </span>
                    </div>
                </div>
                <Link
                    href={`/staff-attendances/services/${service.id}?${params}`}
                    onStart={onNavigate}
                    className="inline-flex h-10 shrink-0 items-center justify-center rounded-lg border px-4 text-sm font-semibold text-primary"
                    prefetch
                >
                    Lihat Detail →
                </Link>
            </div>
        </article>
    );
}
function Skeleton() {
    return (
        <>
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {Array.from({ length: 4 }, (_, index) => (
                    <div
                        key={index}
                        className="h-24 animate-pulse rounded-xl bg-muted"
                    />
                ))}
            </div>
            <div className="h-28 animate-pulse rounded-xl bg-muted" />
        </>
    );
}
function ServiceSkeleton() {
    return (
        <div className="space-y-3" aria-label="Memuat data kehadiran">
            {Array.from({ length: 4 }, (_, index) => (
                <div
                    key={index}
                    className="h-32 animate-pulse rounded-xl bg-muted"
                />
            ))}
        </div>
    );
}
