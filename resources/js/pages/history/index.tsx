import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    CalendarRange,
    Download,
    Eye,
    History as HistoryIcon,
    Search,
} from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import {
    ActiveFilterSummary,
    MobileFilterActions,
    MobileFilterSheet,
} from '@/components/mobile-filter-sheet';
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
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import { appointmentStatusConfig } from '@/lib/appointment-status';
import { cn } from '@/lib/utils';
import { visitStatusConfig } from '@/lib/visit-status';
import type { PaginationLink } from '@/types';

type Option = { id: string; name: string };
type Row = {
    id: string;
    type: 'visit' | 'appointment';
    type_label: string;
    reference: string;
    activity_at: string;
    scheduled_at: string | null;
    started_at: string | null;
    completed_at: string | null;
    start_timing: { label: string; minutes: number } | null;
    visitor: Option;
    service: Option;
    staff: Option | null;
    status: string;
};
type Props = {
    history: {
        data: Row[];
        links: PaginationLink[];
        from: number | null;
        to: number | null;
        total: number;
    };
    summary: { total: number; visits: number; appointments: number };
    filters: Record<string, string>;
    services: Option[];
    staff: Option[];
    staffContext: Option | null;
    layout_variant: 'admin' | 'front_office' | 'staff' | 'visitor';
};
type FilterForm = {
    search: string;
    type: string;
    service_id: string;
    staff_id: string;
    period: string;
    start_date: string;
    end_date: string;
    sort_direction: string;
    per_page: string;
};

const fieldClass =
    'h-10 w-full rounded-lg border-border bg-card text-sm focus-visible:ring-primary/20';

const dateTime = (value: string) => {
    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return { date: value, time: '' };
    }

    return {
        date: date.toLocaleDateString('id-ID', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            timeZone: 'Asia/Jakarta',
        }),
        time: `${date.toLocaleTimeString('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
            timeZone: 'Asia/Jakarta',
        })} WIB`,
    };
};

function HistoryAdvancedFilters({
    form,
    services,
    staff,
    staffContext,
    update,
}: {
    form: FilterForm;
    services: Option[];
    staff: Option[];
    staffContext: Option | null;
    update: (key: keyof FilterForm, value: string) => void;
}) {
    return (
        <div className="space-y-3">
            <FilterSelect
                value={form.type}
                onChange={(value) => update('type', value)}
                label="Jenis aktivitas"
                items={[
                    ['all', 'Semua Aktivitas'],
                    ['visit', 'Kunjungan Langsung'],
                    ['appointment', 'Janji Temu'],
                ]}
            />
            <FilterSelect
                value={form.service_id}
                onChange={(value) => update('service_id', value)}
                label="Layanan"
                items={[
                    ['all', 'Semua Layanan'],
                    ...services.map(
                        (service) =>
                            [service.id, service.name] as [string, string],
                    ),
                ]}
            />
            {!staffContext && (
                <FilterSelect
                    value={form.staff_id}
                    onChange={(value) => update('staff_id', value)}
                    label="Pegawai"
                    items={[
                        ['all', 'Semua Pegawai'],
                        ...staff.map(
                            (employee) =>
                                [employee.id, employee.name] as [
                                    string,
                                    string,
                                ],
                        ),
                    ]}
                />
            )}
            <FilterSelect
                value={form.period}
                onChange={(value) => update('period', value)}
                label="Periode"
                items={[
                    ['all', 'Semua Tanggal'],
                    ['today', 'Hari Ini'],
                    ['7_days', '7 Hari Terakhir'],
                    ['this_month', 'Bulan Ini'],
                    ['this_year', 'Tahun Ini'],
                    ['custom', 'Pilih Rentang Tanggal'],
                ]}
            />
            {form.period === 'custom' && (
                <div className="grid grid-cols-2 gap-2">
                    <label className="space-y-1.5 text-xs font-medium">
                        Tanggal Mulai
                        <Input
                            type="date"
                            value={form.start_date}
                            onChange={(event) =>
                                update('start_date', event.target.value)
                            }
                            className={fieldClass}
                        />
                    </label>
                    <label className="space-y-1.5 text-xs font-medium">
                        Tanggal Akhir
                        <Input
                            type="date"
                            value={form.end_date}
                            onChange={(event) =>
                                update('end_date', event.target.value)
                            }
                            className={fieldClass}
                        />
                    </label>
                </div>
            )}
        </div>
    );
}

