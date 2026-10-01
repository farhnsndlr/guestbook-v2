import { Head, Link, router } from '@inertiajs/react';
import {
    CalendarSearch,
    ClipboardList,
    Eye,
    ListFilter,
    MoreVertical,
    Pencil,
    Plus,
    Search,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Pagination } from '@/components/pagination';
import { TimeFilter } from '@/components/time-filter';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { cn } from '@/lib/utils';
import { visitStatusConfig, VISIT_STATUS } from '@/lib/visit-status';
import type {
    PaginatedData,
    Service,
    Staff as StaffType,
    Visit,
    VisitFilters,
} from '@/types';

type Props = {
    visits: PaginatedData<Visit>;
    staff: StaffType[];
    services: Pick<Service, 'id' | 'name'>[];
    filters: VisitFilters;
    can: { create: boolean; update: boolean; delete: boolean };
    layout_variant: 'admin' | 'staff' | 'front_office';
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

function StatusDot({ variant }: { variant: string }) {
    const dotColors: Record<string, string> = {
        default: 'bg-blue-500',
        destructive: 'bg-red-500',
        secondary: 'bg-gray-400',
        warning: 'bg-amber-500',
        success: 'bg-green-500',
        info: 'bg-blue-500',
    };

    return (
        <span
            className={cn(
                'mr-1.5 inline-block h-1.5 w-1.5 shrink-0 rounded-full',
                dotColors[variant] ?? 'bg-gray-400',
            )}
        />
    );
}

function StatusBadge({ status }: { status: string }) {
    const config = visitStatusConfig(status);

    return (
        <span className="inline-flex items-center rounded-full border border-border bg-card px-2 py-0.5 text-xs font-medium">
            <StatusDot variant={config.variant} />
            <span className={config.textColor}>{config.label}</span>
        </span>
    );
}

function VisitorIdentity({
    visitor,
    linkToVisitor,
}: {
    visitor?: Visit['visitor'];
    linkToVisitor: boolean;
}) {
    return (
        <div className="flex items-center gap-3">
            <div className="neo-sunken flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-card text-xs font-semibold text-primary">
                {initials(visitor?.name)}
            </div>
            <div className="min-w-0">
                {linkToVisitor ? (
                    <Link
                        href={`/visitors/${visitor?.id}`}
                        className="block truncate text-sm font-semibold text-foreground hover:text-primary"
                    >
                        {visitor?.name ?? '-'}
                    </Link>
                ) : (
                    <span className="block truncate text-sm font-semibold text-foreground">
                        {visitor?.name ?? '-'}
                    </span>
                )}
                <p className="truncate text-xs text-muted-foreground">
                    {visitor?.institution_name || '—'}
                </p>
            </div>
        </div>
    );
}

function formatSchedule(iso: string): { date: string; time: string } {
    const d = new Date(iso);

    if (isNaN(d.getTime())) {
        return { date: iso, time: '' };
    }

    return {
        date: d.toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        }),
        time: d.toLocaleTimeString('id-ID', {
            hour: '2-digit',
            minute: '2-digit',
        }),
    };
}

