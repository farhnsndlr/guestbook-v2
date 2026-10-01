import { Head, Link, router } from '@inertiajs/react';
import {
    Calendar,
    CalendarPlus,
    CalendarSearch,
    ChevronLeft,
    ChevronRight,
    Eye,
    Pencil,
    Plus,
    Search,
    Trash2,
    MoreVertical,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import {
    MobileFilterActions,
    MobileFilterSheet,
} from '@/components/mobile-filter-sheet';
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
import { appointmentStatusConfig } from '@/lib/appointment-status';
import { cn } from '@/lib/utils';
import type {
    Appointment,
    AppointmentFilters,
    PaginatedData,
    Service,
    Staff as StaffType,
} from '@/types';

// Live filter statuses. Rescheduled is historical/transient, never a live filter.
const APPOINTMENT_STATUS_KEYS = [
    'Pending',
    'Approved',
    'In Progress',
    'Completed',
    'Rejected',
    'Cancelled',
    'No Show',
] as const;

type Props = {
    appointments: PaginatedData<Appointment>;
    staff: StaffType[];
    services: Service[];
    filters: AppointmentFilters;
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
    };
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
    const config = appointmentStatusConfig(status);

    return (
        <span className="inline-flex items-center rounded-full border border-border bg-card px-2 py-0.5 text-xs font-medium">
            <StatusDot variant={config.variant} />
            <span className={config.textColor}>{config.label}</span>
        </span>
    );
}

