import { Head, Link, router } from '@inertiajs/react';
import { ListOrdered, Search } from 'lucide-react';
import { useState } from 'react';
import {
    ActiveFilterSummary,
    MobileFilterActions,
    MobileFilterSheet,
} from '@/components/mobile-filter-sheet';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { cn } from '@/lib/utils';
import type { PaginatedData, PaginationLink } from '@/types';

type Queue = {
    id: string;
    record_type: 'visit' | 'appointment';
    number: string;
    visitor_name: string;
    type: string;
    service_name: string;
    staff_name: string;
    operational_at: string | null;
    status: string;
    can_verify: boolean;
    can_start: boolean;
    can_complete: boolean;
    is_terminal: boolean;
    detail_url: string;
};
type Props = {
    queues: PaginatedData<Queue>;
    summary: {
        total: number;
        waiting: number;
        in_service: number;
        completed: number;
        cancelled: number;
    };
    filters: Record<string, string>;
    services: { id: string; name: string }[];
    staff: { id: string; name: string }[];
    can_filter_staff: boolean;
    layout_variant: 'admin' | 'staff' | 'front_office';
};

const statuses: Record<string, string> = {
    'Belum Check-in': 'Belum Check-in',
    Created: 'Menunggu Verifikasi',
    Verified: 'Menunggu Pelayanan',
    'Checked-in': 'Menunggu Pelayanan',
    Waiting: 'Menunggu Pelayanan',
    'In Service': 'Sedang Dilayani',
    'In Progress': 'Sedang Dilayani',
    Completed: 'Selesai',
    Cancelled: 'Dibatalkan',
    Rejected: 'Ditolak',
    'No Show': 'Tidak Hadir',
};

