import { Head, Link, router } from '@inertiajs/react';
import {
    Calendar,
    CalendarPlus,
    CalendarSearch,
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
import { Pagination } from '@/components/pagination';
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
import type { Appointment, AppointmentFilters, PaginatedData, Staff as StaffType } from '@/types';
import { cn } from '@/lib/utils';

// Live filter statuses. Rescheduled is historical/transient, never a live filter.
const APPOINTMENT_STATUS_KEYS = ['Pending', 'Approved', 'In Progress', 'Completed', 'Rejected', 'Cancelled', 'No Show'] as const;

type Props = {
    appointments: PaginatedData<Appointment>;
    staff: StaffType[];
    filters: AppointmentFilters;
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
    };
    layout_variant: 'admin' | 'staff';
};

function initials(name?: string | null): string {
    return (name ?? '')
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('') || '?';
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
        <span className={cn(
            'mr-1.5 inline-block h-1.5 w-1.5 shrink-0 rounded-full',
            dotColors[variant] ?? 'bg-gray-400',
        )} />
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
            <DropdownMenuContent align="end" className="bg-card border-border neo-raised">
                <DropdownMenuItem asChild className="text-sm text-muted-foreground hover:bg-primary/10 hover:text-primary focus:bg-primary/10">
                    <Link href={`/appointments/${appointment.id}`} className="flex items-center gap-2">
                        <Eye className="h-4 w-4" />
                        Lihat Detail
                    </Link>
                </DropdownMenuItem>
                {canUpdate && (
                    <DropdownMenuItem asChild className="text-sm text-muted-foreground hover:bg-primary/10 hover:text-primary focus:bg-primary/10">
                        <Link href={`/appointments/${appointment.id}/edit`} className="flex items-center gap-2">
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

function VisitorIdentity({ visitor, linkToVisitor }: { visitor?: Appointment['visitor']; linkToVisitor: boolean }) {
    return (
        <div className="flex items-center gap-3">
            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-card text-xs font-semibold text-primary neo-sunken">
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
    if (isNaN(d.getTime())) return { date: iso, time: '' };
    return {
        date: d.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }),
        time: d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }),
    };
}

