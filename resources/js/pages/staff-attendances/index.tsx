import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronLeft,
    ChevronRight,
    Download,
    Eye,
    Filter,
    RotateCcw,
    Search,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import { AttendanceStatCard } from '@/components/attendance-stat-card';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { PaginatedData } from '@/types';

type ServiceRow = {
    id: string;
    name: string;
    staff_count: number;
    present_count: number;
    absent_count: number;
    unrecorded_count: number;
};
type Filters = {
    mode: 'daily' | 'range';
    date: string;
    start_date: string | null;
    end_date: string | null;
    search: string | null;
    service_id: string | null;
    status: string | null;
    completion: string | null;
};
type FormState = {
    search: string;
    service_id: string;
    status: string;
    period: string;
    start_date: string;
    end_date: string;
    completion: string;
};
type Props = {
    services: PaginatedData<ServiceRow>;
    serviceOptions: { id: string; name: string }[];
    filters: Filters;
    summary: {
        staff_count: number;
        present_count: number;
        absent_count: number;
        unrecorded_count: number;
    };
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
const fieldClass =
    'neo-recessed h-10 w-full rounded-lg border-0 bg-background text-sm focus-visible:ring-primary/20';

export default function StaffAttendanceIndex({
    services,
    serviceOptions,
    filters,
    summary,
    layout_variant,
}: Props) {
    const [form, setForm] = useState<FormState>({
        search: filters.search ?? '',
        service_id: filters.service_id ?? 'all',
        status: filters.status ?? 'all',
        period: filters.mode === 'range' ? 'custom' : 'today',
        start_date: filters.start_date ?? '',
        end_date: filters.end_date ?? '',
        completion: filters.completion ?? 'all',
    });
    const [loading, setLoading] = useState(false);
    const [exporting, setExporting] = useState(false);
    const periodDates = (period: string) => {
        const end = new Date();
        const start = new Date();

        if (period === '7_days') {
            start.setDate(end.getDate() - 6);
        }

        if (period === 'this_month') {
            start.setDate(1);
        }

        if (period === 'this_year') {
            start.setMonth(0);
            start.setDate(1);
        }

        return { start_date: toDateString(start), end_date: toDateString(end) };
    };
    const query = (overrides: Record<string, string | undefined> = {}) => {
        const range = form.period !== 'today';
        const dates =
            form.period === 'custom'
                ? { start_date: form.start_date, end_date: form.end_date }
                : periodDates(form.period);

        return {
            mode: range ? 'range' : 'daily',
            date: filters.date,
            start_date: range ? dates.start_date : undefined,
            end_date: range ? dates.end_date : undefined,
            search: form.search || undefined,
            service_id: form.service_id === 'all' ? undefined : form.service_id,
            status: form.status === 'all' ? undefined : form.status,
            completion: form.completion === 'all' ? undefined : form.completion,
            ...overrides,
        };
    };
    const visit = (data: Record<string, string | undefined>) =>
        router.get(
            '/staff-attendances',
            { ...data, page: 1 },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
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
    const reset = () => {
        const next = {
            search: '',
            service_id: 'all',
            status: 'all',
            period: 'today',
            start_date: '',
            end_date: '',
            completion: 'all',
        };
        setForm(next);
        visit({ mode: 'daily', date: filters.date });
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
    const exportExcel = async () => {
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

            if (!response.ok) {
                throw new Error();
            }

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
    const params = new URLSearchParams(
        Object.entries(query()).filter((entry): entry is [string, string] =>
            Boolean(entry[1]),
        ),
    );
    const serviceHref = (serviceId: string) => {
        const queryParams = new URLSearchParams(params);

        if (typeof window !== 'undefined') {
            queryParams.set(
                'return_to',
                `${window.location.pathname}${window.location.search}`,
            );
        } else {
            queryParams.set(
                'return_to',
                `/staff-attendances?${params.toString()}`,
            );
        }

        return `/staff-attendances/services/${serviceId}?${queryParams.toString()}`;
    };
    const hasActiveFilters = Boolean(
        filters.search ||
        filters.service_id ||
        filters.status ||
        filters.completion ||
        filters.mode === 'range',
    );

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Kehadiran Pegawai" />
            <main className="flex w-full min-w-0 flex-1 animate-in flex-col gap-4 p-3 duration-500 fade-in motion-reduce:animate-none sm:p-4 md:p-6">
                <header className="neo-subtle rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight sm:text-2xl">
                                Kehadiran Pegawai
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Kelola dan pantau kehadiran pegawai berdasarkan
                                layanan.
                            </p>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={exporting || loading}
                            onClick={exportExcel}
                            className="neo-raised h-10 shrink-0 gap-2"
                        >
                            <Download className="size-4" />
                            {exporting ? 'Menyiapkan Excel...' : 'Export Excel'}
                        </Button>
                    </div>
                </header>

                <section className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <AttendanceStatCard
                        value={summary.staff_count}
                        label="Pegawai"
                        tone="blue"
                    />
                    <AttendanceStatCard
                        value={summary.present_count}
                        label="Hadir"
                        tone="green"
                    />
                    <AttendanceStatCard
                        value={summary.absent_count}
                        label="Tidak Hadir"
                        tone="red"
                    />
                    <AttendanceStatCard
                        value={summary.unrecorded_count}
                        label="Belum Diabsen"
                        tone="amber"
                    />
                </section>

                <section
                    className={`neo-sunken min-w-0 overflow-hidden rounded-xl bg-background transition-opacity ${loading ? 'opacity-60' : ''}`}
                    aria-busy={loading}
                >
                    <div className="border-b border-border px-4 py-4 sm:px-5">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 className="font-semibold">
                                    Kehadiran per Layanan
                                </h2>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    {services.total} layanan ditemukan
                                </p>
                            </div>
                            <div className="grid grid-cols-[2.5rem_minmax(0,1fr)_2.5rem] items-center gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label="Hari sebelumnya"
                                    disabled={filters.mode === 'range'}
                                    onClick={() => shiftDate(-1)}
                                    className="neo-raised size-10"
                                >
                                    <ChevronLeft className="size-4" />
                                </Button>
                                <span className="min-w-0 text-center text-xs font-semibold capitalize sm:min-w-64 sm:text-sm">
                                    {filters.mode === 'range'
                                        ? `${filters.start_date} – ${filters.end_date}`
                                        : readableDate(filters.date)}
                                </span>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="icon"
                                    aria-label="Hari berikutnya"
                                    disabled={filters.mode === 'range'}
                                    onClick={() => shiftDate(1)}
                                    className="neo-raised size-10"
                                >
                                    <ChevronRight className="size-4" />
                                </Button>
                            </div>
                        </div>
                        <form
                            onSubmit={apply}
                            className="mt-4 flex flex-col gap-3 sm:flex-row"
                        >
                            <label className="relative min-w-0 flex-1">
                                <Search className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    aria-label="Cari layanan atau pegawai"
                                    value={form.search}
                                    onChange={(event) =>
                                        setForm({
                                            ...form,
                                            search: event.target.value,
                                        })
                                    }
                                    placeholder="Cari layanan atau pegawai..."
                                    className={`${fieldClass} pl-10`}
                                />
                            </label>
                            <Button type="submit" className="neo-raised h-10">
                                Cari
                            </Button>
                            <Sheet>
                                <SheetTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="neo-raised h-10"
                                    >
                                        <Filter className="size-4" />
                                        Filter
                                        {hasActiveFilters && (
                                            <span
                                                className="size-2 rounded-full bg-blue-600"
                                                aria-label="Filter aktif"
                                            />
                                        )}
                                    </Button>
                                </SheetTrigger>
                                <SheetContent side="bottom">
                                    <SheetHeader>
                                        <SheetTitle>
                                            Filter Kehadiran
                                        </SheetTitle>
                                        <SheetDescription>
                                            Filter berlaku pada seluruh hasil
                                            dan export.
                                        </SheetDescription>
                                    </SheetHeader>
                                    <div className="grid gap-3 p-4 sm:grid-cols-2 lg:grid-cols-4">
                                        <FilterSelect
                                            form={form}
                                            setForm={setForm}
                                            services={serviceOptions}
                                            type="service"
                                        />
                                        <FilterSelect
                                            form={form}
                                            setForm={setForm}
                                            services={serviceOptions}
                                            type="status"
                                        />
                                        <FilterSelect
                                            form={form}
                                            setForm={setForm}
                                            services={serviceOptions}
                                            type="completion"
                                        />
                                        <FilterSelect
                                            form={form}
                                            setForm={setForm}
                                            services={serviceOptions}
                                            type="period"
                                        />
                                        {form.period === 'custom' && (
                                            <DateFields
                                                form={form}
                                                setForm={setForm}
                                            />
                                        )}
                                        <div className="flex gap-2 sm:col-span-2 lg:col-span-4">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={reset}
                                                className="neo-raised flex-1"
                                            >
                                                <RotateCcw className="size-4" />
                                                Reset
                                            </Button>
                                            <Button
                                                type="button"
                                                onClick={() => apply()}
                                                className="neo-raised flex-1"
                                            >
                                                Terapkan
                                            </Button>
                                        </div>
                                    </div>
                                </SheetContent>
                            </Sheet>
                        </form>
                        {hasActiveFilters && (
                            <div className="mt-3 flex items-center gap-2 text-xs text-foreground/75">
                                <Filter className="size-3.5" />
                                <span>Filter aktif</span>
                                <button
                                    type="button"
                                    onClick={reset}
                                    className="font-semibold text-primary underline-offset-4 hover:underline"
                                >
                                    Reset semua
                                </button>
                            </div>
                        )}
                    </div>
                    {services.data.length === 0 ? (
                        <div className="px-6 py-14 text-center">
                            <Search className="mx-auto size-8 text-muted-foreground" />
                            <h3 className="mt-3 font-semibold">
                                Data Tidak Ditemukan
                            </h3>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Tidak ada layanan sesuai filter.
                            </p>
                        </div>
                    ) : (
                        <>
                            <div className="hidden overflow-x-auto lg:block">
                                <table className="w-full table-fixed text-left text-sm">
                                    <thead>
                                        <tr className="border-b border-border bg-muted/30 text-xs font-semibold tracking-[.05em] text-foreground/80 uppercase">
                                            <th className="w-[40%] px-5 py-4">
                                                Layanan
                                            </th>
                                            <th className="px-3 py-4 text-center">
                                                Pegawai
                                            </th>
                                            <th className="px-3 py-4 text-center">
                                                Hadir
                                            </th>
                                            <th className="px-3 py-4 text-center">
                                                Tidak Hadir
                                            </th>
                                            <th className="px-3 py-4 text-center">
                                                Belum Diabsen
                                            </th>
                                            <th className="w-32 px-5 py-4 text-right">
                                                Aksi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border/60">
                                        {services.data.map((service) => (
                                            <tr
                                                key={service.id}
                                                className="hover:bg-muted/20"
                                            >
                                                <td className="px-5 py-3.5">
                                                    <p
                                                        title={service.name}
                                                        className="font-semibold break-words text-foreground"
                                                    >
                                                        {service.name}
                                                    </p>
                                                    {service.staff_count ===
                                                        0 && (
                                                        <p className="mt-0.5 text-xs text-muted-foreground">
                                                            Belum ada pegawai
                                                        </p>
                                                    )}
                                                </td>
                                                <NumberCell
                                                    value={service.staff_count}
                                                />
                                                <NumberCell
                                                    value={
                                                        service.present_count
                                                    }
                                                />
                                                <NumberCell
                                                    value={service.absent_count}
                                                />
                                                <NumberCell
                                                    value={
                                                        service.unrecorded_count
                                                    }
                                                />
                                                <td className="px-5 py-3.5 text-right">
                                                    <DetailLink
                                                        href={serviceHref(
                                                            service.id,
                                                        )}
                                                    />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <div className="divide-y divide-border/60 lg:hidden">
                                {services.data.map((service) => (
                                    <article
                                        key={service.id}
                                        className="px-4 py-4"
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <h3 className="font-semibold break-words">
                                                    {service.name}
                                                </h3>
                                                {service.staff_count === 0 ? (
                                                    <p className="mt-1 text-xs text-muted-foreground">
                                                        Belum ada pegawai
                                                    </p>
                                                ) : (
                                                    <div className="mt-2 grid grid-cols-2 gap-x-4 gap-y-1 text-xs text-foreground/75">
                                                        <span>
                                                            Pegawai{' '}
                                                            <b className="text-foreground tabular-nums">
                                                                {
                                                                    service.staff_count
                                                                }
                                                            </b>
                                                        </span>
                                                        <span>
                                                            Hadir{' '}
                                                            <b className="text-foreground tabular-nums">
                                                                {
                                                                    service.present_count
                                                                }
                                                            </b>
                                                        </span>
                                                        <span>
                                                            Tidak Hadir{' '}
                                                            <b className="text-foreground tabular-nums">
                                                                {
                                                                    service.absent_count
                                                                }
                                                            </b>
                                                        </span>
                                                        <span>
                                                            Belum Diabsen{' '}
                                                            <b className="text-foreground tabular-nums">
                                                                {
                                                                    service.unrecorded_count
                                                                }
                                                            </b>
                                                        </span>
                                                    </div>
                                                )}
                                            </div>
                                            <DetailLink
                                                href={serviceHref(service.id)}
                                                compact
                                            />
                                        </div>
                                    </article>
                                ))}
                            </div>
                        </>
                    )}
                    <Pagination
                        {...services}
                        className="border-t border-border p-4"
                    />
                </section>
            </main>
        </AdminDashboardLayout>
    );
}

function NumberCell({ value }: { value: number }) {
    return (
        <td className="px-3 py-3.5 text-center font-medium text-foreground tabular-nums">
            {value}
        </td>
    );
}

function DetailLink({
    href,
    compact = false,
}: {
    href: string;
    compact?: boolean;
}) {
    return (
        <Link
            href={href}
            aria-label={compact ? 'Lihat detail layanan' : undefined}
            className={`neo-raised inline-flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-medium text-foreground ${compact ? 'size-10 px-0' : ''}`}
        >
            <Eye className="size-3.5" aria-hidden="true" />
            {!compact && 'Detail'}
        </Link>
    );
}

function FilterSelect({
    form,
    setForm,
    services,
    type,
}: {
    form: FormState;
    setForm: (value: FormState) => void;
    services: { id: string; name: string }[];
    type: 'service' | 'status' | 'completion' | 'period';
}) {
    const data =
        type === 'service'
            ? [
                  ['all', 'Semua Layanan'],
                  ...services.map((item) => [item.id, item.name]),
              ]
            : type === 'status'
              ? [
                    ['all', 'Semua Status'],
                    ['present', 'Hadir'],
                    ['absent', 'Tidak Hadir'],
                    ['unrecorded', 'Belum Diabsen'],
                ]
              : type === 'completion'
                ? [
                      ['all', 'Semua Kelengkapan'],
                      ['incomplete', 'Belum Lengkap'],
                      ['complete', 'Lengkap'],
                  ]
                : [
                      ['today', 'Harian'],
                      ['7_days', '7 Hari Terakhir'],
                      ['this_month', 'Bulan Ini'],
                      ['this_year', 'Tahun Ini'],
                      ['custom', 'Rentang Tanggal'],
                  ];
    const key = type === 'service' ? 'service_id' : type;

    return (
        <Select
            value={form[key]}
            onValueChange={(value) => setForm({ ...form, [key]: value })}
        >
            <SelectTrigger
                aria-label={
                    type === 'service'
                        ? 'Layanan'
                        : type === 'status'
                          ? 'Status'
                          : type === 'completion'
                            ? 'Kelengkapan'
                            : 'Periode'
                }
                className={fieldClass}
            >
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {data.map(([value, label]) => (
                    <SelectItem key={value} value={value}>
                        {label}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function DateFields({
    form,
    setForm,
}: {
    form: FormState;
    setForm: (value: FormState) => void;
}) {
    return (
        <>
            <Input
                aria-label="Tanggal mulai"
                type="date"
                value={form.start_date}
                onChange={(event) =>
                    setForm({ ...form, start_date: event.target.value })
                }
                className={fieldClass}
            />
            <Input
                aria-label="Tanggal akhir"
                type="date"
                value={form.end_date}
                onChange={(event) =>
                    setForm({ ...form, end_date: event.target.value })
                }
                className={fieldClass}
            />
        </>
    );
}