function RowActions({
    appointment,
    canUpdate,
    canDelete,
    onDelete,
}: {
    appointment: Appointment;
    canUpdate: boolean;
    canDelete: boolean;
    onDelete: (appointment: Appointment) => void;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label="Aksi janji temu"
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
                        href={`/appointments/${appointment.id}`}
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
                            href={`/appointments/${appointment.id}/edit`}
                            className="flex items-center gap-2"
                        >
                            <Pencil className="h-4 w-4" />
                            Ubah
                        </Link>
                    </DropdownMenuItem>
                )}
                {canDelete && (
                    <DropdownMenuItem
                        onClick={() => onDelete(appointment)}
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

function VisitorIdentity({
    visitor,
    linkToVisitor,
}: {
    visitor?: Appointment['visitor'];
    linkToVisitor: boolean;
}) {
    return (
        <div className="flex items-center gap-3">
            <div className="neo-sunken flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-card text-xs font-semibold text-primary">
                {initials(visitor?.name)}
            </div>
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

function AppointmentFilters({
    timeMode,
    date,
    startDate,
    endDate,
    statusFilter,
    serviceFilter,
    staffFilter,
    staff,
    services,
    isStaffPortal,
    onTimeModeChange,
    onDateChange,
    onStartDateChange,
    onEndDateChange,
    onStatusChange,
    onServiceChange,
    onStaffChange,
    hideTime = false,
}: {
    timeMode: 'day' | 'period';
    date: string;
    startDate: string;
    endDate: string;
    statusFilter: string;
    serviceFilter: string;
    staffFilter: string;
    staff: StaffType[];
    services: Service[];
    isStaffPortal: boolean;
    onTimeModeChange: (value: 'day' | 'period') => void;
    onDateChange: (value: string) => void;
    onStartDateChange: (value: string) => void;
    onEndDateChange: (value: string) => void;
    onStatusChange: (value: string) => void;
    onServiceChange: (value: string) => void;
    onStaffChange: (value: string) => void;
    hideTime?: boolean;
}) {
    return (
        <div className="grid min-w-0 gap-3 md:grid-cols-3">
            {!hideTime ? (
                <>
                    <Select
                        value={timeMode}
                        onValueChange={(value) =>
                            onTimeModeChange(value as 'day' | 'period')
                        }
                    >
                        <SelectTrigger
                            aria-label="Mode waktu"
                            className="h-11 w-full"
                        >
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="day">Per Hari</SelectItem>
                            <SelectItem value="period">
                                Rentang Waktu
                            </SelectItem>
                        </SelectContent>
                    </Select>
                    {timeMode === 'day' ? (
                        <Input
                            aria-label="Tanggal"
                            type="date"
                            value={date}
                            onChange={(event) =>
                                onDateChange(event.target.value)
                            }
                            className="h-11"
                        />
                    ) : (
                        <div className="grid min-w-0 grid-cols-1 gap-2 min-[360px]:grid-cols-2 md:col-span-2">
                            <Input
                                aria-label="Tanggal mulai"
                                type="date"
                                value={startDate}
                                max={endDate}
                                onChange={(event) =>
                                    onStartDateChange(event.target.value)
                                }
                                className="h-11"
                            />
                            <Input
                                aria-label="Tanggal akhir"
                                type="date"
                                value={endDate}
                                min={startDate}
                                onChange={(event) =>
                                    onEndDateChange(event.target.value)
                                }
                                className="h-11"
                            />
                        </div>
                    )}
                </>
            ) : null}
            <Select value={statusFilter} onValueChange={onStatusChange}>
                <SelectTrigger
                    aria-label="Filter status"
                    className="h-11 w-full"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua Status</SelectItem>
                    {APPOINTMENT_STATUS_KEYS.map((key) => (
                        <SelectItem key={key} value={key}>
                            {appointmentStatusConfig(key).label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <Select value={serviceFilter} onValueChange={onServiceChange}>
                <SelectTrigger
                    aria-label="Filter layanan"
                    className="h-11 w-full"
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value="all">Semua Layanan</SelectItem>
                    {services.map((service) => (
                        <SelectItem key={service.id} value={service.id}>
                            {service.name}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {!isStaffPortal ? (
                <Select value={staffFilter} onValueChange={onStaffChange}>
                    <SelectTrigger
                        aria-label="Filter pegawai"
                        className="h-11 w-full"
                    >
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Semua Pegawai</SelectItem>
                        {staff.map((member) => (
                            <SelectItem key={member.id} value={member.id}>
                                {member.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            ) : null}
        </div>
    );
}

export default function AppointmentIndex({
    appointments,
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
    const [search, setSearch] = useState(filters.search ?? '');
    const [statusFilter, setStatusFilter] = useState(filters.status ?? 'all');
    const [serviceFilter, setServiceFilter] = useState(
        filters.service_id ?? 'all',
    );
    const [staffFilter, setStaffFilter] = useState(filters.staff_id ?? 'all');
    const [assignmentFilter, setAssignmentFilter] = useState(
        filters.assignment ?? 'all',
    );
    const [selected, setSelected] = useState<Appointment | null>(null);
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [mobileFilterOpen, setMobileFilterOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (newFilters: Partial<AppointmentFilters>) => {
        const query: Record<string, string> = {};
        const merged = {
            date: timeMode === 'day' ? date : undefined,
            start_date: timeMode === 'period' ? startDate : undefined,
            end_date: timeMode === 'period' ? endDate : undefined,
            search,
            status: statusFilter,
            service_id: serviceFilter,
            staff_id: isStaffPortal ? 'all' : staffFilter,
            assignment: isStaffPortal ? 'all' : assignmentFilter,
            sort_by: filters.sort_by,
            sort_direction: filters.sort_direction,
            ...newFilters,
        };

        if (merged.date) {
            query.date = merged.date;
        }

        if (merged.start_date) {
            query.start_date = merged.start_date;
        }

        if (merged.end_date) {
            query.end_date = merged.end_date;
        }

        if (merged.search) {
            query.search = merged.search;
        }

        if (merged.status && merged.status !== 'all') {
            query.status = merged.status;
        }

        if (merged.service_id && merged.service_id !== 'all') {
            query.service_id = merged.service_id;
        }

        if (merged.staff_id && merged.staff_id !== 'all') {
            query.staff_id = merged.staff_id;
        }

        if (merged.assignment && merged.assignment !== 'all') {
            query.assignment = merged.assignment;
        }

        if (merged.sort_by) {
            query.sort_by = merged.sort_by;
        }

        if (merged.sort_direction) {
            query.sort_direction = merged.sort_direction;
        }

        router.get('/appointments', query, {
            preserveState: true,
            replace: true,
        });
    };

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilters({ search });
    };

    const handleStatusChange = (value: string) => {
        setStatusFilter(value);
        applyFilters({ status: value });
    };

    const handleStaffChange = (value: string) => {
        setStaffFilter(value);
        applyFilters({ staff_id: value });
    };

    const handleSortChange = (field: string) => {
        const isCurrent = filters.sort_by === field;
        const newDirection =
            isCurrent && filters.sort_direction === 'asc' ? 'desc' : 'asc';
        applyFilters({ sort_by: field, sort_direction: newDirection });
    };

    const resetFilters = () => {
        setSearch('');
        setStatusFilter('all');
        setServiceFilter('all');
        setStaffFilter('all');
        setAssignmentFilter('all');
        router.get(
            '/appointments',
            timeMode === 'day'
                ? { date }
                : { start_date: startDate, end_date: endDate },
            { preserveState: true, replace: true },
        );
    };

    const handleDeleteClick = (apt: Appointment) => {
        setSelected(apt);
        setDeleteModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!selected) {
            return;
        }

        setIsDeleting(true);
        router.delete(`/appointments/${selected.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setDeleteModalOpen(false);
                setSelected(null);
                toast.success('Janji temu berhasil dihapus.');
            },
            onError: () => toast.error('Gagal menghapus janji temu.'),
            onFinish: () => setIsDeleting(false),
        });
    };

    const activeFilterCount = [
        filters.status,
        filters.service_id,
        !isStaffPortal ? filters.staff_id : null,
    ].filter((value) => value && value !== 'all').length;
    const hasFilter = Boolean(filters.search || activeFilterCount > 0);

    const changeDate = (newDate: string) => {
        setDate(newDate);
        applyFilters({ date: newDate });
    };

    const moveDate = (days: number) => {
        const newDate = new Date(`${date}T00:00:00`);
        newDate.setDate(newDate.getDate() + days);
        changeDate(newDate.toLocaleDateString('en-CA'));
    };

    const formattedDate = new Date(`${date}T00:00:00`).toLocaleDateString(
        'id-ID',
        {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        },
    );

    const sortArrow = (field: string) => {
        if (filters.sort_by !== field) {
            return null;
        }

        return filters.sort_direction === 'asc' ? '↑' : '↓';
    };

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Janji Temu" />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header */}
                <section className="neo-subtle rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Janji Temu
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                {isStaffPortal
                                    ? 'Tinjau dan tindak lanjuti janji temu yang ditujukan kepada Anda.'
                                    : 'Kelola permohonan dan jadwal pertemuan tamu Ditdaya.'}
                            </p>
                        </div>

                        {can.create && (
                            <Link
                                href="/appointments/create"
                                className="neo-raised active:neo-recessed inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-xs font-semibold text-primary-foreground hover:bg-primary/90 sm:text-sm"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Tambah Janji Temu
                            </Link>
                        )}
                    </div>
                </section>

                <section className="neo-sunken rounded-xl border border-border bg-card p-3 sm:p-4">
                    <form onSubmit={handleSearchSubmit} className="space-y-3">
                        <div className="flex min-w-0 gap-2">
                            <div className="relative min-w-0 flex-1">
                                <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    aria-label="Cari janji temu"
                                    placeholder="Cari nama tamu, instansi, atau layanan..."
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    className="h-11 rounded-lg border border-border bg-card pl-9 text-sm"
                                />
                            </div>
                            <Button
                                type="submit"
                                className="h-11 shrink-0 px-3 sm:px-5"
                            >
                                Cari
                            </Button>
                        </div>

                        <div className="flex min-w-0 items-center gap-2 md:hidden">
                            {timeMode === 'day' ? (
                                <>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="size-11 shrink-0 p-0"
                                        aria-label="Tanggal sebelumnya"
                                        onClick={() => moveDate(-1)}
                                    >
                                        <ChevronLeft className="size-4" />
                                    </Button>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setMobileFilterOpen(true)
                                        }
                                        className="neo-raised active:neo-recessed h-11 min-w-0 flex-1 truncate rounded-lg border border-border bg-card px-2 text-sm font-semibold text-foreground"
                                    >
                                        {formattedDate}
                                    </button>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        className="size-11 shrink-0 p-0"
                                        aria-label="Tanggal berikutnya"
                                        onClick={() => moveDate(1)}
                                    >
                                        <ChevronRight className="size-4" />
                                    </Button>
                                </>
                            ) : (
                                <button
                                    type="button"
                                    onClick={() => setMobileFilterOpen(true)}
                                    className="neo-raised active:neo-recessed h-11 min-w-0 flex-1 truncate rounded-lg border border-border bg-card px-3 text-sm font-semibold text-foreground"
                                >
                                    {new Date(
                                        `${startDate}T00:00:00`,
                                    ).toLocaleDateString('id-ID')}{' '}
                                    –{' '}
                                    {new Date(
                                        `${endDate}T00:00:00`,
                                    ).toLocaleDateString('id-ID')}
                                </button>
                            )}
                            <MobileFilterSheet
                                title="Filter Janji Temu"
                                activeCount={activeFilterCount}
                                open={mobileFilterOpen}
                                onOpenChange={setMobileFilterOpen}
                            >
                                <TimeFilter
                                    mode={timeMode}
                                    date={date}
                                    startDate={startDate}
                                    endDate={endDate}
                                    onModeChange={setTimeMode}
                                    onDayChange={setDate}
                                    onPeriodChange={(start, end) => {
                                        setStartDate(start);
                                        setEndDate(end);
                                    }}
                                />
                                <AppointmentFilters
                                    timeMode={timeMode}
                                    date={date}
                                    startDate={startDate}
                                    endDate={endDate}
                                    statusFilter={statusFilter}
                                    serviceFilter={serviceFilter}
                                    staffFilter={staffFilter}
                                    staff={staff}
                                    services={services}
                                    isStaffPortal={isStaffPortal}
                                    onTimeModeChange={setTimeMode}
                                    onDateChange={setDate}
                                    onStartDateChange={setStartDate}
                                    onEndDateChange={setEndDate}
                                    onStatusChange={setStatusFilter}
                                    onServiceChange={setServiceFilter}
                                    onStaffChange={setStaffFilter}
                                    hideTime
                                />
                                <MobileFilterActions
                                    onReset={resetFilters}
                                    onApply={() => {
                                        setMobileFilterOpen(false);
                                        applyFilters({});
                                    }}
                                    disabled={
                                        timeMode === 'period' &&
                                        (!startDate ||
                                            !endDate ||
                                            startDate > endDate)
                                    }
                                />
                            </MobileFilterSheet>
                        </div>

                        {activeFilterCount > 0 ? (
                            <div className="flex items-center justify-between gap-2 md:hidden">
                                <span className="rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary">
                                    {activeFilterCount} filter aktif
                                </span>
                                <Button
                                    type="button"
                                    variant="ghost"
                                    className="h-9 px-2 text-xs"
                                    onClick={resetFilters}
                                >
                                    Reset
                                </Button>
                            </div>
                        ) : null}

                        <div className="hidden space-y-3 md:block">
                            <TimeFilter
                                mode={timeMode}
                                date={date}
                                startDate={startDate}
                                endDate={endDate}
                                onModeChange={(mode) => {
                                    setTimeMode(mode);
                                    applyFilters(
                                        mode === 'day'
                                            ? {
                                                  date,
                                                  start_date: undefined,
                                                  end_date: undefined,
                                              }
                                            : {
                                                  date: undefined,
                                                  start_date: startDate,
                                                  end_date: endDate,
                                              },
                                    );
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
                            <AppointmentFilters
                                timeMode={timeMode}
                                date={date}
                                startDate={startDate}
                                endDate={endDate}
                                statusFilter={statusFilter}
                                serviceFilter={serviceFilter}
                                staffFilter={staffFilter}
                                staff={staff}
                                services={services}
                                isStaffPortal={isStaffPortal}
                                onTimeModeChange={setTimeMode}
                                onDateChange={setDate}
                                onStartDateChange={setStartDate}
                                onEndDateChange={setEndDate}
                                onStatusChange={handleStatusChange}
                                onServiceChange={(value) => {
                                    setServiceFilter(value);
                                    applyFilters({
                                        service_id:
                                            value !== 'all' ? value : undefined,
                                    });
                                }}
                                onStaffChange={handleStaffChange}
                                hideTime
                            />
                        </div>
                    </form>
                </section>

                {!isStaffPortal && (
                    <div className="flex justify-end">
                        <Select
                            value={assignmentFilter}
                            onValueChange={(value) => {
                                const assignment =
                                    value as AppointmentFilters['assignment'];
                                setAssignmentFilter(assignment ?? 'all');
                                applyFilters({ assignment });
                            }}
                        >
                            <SelectTrigger
                                aria-label="Filter penugasan"
                                className="h-11 w-full sm:w-52"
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
                    </div>
                )}

                {/* Data Surface */}
                {appointments.data.length === 0 ? (
                    <section className="neo-sunken flex flex-col items-center justify-center rounded-xl border border-border bg-card px-4 py-6 text-center">
                        <div className="neo-raised mb-4 flex h-14 w-14 items-center justify-center rounded-full border border-border bg-card text-muted-foreground/45">
                            {hasFilter ? (
                                <CalendarSearch className="h-6 w-6" />
                            ) : (
                                <Calendar className="h-6 w-6" />
                            )}
                        </div>
                        <h3 className="text-sm font-semibold text-foreground">
                            {hasFilter
                                ? 'Janji Temu Tidak Ditemukan'
                                : 'Belum Ada Janji Temu'}
                        </h3>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Belum ada janji temu pada periode aktif.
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
                                href="/appointments/create"
                                className="neo-raised active:neo-recessed mt-4 inline-flex h-10 items-center gap-1.5 rounded-lg bg-primary px-4 text-xs font-semibold text-primary-foreground hover:bg-primary/90"
                            >
                                <CalendarPlus className="h-3.5 w-3.5" />
                                Tambah Janji Temu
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
                                            Instansi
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
                                            onClick={() =>
                                                handleSortChange('scheduled_at')
                                            }
                                        >
                                            <span className="flex items-center gap-1">
                                                Jadwal{' '}
                                                {sortArrow('scheduled_at')}
                                            </span>
                                        </th>
                                        <th
                                            className="cursor-pointer px-4 py-3 font-semibold hover:text-primary"
                                            onClick={() =>
                                                handleSortChange('status')
                                            }
                                        >
                                            <span className="flex items-center gap-1">
                                                Status {sortArrow('status')}
                                            </span>
                                        </th>
                                        <th className="px-4 py-3 text-right font-semibold">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-white/30">
                                    {appointments.data.map((a) => {
                                        const schedule = formatSchedule(
                                            a.scheduled_at,
                                        );

                                        return (
                                            <tr
                                                key={a.id}
                                                className="hover:bg-primary/[0.02]"
                                            >
                                                <td className="px-4 py-3">
                                                    <VisitorIdentity
                                                        visitor={a.visitor}
                                                        linkToVisitor={
                                                            !isStaffPortal
                                                        }
                                                    />
                                                </td>
                                                <td className="px-4 py-3">
                                                    <span className="truncate text-sm text-muted-foreground">
                                                        {a.visitor
                                                            ?.institution_name ||
                                                            '—'}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <p className="truncate text-sm font-medium text-foreground">
                                                        {a.service?.name ?? '-'}
                                                    </p>
                                                    {a.service?.code && (
                                                        <p className="text-xs text-muted-foreground">
                                                            {a.service.code}
                                                        </p>
                                                    )}
                                                </td>
                                                {!isStaffPortal && (
                                                    <td className="hidden px-4 py-3 text-xs text-muted-foreground xl:table-cell">
                                                        {a.team ? (
                                                            <div className="space-y-1">
                                                                <span className="inline-flex rounded-full bg-primary/10 px-2 py-1 font-medium text-primary">
                                                                    {
                                                                        a.team
                                                                            .code
                                                                    }{' '}
                                                                    ·{' '}
                                                                    {
                                                                        a.team
                                                                            .name
                                                                    }
                                                                </span>
                                                                {a.staff
                                                                    ?.name && (
                                                                    <p className="text-foreground">
                                                                        {
                                                                            a
                                                                                .staff
                                                                                .name
                                                                        }
                                                                    </p>
                                                                )}
                                                            </div>
                                                        ) : a.staff?.name ? (
                                                            <div className="space-y-1">
                                                                <span className="inline-flex rounded-full bg-amber-500/10 px-2 py-1 text-amber-700 dark:text-amber-400">
                                                                    Legacy ·{' '}
                                                                    {
                                                                        a.staff
                                                                            .name
                                                                    }
                                                                </span>
                                                            </div>
                                                        ) : (
                                                            <span className="text-muted-foreground/70 italic">
                                                                Belum ditugaskan
                                                            </span>
                                                        )}
                                                    </td>
                                                )}
                                                <td className="px-4 py-3 text-xs text-muted-foreground">
                                                    <p className="text-foreground">
                                                        {schedule.date}
                                                    </p>
                                                    <p>{schedule.time}</p>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <StatusBadge
                                                        status={a.status}
                                                    />
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    <RowActions
                                                        appointment={a}
                                                        canUpdate={can.update}
                                                        canDelete={can.delete}
                                                        onDelete={
                                                            handleDeleteClick
                                                        }
                                                    />
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>

                        {/* Tablet / Mobile Cards */}
                        <div className="divide-y divide-white/30 lg:hidden">
                            {appointments.data.map((a) => {
                                const schedule = formatSchedule(a.scheduled_at);

                                return (
                                    <div
                                        key={a.id}
                                        className="flex items-start justify-between gap-3 p-4"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center gap-3">
                                                <div className="neo-sunken flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-card text-xs font-semibold text-primary">
                                                    {initials(a.visitor?.name)}
                                                </div>
                                                <div className="min-w-0">
                                                    <Link
                                                        href={`/appointments/${a.id}`}
                                                        className="block truncate text-sm font-semibold text-foreground"
                                                    >
                                                        {a.visitor?.name ?? '-'}
                                                    </Link>
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {a.visitor
                                                            ?.institution_name ||
                                                            'Tanpa instansi'}
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="mt-2 space-y-0.5">
                                                <p className="truncate text-sm font-medium text-foreground">
                                                    {a.service?.name ?? '-'}
                                                </p>
                                                {!isStaffPortal && (
                                                    <div className="truncate text-xs text-muted-foreground">
                                                        {a.team ? (
                                                            <span>
                                                                {a.team.code} ·{' '}
                                                                {a.team.name}
                                                                {a.staff
                                                                    ?.name &&
                                                                    ` (${a.staff.name})`}
                                                            </span>
                                                        ) : a.staff?.name ? (
                                                            <span className="text-amber-700 dark:text-amber-400">
                                                                Legacy ·{' '}
                                                                {a.staff.name}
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
                                                    status={a.status}
                                                />
                                            </div>
                                        </div>
                                        <div className="shrink-0">
                                            <RowActions
                                                appointment={a}
                                                canUpdate={can.update}
                                                canDelete={can.delete}
                                                onDelete={handleDeleteClick}
                                            />
                                        </div>
                                    </div>
                                );
                            })}
                        </div>

                        {/* Pagination */}
                        <div className="border-t border-border p-4">
                            <Pagination
                                links={appointments.links}
                                from={appointments.from}
                                to={appointments.to}
                                total={appointments.total}
                            />
                        </div>
                    </section>
                )}
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Janji Temu"
                description={`Apakah Anda yakin ingin menghapus janji temu dengan "${selected?.visitor?.name}"?`}
                confirmText="Hapus"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