function RowActions({
    visit,
    canUpdate,
    canDelete,
    onDelete,
}: {
    visit: Visit;
    canUpdate: boolean;
    canDelete: boolean;
    onDelete: (visit: Visit) => void;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label="Aksi kunjungan"
                    className="h-8 w-8 text-muted-foreground hover:bg-primary/10 hover:text-primary"
                >
                    <MoreVertical className="h-4 w-4" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                className="neo-subtle border-border bg-card"
            >
                <DropdownMenuItem
                    asChild
                    className="text-sm text-muted-foreground hover:bg-primary/10 hover:text-primary focus:bg-primary/10"
                >
                    <Link
                        href={`/visits/${visit.id}`}
                        className="flex items-center gap-2"
                    >
                        <Eye className="h-4 w-4" />
                        Lihat Detail
                    </Link>
                </DropdownMenuItem>
                {canUpdate && (
                    <DropdownMenuItem
                        asChild
                        className="text-sm text-muted-foreground hover:bg-primary/10 hover:text-primary focus:bg-primary/10"
                    >
                        <Link
                            href={`/visits/${visit.id}/edit`}
                            className="flex items-center gap-2"
                        >
                            <Pencil className="h-4 w-4" />
                            Ubah
                        </Link>
                    </DropdownMenuItem>
                )}
                {canDelete && (
                    <DropdownMenuItem
                        onClick={() => onDelete(visit)}
                        className="flex cursor-pointer items-center gap-2 text-sm text-destructive hover:bg-destructive/10 focus:bg-destructive/10"
                    >
                        <Trash2 className="h-4 w-4" />
                        Hapus
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export default function VisitIndex({
    visits,
    staff,
    services,
    filters,
    can,
    layout_variant,
}: Props) {
    const isStaffPortal = layout_variant === 'staff';
    const [date, setDate] = useState(
        filters.date ?? new Date().toLocaleDateString('en-CA'),
    );
    const [timeMode, setTimeMode] = useState<'day' | 'period'>(
        filters.start_date && filters.end_date ? 'period' : 'day',
    );
    const [startDate, setStartDate] = useState(
        filters.start_date ?? filters.date ?? date,
    );
    const [endDate, setEndDate] = useState(
        filters.end_date ?? filters.date ?? date,
    );
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(
        filters.visit_status || 'all',
    );
    const [sourceFilter, setSourceFilter] = useState(
        filters.visit_source || 'all',
    );
    const [serviceFilter, setServiceFilter] = useState(
        filters.service_id || 'all',
    );
    const [staffFilter, setStaffFilter] = useState(filters.staff_id || 'all');
    const [assignmentFilter, setAssignmentFilter] = useState(
        filters.assignment || 'all',
    );
    const [sortBy, setSortBy] = useState(filters.sort_by || 'created_at');
    const [sortDirection, setSortDirection] = useState<'asc' | 'desc'>(
        filters.sort_direction || 'desc',
    );

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selected, setSelected] = useState<Visit | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (overrides?: Partial<typeof filters>) => {
        const query: Record<string, string | undefined> = {
            date: timeMode === 'day' ? date : undefined,
            start_date: timeMode === 'period' ? startDate : undefined,
            end_date: timeMode === 'period' ? endDate : undefined,
            search: search || undefined,
            visit_status: statusFilter !== 'all' ? statusFilter : undefined,
            visit_source: sourceFilter !== 'all' ? sourceFilter : undefined,
            service_id: serviceFilter !== 'all' ? serviceFilter : undefined,
            staff_id:
                !isStaffPortal && staffFilter !== 'all'
                    ? staffFilter
                    : undefined,
            assignment:
                !isStaffPortal && assignmentFilter !== 'all'
                    ? assignmentFilter
                    : undefined,
            sort_by: sortBy !== 'created_at' ? sortBy : undefined,
            sort_direction:
                sortDirection !== 'desc' ? sortDirection : undefined,
            ...overrides,
        };
        Object.keys(query).forEach(
            (k) => query[k] === undefined && delete query[k],
        );
        router.get('/visits', query as any, {
            preserveState: true,
            replace: true,
        });
    };

    const handleDelete = (visit: Visit) => {
        setSelected(visit);
        setDeleteModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!selected) {
            return;
        }

        setIsDeleting(true);
        router.delete(`/visits/${selected.id}`, {
            preserveState: true,
            onSuccess: () => {
                setDeleteModalOpen(false);
                setSelected(null);
                toast.success('Kunjungan langsung berhasil dihapus.');
            },
            onError: () => toast.error('Gagal menghapus kunjungan.'),
            onFinish: () => setIsDeleting(false),
        });
    };

    const hasFilter =
        search ||
        statusFilter !== 'all' ||
        sourceFilter !== 'all' ||
        serviceFilter !== 'all' ||
        (!isStaffPortal &&
            (staffFilter !== 'all' || assignmentFilter !== 'all'));

    const resetFilters = () => {
        setSearch('');
        setStatusFilter('all');
        setSourceFilter('all');
        setServiceFilter('all');
        setStaffFilter('all');
        setAssignmentFilter('all');
        setSortBy('created_at');
        setSortDirection('desc');
        router.get(
            '/visits',
            timeMode === 'day'
                ? { date }
                : { start_date: startDate, end_date: endDate },
            { preserveState: true, replace: true },
        );
    };

    const changeDate = (nextDate: string) => {
        setDate(nextDate);
        applyFilters({ date: nextDate });
    };

    const sortArrow = (col: string) =>
        sortBy === col ? (
            <span className="text-primary">
                {sortDirection === 'asc' ? '↑' : '↓'}
            </span>
        ) : null;

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Kunjungan Langsung" />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header */}
                <section className="neo-subtle rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Kunjungan Langsung
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                {isStaffPortal
                                    ? 'Terima dan layani kunjungan yang ditujukan kepada Anda.'
                                    : 'Pantau dan kelola seluruh kunjungan tamu secara langsung.'}
                            </p>
                        </div>

                        {can.create && (
                            <Link
                                href="/visits/create"
                                className="neo-raised active:neo-recessed inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-xs font-semibold text-primary-foreground hover:bg-primary/90 sm:text-sm"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Tambah Kunjungan Langsung
                            </Link>
                        )}
                    </div>
                </section>

                <section className="neo-sunken rounded-xl border border-border bg-card p-3 sm:p-4">
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            applyFilters();
                        }}
                        className="space-y-3"
                    >
                        <div className="relative">
                            <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                aria-label="Cari kunjungan langsung"
                                placeholder="Cari nama pengunjung, layanan, atau pegawai..."
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                className="h-11 rounded-lg border border-border bg-card pl-9 text-sm"
                            />
                        </div>

                        <TimeFilter
                            mode={timeMode}
                            date={date}
                            startDate={startDate}
                            endDate={endDate}
                            onModeChange={(mode) => {
                                setTimeMode(mode);

                                if (mode === 'day') {
                                    changeDate(date);
                                } else {
                                    applyFilters({
                                        date: undefined,
                                        start_date: startDate,
                                        end_date: endDate,
                                    });
                                }
                            }}
                            onDayChange={changeDate}
                            onPeriodChange={(start, end) => {
                                setStartDate(start);
                                setEndDate(end);

                                if (start && end && start <= end) {
                                    applyFilters({
                                        date: undefined,
                                        start_date: start,
                                        end_date: end,
                                    });
                                }
                            }}
                        />

                        <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                            <Select
                                value={statusFilter}
                                onValueChange={(value) => {
                                    setStatusFilter(value);
                                    applyFilters({
                                        visit_status:
                                            value !== 'all' ? value : undefined,
                                    });
                                }}
                            >
                                <SelectTrigger
                                    aria-label="Filter status"
                                    className="h-11 w-full sm:w-44"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Semua Status
                                    </SelectItem>
                                    {Object.entries(VISIT_STATUS).map(
                                        ([key, value]) => (
                                            <SelectItem key={key} value={key}>
                                                {value.label}
                                            </SelectItem>
                                        ),
                                    )}
                                </SelectContent>
                            </Select>

                            {!isStaffPortal && (
                                <Select
                                    value={assignmentFilter}
                                    onValueChange={(value) => {
                                        const assignment =
                                            value as VisitFilters['assignment'];
                                        setAssignmentFilter(
                                            assignment ?? 'all',
                                        );
                                        applyFilters({ assignment });
                                    }}
                                >
                                    <SelectTrigger
                                        aria-label="Filter penugasan"
                                        className="h-11 w-full sm:w-48"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Semua Penugasan
                                        </SelectItem>
                                        <SelectItem value="assigned">
                                            Sudah Ditugaskan
                                        </SelectItem>
                                        <SelectItem value="unassigned">
                                            Belum Ditugaskan
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            )}

                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="h-11 gap-2"
                                    >
                                        <ListFilter className="size-4" />
                                        Filter lainnya
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent
                                    align="start"
                                    className="w-[min(20rem,calc(100vw-2rem))] space-y-3 p-3"
                                >
                                    <div>
                                        <p className="mb-1.5 text-xs font-medium text-muted-foreground">
                                            Layanan
                                        </p>
                                        <Select
                                            value={serviceFilter}
                                            onValueChange={(value) => {
                                                setServiceFilter(value);
                                                applyFilters({
                                                    service_id:
                                                        value !== 'all'
                                                            ? value
                                                            : undefined,
                                                });
                                            }}
                                        >
                                            <SelectTrigger className="h-11 w-full">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="all">
                                                    Semua Layanan
                                                </SelectItem>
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
                                    </div>
                                    {!isStaffPortal ? (
                                        <div>
                                            <p className="mb-1.5 text-xs font-medium text-muted-foreground">
                                                Pegawai
                                            </p>
                                            <Select
                                                value={staffFilter}
                                                onValueChange={(value) => {
                                                    setStaffFilter(value);
                                                    applyFilters({
                                                        staff_id:
                                                            value !== 'all'
                                                                ? value
                                                                : undefined,
                                                    });
                                                }}
                                            >
                                                <SelectTrigger className="h-11 w-full">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="all">
                                                        Semua Pegawai
                                                    </SelectItem>
                                                    {staff.map((member) => (
                                                        <SelectItem
                                                            key={member.id}
                                                            value={member.id}
                                                        >
                                                            {member.name}
                                                        </SelectItem>
                                                    ))}
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    ) : null}
                                    <div>
                                        <p className="mb-1.5 text-xs font-medium text-muted-foreground">
                                            Sumber kunjungan
                                        </p>
                                        <Select
                                            value={sourceFilter}
                                            onValueChange={(value) => {
                                                setSourceFilter(value);
                                                applyFilters({
                                                    visit_source:
                                                        value !== 'all'
                                                            ? value
                                                            : undefined,
                                                });
                                            }}
                                        >
                                            <SelectTrigger className="h-11 w-full">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="all">
                                                    Semua Sumber
                                                </SelectItem>
                                                <SelectItem value="Walk-in">
                                                    Walk-in
                                                </SelectItem>
                                                <SelectItem value="Appointment">
                                                    Janji Temu
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                </DropdownMenuContent>
                            </DropdownMenu>
                            <Button type="submit" className="h-11">
                                Cari
                            </Button>
                            {hasFilter ? (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    className="h-11"
                                    onClick={resetFilters}
                                >
                                    Reset Filter
                                </Button>
                            ) : null}
                        </div>
                    </form>
                </section>

                {/* Data Surface */}
                {visits.data.length === 0 ? (
                    <section className="neo-sunken flex flex-col items-center justify-center rounded-xl border border-border bg-card px-4 py-6 text-center">
                        <div className="neo-raised mb-4 flex h-14 w-14 items-center justify-center rounded-full border border-border bg-card text-muted-foreground/50">
                            {hasFilter ? (
                                <CalendarSearch className="h-6 w-6" />
                            ) : (
                                <ClipboardList className="h-6 w-6" />
                            )}
                        </div>
                        <h3 className="text-sm font-semibold text-foreground">
                            {hasFilter
                                ? 'Kunjungan Langsung Tidak Ditemukan'
                                : 'Belum Ada Kunjungan Langsung'}
                        </h3>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Belum ada kunjungan pada periode aktif.
                        </p>
                        {hasFilter ? (
                            <button
                                type="button"
                                onClick={resetFilters}
                                className="neo-raised active:neo-recessed mt-4 inline-flex h-10 items-center gap-1.5 rounded-lg border border-border bg-card px-4 text-xs font-medium text-primary"
                            >
                                Reset Filter
                            </button>
                        ) : can.create ? (
                            <Link
                                href="/visits/create"
                                className="neo-raised active:neo-recessed mt-4 inline-flex h-10 items-center gap-1.5 rounded-lg bg-primary px-4 text-xs font-semibold text-primary-foreground hover:bg-primary/90"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Tambah Kunjungan Langsung
                            </Link>
                        ) : null}
                    </section>
                ) : (
                    <section className="neo-sunken overflow-hidden rounded-xl border border-border bg-card">
                        {/* Desktop Table */}
                        <div className="hidden lg:block">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b border-border text-xs tracking-wide text-muted-foreground uppercase">
                                        <th className="px-4 py-3 font-semibold">
                                            Pengunjung
                                        </th>
                                        <th className="px-4 py-3 font-semibold">
                                            Layanan
                                        </th>
                                        {!isStaffPortal && (
                                            <th className="hidden px-4 py-3 font-semibold xl:table-cell">
                                                Pegawai
                                            </th>
                                        )}
                                        <th
                                            className="cursor-pointer px-4 py-3 font-semibold hover:text-primary"
                                            onClick={() => {
                                                const next =
                                                    sortBy === 'created_at' &&
                                                    sortDirection === 'asc'
                                                        ? 'desc'
                                                        : 'asc';
                                                setSortBy('created_at');
                                                setSortDirection(next);
                                                applyFilters({
                                                    sort_by: 'created_at',
                                                    sort_direction: next,
                                                });
                                            }}
                                        >
                                            <span className="flex items-center gap-1">
                                                Tanggal{' '}
                                                {sortArrow('created_at')}
                                            </span>
                                        </th>
                                        <th className="px-4 py-3 font-semibold">
                                            Status
                                        </th>
                                        <th className="px-4 py-3 text-right font-semibold">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {visits.data.map((v) => (
                                        <tr
                                            key={v.id}
                                            className="hover:bg-primary/[0.02]"
                                        >
                                            <td className="px-4 py-3">
                                                <VisitorIdentity
                                                    visitor={v.visitor}
                                                    linkToVisitor={
                                                        !isStaffPortal
                                                    }
                                                />
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="truncate text-sm font-medium text-foreground">
                                                    {v.service?.name ?? '-'}
                                                </p>
                                                {v.service?.code && (
                                                    <p className="text-xs text-muted-foreground">
                                                        {v.service.code}
                                                    </p>
                                                )}
                                            </td>
                                            {!isStaffPortal && (
                                                <td className="hidden px-4 py-3 text-xs text-muted-foreground xl:table-cell">
                                                    {v.team ? (
                                                        <div className="space-y-1">
                                                            <span className="inline-flex rounded-full bg-primary/10 px-2 py-1 font-medium text-primary">
                                                                {v.team.code} ·{' '}
                                                                {v.team.name}
                                                            </span>
                                                            {v.staff?.name && (
                                                                <p className="text-foreground">
                                                                    {
                                                                        v.staff
                                                                            .name
                                                                    }
                                                                </p>
                                                            )}
                                                        </div>
                                                    ) : v.staff?.name ? (
                                                        <div className="space-y-1">
                                                            <span className="inline-flex rounded-full bg-amber-500/10 px-2 py-1 text-amber-700 dark:text-amber-400">
                                                                Legacy ·{' '}
                                                                {v.staff.name}
                                                            </span>
                                                        </div>
                                                    ) : (
                                                        <span className="text-muted-foreground/60 italic">
                                                            Belum ditugaskan
                                                        </span>
                                                    )}
                                                </td>
                                            )}
                                            <td className="px-4 py-3 text-xs text-muted-foreground">
                                                {
                                                    formatSchedule(v.created_at)
                                                        .date
                                                }
                                            </td>
                                            <td className="px-4 py-3">
                                                <StatusBadge
                                                    status={v.visit_status}
                                                />
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <RowActions
                                                    visit={v}
                                                    canUpdate={can.update}
                                                    canDelete={can.delete}
                                                    onDelete={handleDelete}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {/* Tablet / Mobile Cards */}
                        <div className="divide-y divide-border lg:hidden">
                            {visits.data.map((v) => {
                                const schedule = formatSchedule(v.created_at);

                                return (
                                    <div
                                        key={v.id}
                                        className="flex items-start justify-between gap-3 p-4"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center gap-3">
                                                <div className="neo-sunken flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-card text-xs font-semibold text-primary">
                                                    {initials(v.visitor?.name)}
                                                </div>
                                                <div className="min-w-0">
                                                    <Link
                                                        href={`/visits/${v.id}`}
                                                        className="block truncate text-sm font-semibold text-foreground"
                                                    >
                                                        {v.visitor?.name ?? '-'}
                                                    </Link>
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {v.visitor
                                                            ?.institution_name ||
                                                            'Tanpa instansi'}
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="mt-2 space-y-0.5">
                                                <p className="truncate text-sm font-medium text-foreground">
                                                    {v.service?.name ?? '-'}
                                                </p>
                                                {!isStaffPortal && (
                                                    <div className="truncate text-xs text-muted-foreground">
                                                        {v.team ? (
                                                            <span>
                                                                {v.team.code} ·{' '}
                                                                {v.team.name}
                                                                {v.staff
                                                                    ?.name &&
                                                                    ` (${v.staff.name})`}
                                                            </span>
                                                        ) : v.staff?.name ? (
                                                            <span className="text-amber-700 dark:text-amber-400">
                                                                Legacy ·{' '}
                                                                {v.staff.name}
                                                            </span>
                                                        ) : (
                                                            'Belum ditugaskan'
                                                        )}
                                                    </div>
                                                )}
                                                <p className="text-xs text-muted-foreground">
                                                    {schedule.date} ·{' '}
                                                    {schedule.time}
                                                </p>
                                            </div>
                                            <div className="mt-2">
                                                <StatusBadge
                                                    status={v.visit_status}
                                                />
                                            </div>
                                        </div>
                                        <div className="shrink-0">
                                            <RowActions
                                                visit={v}
                                                canUpdate={can.update}
                                                canDelete={can.delete}
                                                onDelete={handleDelete}
                                            />
                                        </div>
                                    </div>
                                );
                            })}
                        </div>

                        {/* Pagination */}
                        <div className="border-t border-border p-4">
                            <Pagination
                                links={visits.links}
                                from={visits.from}
                                to={visits.to}
                                total={visits.total}
                            />
                        </div>
                    </section>
                )}
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Kunjungan Langsung"
                description={`Hapus kunjungan "${selected?.visitor?.name}"?`}
                confirmText="Hapus"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
