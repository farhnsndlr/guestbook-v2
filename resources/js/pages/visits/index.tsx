import { Head, Link, router } from '@inertiajs/react';
import { CalendarSearch, ClipboardList, Eye, MoreVertical, Pencil, Plus, Search, Trash2 } from 'lucide-react';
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
import { visitStatusConfig, VISIT_STATUS } from '@/lib/visit-status';
import type { PaginatedData, Staff as StaffType, Visit, VisitFilters } from '@/types';
import { cn } from '@/lib/utils';

type Props = {
    visits: PaginatedData<Visit>;
    staff: StaffType[];
    filters: VisitFilters;
    can: { create: boolean; update: boolean; delete: boolean };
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
    const config = visitStatusConfig(status);

    return (
        <span className="inline-flex items-center rounded-full border border-border bg-card px-2 py-0.5 text-xs font-medium">
            <StatusDot variant={config.variant} />
            <span className={config.textColor}>{config.label}</span>
        </span>
    );
}

function VisitorIdentity({ visitor, linkToVisitor }: { visitor?: Visit['visitor']; linkToVisitor: boolean }) {
    return (
        <div className="flex items-center gap-3">
            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-card text-xs font-semibold text-primary neo-sunken">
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
                <p className="truncate text-xs text-muted-foreground">{visitor?.institution_name || '—'}</p>
            </div>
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
            <DropdownMenuContent align="end" className="bg-card border-border neo-raised">
                <DropdownMenuItem asChild className="text-sm text-muted-foreground hover:bg-primary/10 hover:text-primary focus:bg-primary/10">
                    <Link href={`/visits/${visit.id}`} className="flex items-center gap-2">
                        <Eye className="h-4 w-4" />
                        Lihat Detail
                    </Link>
                </DropdownMenuItem>
                {canUpdate && (
                    <DropdownMenuItem asChild className="text-sm text-muted-foreground hover:bg-primary/10 hover:text-primary focus:bg-primary/10">
                        <Link href={`/visits/${visit.id}/edit`} className="flex items-center gap-2">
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

export default function VisitIndex({ visits, staff, filters, can, layout_variant }: Props) {
    const isStaffPortal = layout_variant === 'staff';
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.visit_status || 'all');
    const [sourceFilter, setSourceFilter] = useState(filters.visit_source || 'all');
    const [staffFilter, setStaffFilter] = useState(filters.staff_id || 'all');
    const [sortBy, setSortBy] = useState(filters.sort_by || 'created_at');
    const [sortDirection, setSortDirection] = useState<'asc' | 'desc'>(filters.sort_direction || 'desc');

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selected, setSelected] = useState<Visit | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (overrides?: Partial<typeof filters>) => {
        const query: Record<string, string | undefined> = {
            search: search || undefined,
            visit_status: statusFilter !== 'all' ? statusFilter : undefined,
            visit_source: sourceFilter !== 'all' ? sourceFilter : undefined,
            staff_id: !isStaffPortal && staffFilter !== 'all' ? staffFilter : undefined,
            sort_by: sortBy !== 'created_at' ? sortBy : undefined,
            sort_direction: sortDirection !== 'desc' ? sortDirection : undefined,
            ...overrides,
        };
        Object.keys(query).forEach((k) => query[k] === undefined && delete query[k]);
        router.get('/visits', query as any, { preserveState: true, replace: true });
    };

    const handleDelete = (visit: Visit) => {
        setSelected(visit);
        setDeleteModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!selected) return;
        setIsDeleting(true);
        router.delete(`/visits/${selected.id}`, {
            preserveState: true,
            onSuccess: () => {
                setDeleteModalOpen(false);
                setSelected(null);
                toast.success('Kunjungan berhasil dihapus.');
            },
            onError: () => toast.error('Gagal menghapus kunjungan.'),
            onFinish: () => setIsDeleting(false),
        });
    };

    const hasFilter = search || statusFilter !== 'all' || sourceFilter !== 'all' || (!isStaffPortal && staffFilter !== 'all');

    const resetFilters = () => {
        setSearch('');
        setStatusFilter('all');
        setSourceFilter('all');
        setStaffFilter('all');
        setSortBy('created_at');
        setSortDirection('desc');
        router.get('/visits', {}, { preserveState: true, replace: true });
    };

    const sortArrow = (col: string) =>
        sortBy === col ? (
            <span className="text-primary">{sortDirection === 'asc' ? '↑' : '↓'}</span>
        ) : null;

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Kunjungan" />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header */}
                <section className="rounded-xl border border-border bg-card px-4 py-4 neo-raised">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Kunjungan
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
                                className="inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-xs font-semibold text-primary-foreground neo-raised active:neo-recessed sm:text-sm hover:bg-primary/90"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Tambah Kunjungan
                            </Link>
                        )}
                    </div>
                </section>

                {/* Toolbar */}
                <section className="rounded-xl border border-border bg-card p-3 neo-sunken">
                    <form onSubmit={(e) => { e.preventDefault(); applyFilters(); }} className="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <div className="relative flex-1">
                            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                aria-label="Cari kunjungan"
                                placeholder="Cari pengunjung, layanan, atau tujuan..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="h-10 rounded-lg border border-border bg-card pl-9 text-sm text-foreground placeholder:text-muted-foreground/60"
                            />
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <Select value={sourceFilter} onValueChange={(v) => { setSourceFilter(v); applyFilters({ visit_source: v !== 'all' ? v : undefined }); }}>
                                <SelectTrigger aria-label="Filter sumber" className="h-10 w-full flex-1 rounded-lg border border-border bg-card text-sm sm:w-[140px] sm:flex-initial">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Sumber</SelectItem>
                                    <SelectItem value="Walk-in">Walk-in</SelectItem>
                                    <SelectItem value="Appointment">Janji Temu</SelectItem>
                                </SelectContent>
                            </Select>

                            <Select value={statusFilter} onValueChange={(v) => { setStatusFilter(v); applyFilters({ visit_status: v !== 'all' ? v : undefined }); }}>
                                <SelectTrigger aria-label="Filter status" className="h-10 w-full flex-1 rounded-lg border border-border bg-card text-sm sm:w-[150px] sm:flex-initial">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Status</SelectItem>
                                    {Object.entries(VISIT_STATUS).map(([k, v]) => <SelectItem key={k} value={k}>{v.label}</SelectItem>)}
                                </SelectContent>
                            </Select>

                            {!isStaffPortal && (
                                <Select value={staffFilter} onValueChange={(v) => { setStaffFilter(v); applyFilters({ staff_id: v !== 'all' ? v : undefined }); }}>
                                    <SelectTrigger aria-label="Filter pegawai" className="h-10 w-full flex-1 rounded-lg border border-border bg-card text-sm sm:w-[150px] sm:flex-initial">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Pegawai</SelectItem>
                                        {staff.map((s) => <SelectItem key={s.id} value={s.id}>{s.name}</SelectItem>)}
                                    </SelectContent>
                                </Select>
                            )}

                            <Button
                                type="submit"
                                className="h-10 w-full rounded-lg bg-primary px-4 text-sm text-primary-foreground neo-raised active:neo-recessed sm:w-auto hover:bg-primary/90"
                            >
                                Cari
                            </Button>

                            {hasFilter && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={resetFilters}
                                    className="h-10 w-full rounded-lg px-3 text-sm text-muted-foreground hover:bg-primary/5 hover:text-primary sm:w-auto"
                                >
                                    Reset
                                </Button>
                            )}
                        </div>
                    </form>
                </section>

                {/* Data Surface */}
                {visits.data.length === 0 ? (
                    <section className="flex flex-col items-center justify-center rounded-xl border border-border bg-card px-6 py-12 text-center neo-sunken">
                        <div className="mb-4 flex h-14 w-14 items-center justify-center rounded-full border border-border bg-card text-muted-foreground/50 neo-raised">
                            {hasFilter ? <CalendarSearch className="h-6 w-6" /> : <ClipboardList className="h-6 w-6" />}
                        </div>
                        <h3 className="text-sm font-semibold text-foreground">
                            {hasFilter ? 'Kunjungan Tidak Ditemukan' : 'Belum Ada Kunjungan'}
                        </h3>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {hasFilter
                                ? 'Tidak ada kunjungan yang sesuai dengan pencarian atau filter.'
                                : 'Belum ada data kunjungan yang tersedia.'}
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
                                href="/visits/create"
                                className="mt-4 inline-flex h-10 items-center gap-1.5 rounded-lg bg-primary px-4 text-xs font-semibold text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Tambah Kunjungan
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
                                        <th className="px-4 py-3 font-semibold">Layanan</th>
                                        {!isStaffPortal && <th className="hidden px-4 py-3 font-semibold xl:table-cell">Pegawai</th>}
                                        <th
                                            className="cursor-pointer px-4 py-3 font-semibold hover:text-primary"
                                            onClick={() => { const next = sortBy === 'created_at' && sortDirection === 'asc' ? 'desc' : 'asc'; setSortBy('created_at'); setSortDirection(next); applyFilters({ sort_by: 'created_at', sort_direction: next }); }}
                                        >
                                            <span className="flex items-center gap-1">Tanggal {sortArrow('created_at')}</span>
                                        </th>
                                        <th className="px-4 py-3 font-semibold">Status</th>
                                        <th className="px-4 py-3 text-right font-semibold">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {visits.data.map((v) => (
                                        <tr key={v.id} className="hover:bg-primary/[0.02]">
                                            <td className="px-4 py-3">
                                                <VisitorIdentity visitor={v.visitor} linkToVisitor={!isStaffPortal} />
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="truncate text-sm font-medium text-foreground">{v.service?.name ?? '-'}</p>
                                                {v.service?.code && <p className="text-xs text-muted-foreground">{v.service.code}</p>}
                                            </td>
                                            {!isStaffPortal && (
                                                <td className="hidden px-4 py-3 text-xs text-muted-foreground xl:table-cell">
                                                    {v.staff?.name ?? <span className="italic text-muted-foreground/60">Belum ditugaskan</span>}
                                                </td>
                                            )}
                                            <td className="px-4 py-3 text-xs text-muted-foreground">
                                                {formatSchedule(v.created_at).date}
                                            </td>
                                            <td className="px-4 py-3">
                                                <StatusBadge status={v.visit_status} />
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
                                    <div key={v.id} className="flex items-start justify-between gap-3 p-4">
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center gap-3">
                                                <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-card text-xs font-semibold text-primary neo-sunken">
                                                    {initials(v.visitor?.name)}
                                                </div>
                                                <div className="min-w-0">
                                                    <Link href={`/visits/${v.id}`} className="block truncate text-sm font-semibold text-foreground">
                                                        {v.visitor?.name ?? '-'}
                                                    </Link>
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {v.visitor?.institution_name || 'Tanpa instansi'}
                                                    </p>
                                                </div>
                                            </div>
                                            <div className="mt-2 space-y-0.5">
                                                <p className="truncate text-sm font-medium text-foreground">{v.service?.name ?? '-'}</p>
                                                {!isStaffPortal && (
                                                    <p className="truncate text-xs text-muted-foreground">{v.staff?.name ?? 'Belum ditugaskan'}</p>
                                                )}
                                                <p className="text-xs text-muted-foreground">{schedule.date} · {schedule.time}</p>
                                            </div>
                                            <div className="mt-2">
                                                <StatusBadge status={v.visit_status} />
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
                title="Hapus Kunjungan"
                description={`Hapus kunjungan "${selected?.visitor?.name}"?`}
                confirmText="Hapus"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