export default function AppointmentIndex({ appointments, staff, filters, can, layout_variant }: Props) {
    const isStaffPortal = layout_variant === 'staff';
    const [search, setSearch] = useState(filters.search ?? '');
    const [statusFilter, setStatusFilter] = useState(filters.status ?? 'all');
    const [staffFilter, setStaffFilter] = useState(filters.staff_id ?? 'all');
    const [selected, setSelected] = useState<Appointment | null>(null);
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (newFilters: Partial<AppointmentFilters>) => {
        const query: Record<string, string> = {};
        const merged = {
            search,
            status: statusFilter,
            staff_id: isStaffPortal ? 'all' : staffFilter,
            sort_by: filters.sort_by,
            sort_direction: filters.sort_direction,
            ...newFilters,
        };

        if (merged.search) query.search = merged.search;
        if (merged.status && merged.status !== 'all') query.status = merged.status;
        if (merged.staff_id && merged.staff_id !== 'all') query.staff_id = merged.staff_id;
        if (merged.sort_by) query.sort_by = merged.sort_by;
        if (merged.sort_direction) query.sort_direction = merged.sort_direction;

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
        const newDirection = isCurrent && filters.sort_direction === 'asc' ? 'desc' : 'asc';
        applyFilters({ sort_by: field, sort_direction: newDirection });
    };

    const resetFilters = () => {
        setSearch('');
        setStatusFilter('all');
        setStaffFilter('all');
        router.get('/appointments', {}, { preserveState: true, replace: true });
    };

    const handleDeleteClick = (apt: Appointment) => {
        setSelected(apt);
        setDeleteModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!selected) return;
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

    const hasFilter = Boolean(
        filters.search
        || (filters.status && filters.status !== 'all')
        || (!isStaffPortal && filters.staff_id && filters.staff_id !== 'all'),
    );

    const sortArrow = (field: string) => {
        if (filters.sort_by !== field) return null;
        return filters.sort_direction === 'asc' ? '↑' : '↓';
    };

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Janji Temu" />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header */}
                <section className="rounded-xl border border-border bg-card px-4 py-4 neo-raised">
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
                                className="inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-xs font-semibold text-primary-foreground neo-raised active:neo-recessed sm:text-sm hover:bg-primary/90"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Tambah Janji Temu
                            </Link>
                        )}
                    </div>
                </section>

                {/* Toolbar */}
                <section className="rounded-xl border border-border bg-card p-3 neo-sunken">
                    <form onSubmit={handleSearchSubmit} className="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <div className="relative flex-1">
                            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                aria-label="Cari janji temu"
                                placeholder="Cari nama tamu, instansi, atau layanan..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="h-10 rounded-lg border border-border bg-card pl-9 text-sm text-foreground placeholder:text-muted-foreground/60"
                            />
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <Select value={statusFilter} onValueChange={handleStatusChange}>
                                <SelectTrigger aria-label="Filter status" className="h-10 w-full flex-1 rounded-lg border border-border bg-card text-sm sm:w-[150px] sm:flex-initial">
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

                            {!isStaffPortal && (
                                <Select value={staffFilter} onValueChange={handleStaffChange}>
                                    <SelectTrigger aria-label="Filter pegawai" className="h-10 w-full flex-1 rounded-lg border border-border bg-card text-sm sm:w-[150px] sm:flex-initial">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Pegawai</SelectItem>
                                        {staff.map((s) => (
                                            <SelectItem key={s.id} value={s.id}>{s.name}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            )}

                            <Button
                                type="submit"
                                className="h-10 rounded-lg bg-primary px-4 text-sm text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90"
                            >
                                Cari
                            </Button>

                            {hasFilter && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={resetFilters}
                                    className="h-10 rounded-lg px-3 text-sm text-muted-foreground hover:bg-primary/5 hover:text-primary"
                                >
                                    Reset
                                </Button>
                            )}
                        </div>
                    </form>
                </section>

                {/* Data Surface */}
                {appointments.data.length === 0 ? (
                    <section className="flex flex-col items-center justify-center rounded-xl border border-border bg-card px-6 py-12 text-center neo-sunken">
                        <div className="mb-4 flex h-14 w-14 items-center justify-center rounded-full border border-border bg-card text-muted-foreground/45 neo-raised">
                            {hasFilter ? <CalendarSearch className="h-6 w-6" /> : <Calendar className="h-6 w-6" />}
                        </div>
                        <h3 className="text-sm font-semibold text-foreground">
                            {hasFilter ? 'Janji Temu Tidak Ditemukan' : 'Belum Ada Janji Temu'}
                        </h3>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {hasFilter
                                ? 'Tidak ada janji temu yang sesuai dengan pencarian atau filter.'
                                : 'Belum ada janji temu yang tersedia.'}
                        </p>
                        {hasFilter ? (
                            <button
                                type="button"
                                onClick={resetFilters}
                                className="mt-4 inline-flex h-10 items-center gap-1.5 rounded-lg border border-border bg-card px-4 text-xs font-medium text-primary neo-raised active:neo-recessed"
                            >
                                Reset Filter
                            </button>
                        ) : can.create ? (
                            <Link
                                href="/appointments/create"
                                className="mt-4 inline-flex h-10 items-center gap-1.5 rounded-lg bg-primary px-4 text-xs font-semibold text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90"
                            >
                                <CalendarPlus className="h-3.5 w-3.5" />
                                Tambah Janji Temu
                            </Link>
                        ) : null}
                    </section>
                ) : (
                    <section className="overflow-hidden rounded-xl border border-border bg-card neo-sunken">
                        {/* Desktop Table */}
                        <div className="hidden lg:block">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b border-border text-xs uppercase tracking-wide text-muted-foreground">
                                        <th className="px-4 py-3 font-semibold">Pengunjung</th>
                                        <th className="px-4 py-3 font-semibold">Instansi</th>
                                        <th className="px-4 py-3 font-semibold">Layanan</th>
                                        {!isStaffPortal && <th className="hidden px-4 py-3 font-semibold xl:table-cell">Pegawai</th>}
                                        <th
                                            className="cursor-pointer px-4 py-3 font-semibold hover:text-primary"
                                            onClick={() => handleSortChange('scheduled_at')}
                                        >
                                            <span className="flex items-center gap-1">
                                                Jadwal {sortArrow('scheduled_at')}
                                            </span>
                                        </th>
                                        <th
                                            className="cursor-pointer px-4 py-3 font-semibold hover:text-primary"
                                            onClick={() => handleSortChange('status')}
                                        >
                                            <span className="flex items-center gap-1">
                                                Status {sortArrow('status')}
                                            </span>
                                        </th>
                                        <th className="px-4 py-3 text-right font-semibold">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-white/30">
                                    {appointments.data.map((a) => {
                                        const schedule = formatSchedule(a.scheduled_at);
                                        return (
                                            <tr key={a.id} className="hover:bg-primary/[0.02]">
                                                <td className="px-4 py-3">
                                                    <VisitorIdentity visitor={a.visitor} linkToVisitor={!isStaffPortal} />
                                                </td>
                                                <td className="px-4 py-3">
                                                    <span className="truncate text-sm text-muted-foreground">
                                                        {a.visitor?.institution_name || '—'}
                                                    </span>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <p className="truncate text-sm font-medium text-foreground">{a.service?.name ?? '-'}</p>
                                                    {a.service?.code && (
                                                        <p className="text-xs text-muted-foreground">{a.service.code}</p>
                                                    )}
                                                </td>
                                                {!isStaffPortal && (
                                                    <td className="hidden px-4 py-3 text-xs text-muted-foreground xl:table-cell">
                                                        {a.staff?.name ?? <span className="italic text-muted-foreground/70">Belum ditugaskan</span>}
                                                    </td>
                                                )}
                                                <td className="px-4 py-3 text-xs text-muted-foreground">
                                                    <p className="text-foreground">{schedule.date}</p>
                                                    <p>{schedule.time}</p>
                                                </td>
                                                <td className="px-4 py-3">
                                                    <StatusBadge status={a.status} />
                                                </td>
                                                <td className="px-4 py-3 text-right">
                                                    <RowActions
                                                        appointment={a}
                                                        canUpdate={can.update} canDelete={can.delete}
                                                        onDelete={handleDeleteClick}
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
                                    <div key={a.id} className="flex items-start justify-between gap-3 p-4">
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center gap-3">
                                                <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-card text-xs font-semibold text-primary neo-sunken">
                                                    {initials(a.visitor?.name)}
                                                </div>
                                                <div className="min-w-0">
                                                    <Link href={`/appointments/${a.id}`} className="block truncate text-sm font-semibold text-foreground">
                                                        {a.visitor?.name ?? '-'}
                                                    </Link>
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {a.visitor?.institution_name || 'Tanpa instansi'}
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="mt-2 space-y-0.5">
                                                <p className="truncate text-sm font-medium text-foreground">{a.service?.name ?? '-'}</p>
                                                {!isStaffPortal && (
                                                    <p className="truncate text-xs text-muted-foreground">{a.staff?.name ?? 'Belum ditugaskan'}</p>
                                                )}
                                                <p className="text-xs text-muted-foreground">{schedule.date} · {schedule.time}</p>
                                            </div>
                                            <div className="mt-2">
                                                <StatusBadge status={a.status} />
                                            </div>
                                        </div>
                                        <div className="shrink-0">
                                            <RowActions
                                                appointment={a}
                                                canUpdate={can.update} canDelete={can.delete}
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