export default function HistoryIndex({
    history,
    summary,
    filters,
    services,
    staff,
    staffContext,
    layout_variant,
}: Props) {
    const [form, setForm] = useState<FilterForm>({
        search: filters.search ?? '',
        type: filters.type ?? 'all',
        service_id: filters.service_id ?? 'all',
        staff_id: filters.staff_id ?? 'all',
        period: filters.period ?? 'all',
        start_date: filters.start_date ?? '',
        end_date: filters.end_date ?? '',
        sort_direction: filters.sort_direction ?? 'desc',
        per_page: filters.per_page ?? '20',
    });
    const [loading, setLoading] = useState(false);
    const [exporting, setExporting] = useState(false);
    const [mobileFilterOpen, setMobileFilterOpen] = useState(false);
    const [claimOpen, setClaimOpen] = useState(false);
    const claim = useForm({
        visit_date: '',
        service_id: '',
        queue_reference: '',
    });

    const query = (values = form) =>
        Object.fromEntries(
            Object.entries(values).filter(
                ([, value]) => value && value !== 'all',
            ),
        );

    const visit = (values: FilterForm) => {
        router.get('/riwayat', query(values), {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            onStart: () => setLoading(true),
            onFinish: () => setLoading(false),
        });
    };

    const apply = () => {
        if (
            form.period === 'custom' &&
            (!form.start_date ||
                !form.end_date ||
                form.start_date > form.end_date)
        ) {
            return;
        }

        setMobileFilterOpen(false);
        visit(form);
    };
    const submit = (event: FormEvent) => {
        event.preventDefault();
        apply();
    };

    const reset = () => {
        const next = {
            search: '',
            type: 'all',
            service_id: 'all',
            staff_id: 'all',
            period: 'all',
            start_date: '',
            end_date: '',
            sort_direction: form.sort_direction,
            per_page: form.per_page,
        };
        setForm(next);
        setMobileFilterOpen(false);
        visit(next);
    };

    const update = (key: keyof FilterForm, value: string) =>
        setForm((current) => ({ ...current, [key]: value }));

    const changeSort = (sortDirection: string) => {
        const next = { ...form, sort_direction: sortDirection };
        setForm(next);
        visit(next);
    };

    const exportUrl = `/riwayat/export?${new URLSearchParams(query()).toString()}`;
    const activeFilterCount = [
        filters.type,
        filters.service_id,
        filters.staff_id,
        filters.period,
    ].filter((value) => value && value !== 'all').length;

    const Layout =
        layout_variant === 'visitor'
            ? VisitorDashboardLayout
            : AdminDashboardLayout;

    return (
        <Layout
            {...(layout_variant === 'visitor'
                ? {}
                : { variant: layout_variant })}
        >
            <Head title="Riwayat Pertemuan" />
            <div className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                <section className="neo-subtle rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="min-w-0">
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                {layout_variant === 'visitor'
                                    ? 'Riwayat Pertemuan Saya'
                                    : 'Riwayat Pertemuan'}
                            </h1>
                            <p className="mt-1 max-w-2xl text-xs text-muted-foreground sm:text-sm">
                                {layout_variant === 'visitor'
                                    ? 'Lihat kunjungan langsung dan janji temu Anda dalam satu daftar.'
                                    : 'Kelola dan telusuri seluruh riwayat kunjungan langsung dan janji temu pengunjung.'}
                            </p>
                            {staffContext && (
                                <p className="mt-2 text-xs font-medium text-primary">
                                    Menampilkan riwayat untuk:{' '}
                                    {staffContext.name}
                                </p>
                            )}
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            size="lg"
                            disabled={exporting}
                            onClick={() => {
                                setExporting(true);
                                window.location.href = exportUrl;
                            }}
                            className={cn(
                                'h-10 w-full shrink-0 gap-2 sm:w-auto',
                                layout_variant === 'visitor' && 'hidden',
                            )}
                        >
                            <Download className="size-4" />
                            {exporting ? 'Menyiapkan Excel...' : 'Export Excel'}
                        </Button>
                    </div>
                </section>

                <section className="neo-sunken rounded-xl border border-border bg-card p-3">
                    <form onSubmit={submit} className="space-y-3">
                        <div className="flex gap-2 md:hidden">
                            <div className="relative min-w-0 flex-1">
                                <Search className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    aria-label="Cari pengunjung"
                                    placeholder="Cari nama pengunjung..."
                                    value={form.search}
                                    onChange={(event) =>
                                        update('search', event.target.value)
                                    }
                                    className={`${fieldClass} pl-10`}
                                />
                            </div>
                            <MobileFilterSheet
                                title="Filter Riwayat Pertemuan"
                                activeCount={activeFilterCount}
                                open={mobileFilterOpen}
                                onOpenChange={setMobileFilterOpen}
                            >
                                <HistoryAdvancedFilters
                                    form={form}
                                    services={services}
                                    staff={staff}
                                    staffContext={staffContext}
                                    update={update}
                                />
                                {form.period === 'custom' &&
                                    (!form.start_date ||
                                        !form.end_date ||
                                        form.start_date > form.end_date) && (
                                        <p className="text-sm text-destructive">
                                            Tanggal mulai tidak boleh setelah
                                            tanggal akhir dan kedua tanggal
                                            wajib diisi.
                                        </p>
                                    )}
                                <MobileFilterActions
                                    onReset={reset}
                                    onApply={apply}
                                    disabled={
                                        form.period === 'custom' &&
                                        (!form.start_date ||
                                            !form.end_date ||
                                            form.start_date > form.end_date)
                                    }
                                />
                            </MobileFilterSheet>
                        </div>
                        <ActiveFilterSummary count={activeFilterCount} />
                        <div className="hidden gap-3 md:grid md:grid-cols-2 xl:grid-cols-12">
                            <div className="relative xl:col-span-4">
                                <Search className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    aria-label="Cari pengunjung"
                                    placeholder="Cari nama pengunjung..."
                                    value={form.search}
                                    onChange={(event) =>
                                        update('search', event.target.value)
                                    }
                                    className={`${fieldClass} pl-10`}
                                />
                            </div>
                            <div className="xl:col-span-2">
                                <FilterSelect
                                    value={form.type}
                                    onChange={(value) => update('type', value)}
                                    label="Jenis aktivitas"
                                    items={[
                                        ['all', 'Semua Aktivitas'],
                                        ['visit', 'Kunjungan Langsung'],
                                        ['appointment', 'Janji Temu'],
                                    ]}
                                />
                            </div>
                            <div className="xl:col-span-3">
                                <FilterSelect
                                    value={form.service_id}
                                    onChange={(value) =>
                                        update('service_id', value)
                                    }
                                    label="Layanan"
                                    items={[
                                        ['all', 'Semua Layanan'],
                                        ...services.map(
                                            (service) =>
                                                [service.id, service.name] as [
                                                    string,
                                                    string,
                                                ],
                                        ),
                                    ]}
                                />
                            </div>
                            {!staffContext && (
                                <div className="xl:col-span-3">
                                    <FilterSelect
                                        value={form.staff_id}
                                        onChange={(value) =>
                                            update('staff_id', value)
                                        }
                                        label="Pegawai"
                                        items={[
                                            ['all', 'Semua Pegawai'],
                                            ...staff.map(
                                                (employee) =>
                                                    [
                                                        employee.id,
                                                        employee.name,
                                                    ] as [string, string],
                                            ),
                                        ]}
                                    />
                                </div>
                            )}
                        </div>
                        <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-12">
                            <div className="xl:col-span-3">
                                <FilterSelect
                                    value={form.period}
                                    onChange={(value) =>
                                        update('period', value)
                                    }
                                    label="Rentang tanggal"
                                    items={[
                                        ['all', 'Semua Tanggal'],
                                        ['today', 'Hari Ini'],
                                        ['7_days', '7 Hari Terakhir'],
                                        ['this_month', 'Bulan Ini'],
                                        ['this_year', 'Tahun Ini'],
                                        ['custom', 'Pilih Rentang Tanggal'],
                                    ]}
                                />
                            </div>
                            {form.period === 'custom' && (
                                <>
                                    <Input
                                        aria-label="Tanggal mulai"
                                        type="date"
                                        value={form.start_date}
                                        onChange={(event) =>
                                            update(
                                                'start_date',
                                                event.target.value,
                                            )
                                        }
                                        className={`${fieldClass} xl:col-span-3`}
                                    />
                                    <Input
                                        aria-label="Tanggal akhir"
                                        type="date"
                                        value={form.end_date}
                                        onChange={(event) =>
                                            update(
                                                'end_date',
                                                event.target.value,
                                            )
                                        }
                                        className={`${fieldClass} xl:col-span-3`}
                                    />
                                </>
                            )}
                            <Button
                                type="submit"
                                className="h-10 rounded-lg px-5 text-sm font-semibold xl:col-span-2"
                            >
                                Terapkan Filter
                            </Button>
                        </div>
                    </form>
                </section>

                <section className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    {[
                        ['Total Aktivitas', summary.total],
                        ['Kunjungan Langsung', summary.visits],
                        ['Janji Temu', summary.appointments],
                    ].map(([label, value]) => (
                        <div
                            key={label}
                            className={`neo-subtle rounded-xl border border-border bg-card px-3 py-3 sm:px-4 sm:py-4 ${label === 'Total Aktivitas' ? 'col-span-2 sm:col-span-1' : ''}`}
                        >
                            <p className="text-2xl font-bold text-foreground tabular-nums">
                                {value}
                            </p>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                {label}
                            </p>
                        </div>
                    ))}
                </section>

                {layout_variant === 'visitor' && (
                    <section className="neo-sunken rounded-xl bg-card p-4">
                        <button
                            type="button"
                            onClick={() => setClaimOpen((open) => !open)}
                            className="font-semibold text-primary"
                        >
                            Riwayat kunjungan belum muncul?
                        </button>
                        {claimOpen && (
                            <form
                                onSubmit={(event) => {
                                    event.preventDefault();
                                    claim.post('/riwayat/klaim', {
                                        onSuccess: () => {
                                            claim.reset();
                                            setClaimOpen(false);
                                        },
                                    });
                                }}
                                className="neo-recessed mt-3 grid gap-3 rounded-xl p-4 md:grid-cols-3"
                            >
                                <Input
                                    type="date"
                                    value={claim.data.visit_date}
                                    onChange={(event) =>
                                        claim.setData(
                                            'visit_date',
                                            event.target.value,
                                        )
                                    }
                                    required
                                />
                                <select
                                    value={claim.data.service_id}
                                    onChange={(event) =>
                                        claim.setData(
                                            'service_id',
                                            event.target.value,
                                        )
                                    }
                                    required
                                    className="h-10 rounded-lg border border-border bg-card px-3 text-sm"
                                >
                                    <option value="">Pilih layanan</option>
                                    {services.map((service) => (
                                        <option
                                            key={service.id}
                                            value={service.id}
                                        >
                                            {service.name}
                                        </option>
                                    ))}
                                </select>
                                <Input
                                    value={claim.data.queue_reference}
                                    onChange={(event) =>
                                        claim.setData(
                                            'queue_reference',
                                            event.target.value,
                                        )
                                    }
                                    placeholder="Nomor antrean (opsional)"
                                />
                                <Button
                                    disabled={claim.processing}
                                    className="neo-raised md:col-span-3"
                                >
                                    Ajukan Klaim
                                </Button>
                            </form>
                        )}
                    </section>
                )}

                <section
                    className={cn(
                        'neo-sunken min-w-0 overflow-hidden rounded-xl border border-border bg-card transition-opacity',
                        loading && 'opacity-60',
                    )}
                >
                    <div className="flex flex-col gap-3 border-b border-border px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <div>
                            <h2 className="text-sm font-semibold text-foreground">
                                Daftar Riwayat
                            </h2>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                {history.total} aktivitas ditemukan
                            </p>
                        </div>
                        <div className="flex items-center gap-2">
                            <span className="shrink-0 text-xs text-muted-foreground">
                                Urutkan:
                            </span>
                            <Select
                                value={form.sort_direction}
                                onValueChange={changeSort}
                            >
                                <SelectTrigger
                                    aria-label="Urutkan riwayat"
                                    className="h-9 w-[170px] rounded-lg border-border bg-card text-xs"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="desc">
                                        Tanggal Terbaru
                                    </SelectItem>
                                    <SelectItem value="asc">
                                        Tanggal Terlama
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    {loading ? (
                        <div className="space-y-3 p-4 sm:p-5">
                            {[1, 2, 3, 4].map((item) => (
                                <div
                                    key={item}
                                    className="h-16 animate-pulse rounded-xl bg-muted"
                                />
                            ))}
                        </div>
                    ) : history.data.length === 0 ? (
                        <div className="px-6 py-14 text-center">
                            <div className="mx-auto flex size-12 items-center justify-center rounded-full border border-border bg-muted/40 text-muted-foreground">
                                <HistoryIcon className="size-6" />
                            </div>
                            <h2 className="mt-4 font-semibold text-foreground">
                                {Object.keys(filters).length
                                    ? 'Riwayat Pertemuan Tidak Ditemukan'
                                    : 'Belum Ada Riwayat Pertemuan'}
                            </h2>
                            <p className="mx-auto mt-1 max-w-sm text-xs text-muted-foreground">
                                Tidak ada aktivitas yang sesuai dengan filter
                                yang dipilih.
                            </p>
                        </div>
                    ) : (
                        <>
                            <div className="hidden overflow-x-auto lg:block">
                                <table className="w-full text-left text-sm">
                                    <thead>
                                        <tr className="border-b border-border bg-muted/30 text-xs font-semibold tracking-[0.05em] text-muted-foreground/80 uppercase">
                                            <th className="px-5 py-4">
                                                Pengunjung
                                            </th>
                                            <th className="px-5 py-4">Jenis</th>
                                            <th className="px-5 py-4">
                                                Layanan
                                            </th>
                                            <th className="px-5 py-4">
                                                Pegawai
                                            </th>
                                            <th className="px-5 py-4">Waktu</th>
                                            <th className="px-5 py-4">
                                                Status
                                            </th>
                                            <th className="px-5 py-4 text-right">
                                                Aksi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border/50">
                                        {history.data.map((row) => (
                                            <HistoryRow
                                                key={`${row.type}-${row.id}`}
                                                row={row}
                                            />
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                            <div className="space-y-3 p-4 lg:hidden">
                                {history.data.map((row) => (
                                    <HistoryCard
                                        key={`${row.type}-${row.id}`}
                                        row={row}
                                    />
                                ))}
                            </div>
                        </>
                    )}
                    <Pagination
                        links={history.links}
                        from={history.from}
                        to={history.to}
                        total={history.total}
                        className="border-t border-border p-4"
                    />
                </section>
            </div>
        </Layout>
    );
}

function FilterSelect({
    value,
    onChange,
    label,
    items,
}: {
    value: string;
    onChange: (value: string) => void;
    label: string;
    items: [string, string][];
}) {
    return (
        <Select value={value} onValueChange={onChange}>
            <SelectTrigger aria-label={label} className={fieldClass}>
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                {items.map(([id, name]) => (
                    <SelectItem key={id} value={id}>
                        {name}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}

function statusBadge(row: Row) {
    return row.type === 'appointment'
        ? appointmentStatusConfig(row.status)
        : visitStatusConfig(row.status);
}

function detailUrl(row: Row) {
    return row.type === 'appointment'
        ? `/appointments/${row.id}`
        : `/visits/${row.id}`;
}

function StatusBadge({ row }: { row: Row }) {
    const status = statusBadge(row);

    return (
        <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-2.5 py-1 text-xs font-medium">
            <span className={cn('size-1.5 rounded-full', status.dotColor)} />
            <span className={status.textColor}>{status.label}</span>
        </span>
    );
}

function TypeBadge({ row }: { row: Row }) {
    return (
        <span
            className={cn(
                'inline-flex rounded-full border px-2.5 py-1 text-xs font-medium',
                row.type === 'appointment'
                    ? 'border-violet-200 bg-violet-50 text-violet-700'
                    : 'border-blue-200 bg-blue-50 text-blue-700',
            )}
        >
            {row.type_label}
        </span>
    );
}

function MainTime({ row }: { row: Row }) {
    const time = dateTime(row.activity_at);

    return (
        <div className="whitespace-nowrap">
            <p className="text-sm font-medium text-foreground">{time.date}</p>
            <p className="mt-0.5 text-xs text-muted-foreground">{time.time}</p>
        </div>
    );
}

function HistoryRow({ row }: { row: Row }) {
    return (
        <tr className="transition-colors hover:bg-muted/20">
            <td className="px-5 py-4">
                <p className="max-w-[220px] font-semibold break-words text-foreground">
                    {row.visitor.name}
                </p>
                <p className="mt-0.5 text-xs font-medium text-muted-foreground">
                    {row.reference}
                </p>
            </td>
            <td className="px-5 py-4">
                <TypeBadge row={row} />
            </td>
            <td className="px-5 py-4">
                <p className="max-w-[240px] text-sm leading-snug break-words text-foreground">
                    {row.service.name}
                </p>
            </td>
            <td className="px-5 py-4 text-sm text-foreground">
                {row.staff?.name ?? '—'}
            </td>
            <td className="px-5 py-4">
                <MainTime row={row} />
            </td>
            <td className="px-5 py-4">
                <StatusBadge row={row} />
            </td>
            <td className="px-5 py-4 text-right">
                <Link
                    href={detailUrl(row)}
                    className="neo-raised active:neo-recessed inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-medium text-muted-foreground transition-colors hover:text-primary"
                >
                    <Eye className="size-3.5" />
                    Detail
                </Link>
            </td>
        </tr>
    );
}

function HistoryCard({ row }: { row: Row }) {
    return (
        <article className="neo-sunken rounded-xl bg-card p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="min-w-0 flex-1">
                    <p className="font-semibold break-words text-foreground">
                        {row.visitor.name}
                    </p>
                    <p className="mt-0.5 text-xs font-medium text-muted-foreground">
                        {row.reference}
                    </p>
                </div>
                <StatusBadge row={row} />
            </div>
            <div className="mt-3 flex flex-wrap items-center gap-2">
                <TypeBadge row={row} />
                <span className="text-xs text-muted-foreground">
                    {row.staff?.name ?? 'Belum ditugaskan'}
                </span>
            </div>
            <p className="mt-3 text-sm leading-snug break-words text-foreground">
                {row.service.name}
            </p>
            <div className="mt-4 flex items-end justify-between gap-3 border-t border-border/60 pt-3">
                <div className="flex items-center gap-2">
                    <CalendarRange className="size-4 text-muted-foreground" />
                    <MainTime row={row} />
                </div>
                <Link
                    href={detailUrl(row)}
                    className="inline-flex min-h-10 shrink-0 items-center gap-1.5 rounded-lg border border-border px-3 text-xs font-semibold text-primary"
                >
                    <Eye className="size-3.5" />
                    Detail
                </Link>
            </div>
        </article>
    );
}