function QueueIndex({
    queues,
    summary,
    filters,
    services,
    staff,
    can_filter_staff,
    layout_variant,
}: Props) {
    const [values, setValues] = useState(filters);
    const [filterOpen, setFilterOpen] = useState(false);
    const activeFilterCount = Object.entries(filters).filter(
        ([key, value]) => key !== 'date' && value,
    ).length;
    const apply = () =>
        router.get('/daftar-antrean', values, {
            preserveState: true,
            replace: true,
            onSuccess: () => setFilterOpen(false),
        });
    const reset = () => {
        const resetValues = { date: values.date };
        setValues(resetValues);
        router.get('/daftar-antrean', resetValues, {
            preserveState: true,
            replace: true,
            onSuccess: () => setFilterOpen(false),
        });
    };
    const update = (key: string, value: string) =>
        setValues((current) => ({ ...current, [key]: value }));
    const action = (queue: Queue, endpoint: string) =>
        router.post(
            `/visits/${queue.id}/${endpoint}`,
            {},
            { preserveScroll: true },
        );

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Daftar Tiket" />
            <div className="mx-auto w-full max-w-7xl space-y-6 p-4 sm:p-6 lg:p-8">
                <header className="neo-subtle rounded-2xl p-5 sm:p-6">
                    <div className="flex items-center gap-3">
                        <div className="neo-raised rounded-xl p-3 text-primary">
                            <ListOrdered />
                        </div>
                        <div>
                            <h1 className="text-2xl font-bold">
                                Daftar Tiket
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                Seluruh aktivitas tiket layanan pada tanggal atau
                                jadwal terpilih.
                            </p>
                        </div>
                    </div>
                </header>
                <section className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
                    {[
                        ['Total', summary.total],
                        ['Menunggu', summary.waiting],
                        ['Sedang Dilayani', summary.in_service],
                        ['Selesai', summary.completed],
                        ['Dibatalkan', summary.cancelled],
                    ].map(([label, value]) => (
                        <div key={label} className="neo-sunken rounded-2xl p-4">
                            <p className="text-sm text-muted-foreground">
                                {label}
                            </p>
                            <p className="mt-1 text-3xl font-bold">{value}</p>
                        </div>
                    ))}
                </section>
                <section className="neo-recessed rounded-2xl p-4">
                    <div className="flex min-w-0 items-center gap-3 md:hidden">
                        <Input
                            aria-label="Tanggal tiket"
                            type="date"
                            value={values.date}
                            onChange={(event) =>
                                update('date', event.target.value)
                            }
                        />
                        <MobileFilterSheet
                            activeCount={activeFilterCount}
                            open={filterOpen}
                            onOpenChange={setFilterOpen}
                            title="Filter Tiket"
                        >
                            <QueueFilters
                                values={values}
                                services={services}
                                staff={staff}
                                statuses={statuses}
                                canFilterStaff={can_filter_staff}
                                update={update}
                            />
                            <MobileFilterActions
                                onApply={apply}
                                onReset={reset}
                            />
                        </MobileFilterSheet>
                    </div>
                    <ActiveFilterSummary count={activeFilterCount} />
                    <div className="hidden gap-3 md:grid md:grid-cols-2 lg:grid-cols-4 xl:grid-cols-6">
                        <Input
                            aria-label="Tanggal tiket"
                            type="date"
                            value={values.date}
                            onChange={(event) =>
                                update('date', event.target.value)
                            }
                        />
                        <QueueFilters
                            values={values}
                            services={services}
                            staff={staff}
                            statuses={statuses}
                            canFilterStaff={can_filter_staff}
                            update={update}
                        />
                        <Button
                            className="neo-raised min-h-11 gap-2"
                            onClick={apply}
                        >
                            <Search className="size-4" />
                            Terapkan
                        </Button>
                    </div>
                </section>
                <section className="neo-sunken overflow-hidden rounded-2xl">
                    <div className="overflow-x-auto">
                        <table className="w-full min-w-[800px] text-sm">
                            <thead>
                                <tr className="text-left text-muted-foreground">
                                    {[
                                        'Nomor Tiket',
                                        'Pengunjung',
                                        'Jenis',
                                        'Layanan',
                                        'Pegawai',
                                        'Status',
                                        'Aksi',
                                    ].map((title) => (
                                        <th key={title} className="p-4">
                                            {title}
                                        </th>
                                    ))}
                                </tr>
                            </thead>
                            <tbody>
                                {queues.data.map((queue) => (
                                    <tr
                                        key={`${queue.record_type}-${queue.id}`}
                                        className={cn(
                                            'border-t border-border',
                                            queue.is_terminal &&
                                                'bg-muted/40 text-muted-foreground',
                                        )}
                                    >
                                        <td className="p-4 text-lg font-bold text-primary">
                                            {queue.number === '—' ? (
                                                <span className="text-sm font-medium text-muted-foreground">
                                                    Nomor tiket B-* dialokasikan saat
                                                    penugasan atau pelayanan
                                                </span>
                                            ) : (
                                                queue.number
                                            )}
                                        </td>
                                        <td className="p-4 font-semibold text-foreground">
                                            {queue.visitor_name}
                                        </td>
                                        <td className="p-4">
                                            {queue.type === 'appointment'
                                                ? 'Janji Temu'
                                                : 'Kunjungan Langsung'}
                                        </td>
                                        <td className="p-4">
                                            {queue.service_name}
                                        </td>
                                        <td className="p-4">
                                            {queue.staff_name}
                                        </td>
                                        <td className="p-4 font-medium text-foreground">
                                            {statuses[queue.status] ??
                                                queue.status}
                                        </td>
                                        <td className="p-4">
                                            <div className="flex gap-2">
                                                <Button
                                                    asChild
                                                    variant="outline"
                                                    size="sm"
                                                >
                                                    <Link
                                                        href={queue.detail_url}
                                                    >
                                                        Detail
                                                    </Link>
                                                </Button>
                                                {queue.can_verify && (
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            action(
                                                                queue,
                                                                'verify',
                                                            )
                                                        }
                                                    >
                                                        Verifikasi Data
                                                    </Button>
                                                )}
                                                {queue.can_start && (
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            action(
                                                                queue,
                                                                'start-service',
                                                            )
                                                        }
                                                    >
                                                        Mulai Melayani
                                                    </Button>
                                                )}
                                                {queue.can_complete && (
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            action(
                                                                queue,
                                                                'complete',
                                                            )
                                                        }
                                                    >
                                                        Selesai
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {queues.data.length === 0 && (
                        <p className="p-10 text-center text-muted-foreground">
                            Tidak ada tiket layanan.
                        </p>
                    )}
                    <Pagination
                        links={queues.links as PaginationLink[]}
                        from={queues.from}
                        to={queues.to}
                        total={queues.total}
                        className="border-t border-border p-4"
                    />
                </section>
            </div>
        </AdminDashboardLayout>
    );
}

type QueueFiltersProps = {
    values: Record<string, string>;
    services: Props['services'];
    staff: Props['staff'];
    statuses: Record<string, string>;
    canFilterStaff: boolean;
    update: (key: string, value: string) => void;
};

function QueueFilters({
    values,
    services,
    staff,
    statuses,
    canFilterStaff,
    update,
}: QueueFiltersProps) {
    return (
        <>
            <Input
                aria-label="Cari tiket"
                placeholder="Nama pengunjung"
                value={values.search ?? ''}
                onChange={(event) => update('search', event.target.value)}
            />
            <select
                aria-label="Jenis tiket"
                className="form-control"
                value={values.type ?? ''}
                onChange={(event) => update('type', event.target.value)}
            >
                <option value="">Semua jenis</option>
                <option value="walk_in">Kunjungan Langsung</option>
                <option value="appointment">Janji Temu</option>
            </select>
            <select
                aria-label="Status tiket"
                className="form-control"
                value={values.status ?? ''}
                onChange={(event) => update('status', event.target.value)}
            >
                <option value="">Semua Status</option>
                {Object.entries(statuses).map(([value, label]) => (
                    <option key={value} value={value}>
                        {label}
                    </option>
                ))}
            </select>
            <select
                aria-label="Layanan"
                className="form-control"
                value={values.service_id ?? ''}
                onChange={(event) => update('service_id', event.target.value)}
            >
                <option value="">Semua layanan</option>
                {services.map((service) => (
                    <option key={service.id} value={service.id}>
                        {service.name}
                    </option>
                ))}
            </select>
            {canFilterStaff ? (
                <select
                    aria-label="Pegawai"
                    className="form-control"
                    value={values.staff_id ?? ''}
                    onChange={(event) => update('staff_id', event.target.value)}
                >
                    <option value="">Semua pegawai</option>
                    {staff.map((person) => (
                        <option key={person.id} value={person.id}>
                            {person.name}
                        </option>
                    ))}
                </select>
            ) : null}
        </>
    );
}

export default QueueIndex;
