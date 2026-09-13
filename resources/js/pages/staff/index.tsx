import { Head, Link, router } from '@inertiajs/react';
import {
    Eye,
    MoreHorizontal,
    Pencil,
    Plus,
    Search,
    SearchX,
    Trash2,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import {
    ActiveFilterSummary,
    MobileFilterActions,
    MobileFilterSheet,
} from '@/components/mobile-filter-sheet';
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
import type { PaginatedData, Position, Staff, StaffFilters } from '@/types';

type Props = {
    staff: PaginatedData<Staff>;
    positions: Position[];
    filters: StaffFilters;
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
    };
};

function StaffStatus({ active }: { active: boolean }) {
    return (
        <span
            className={`inline-flex items-center gap-1.5 text-xs font-medium ${active ? 'text-emerald-700' : 'text-muted-foreground'}`}
        >
            <span
                className={`size-2 rounded-full ${active ? 'bg-emerald-500' : 'bg-rose-300'}`}
            />
            {active ? 'Aktif' : 'Tidak Aktif'}
        </span>
    );
}

function StaffAdvancedFilters({
    positionFilter,
    positions,
    setPositionFilter,
    statusFilter,
    setStatusFilter,
}: {
    positionFilter: string;
    positions: Position[];
    setPositionFilter: (value: string) => void;
    statusFilter: string;
    setStatusFilter: (value: string) => void;
}) {
    return (
        <div className="space-y-3">
            <label className="block space-y-1.5 text-xs font-medium">
                Jabatan
                <Select
                    value={positionFilter}
                    onValueChange={setPositionFilter}
                >
                    <SelectTrigger className="neo-recessed h-11 w-full bg-background">
                        <SelectValue placeholder="Semua Jabatan" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Semua Jabatan</SelectItem>
                        {positions.map((position) => (
                            <SelectItem key={position.id} value={position.id}>
                                {position.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </label>
            <label className="block space-y-1.5 text-xs font-medium">
                Status
                <Select value={statusFilter} onValueChange={setStatusFilter}>
                    <SelectTrigger className="neo-recessed h-11 w-full bg-background">
                        <SelectValue placeholder="Semua Status" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Semua Status</SelectItem>
                        <SelectItem value="1">Aktif</SelectItem>
                        <SelectItem value="0">Tidak Aktif</SelectItem>
                    </SelectContent>
                </Select>
            </label>
        </div>
    );
}

export default function StaffIndex({
    staff,
    positions = [],
    filters,
    can,
}: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(
        filters.is_active || 'all',
    );
    const [positionFilter, setPositionFilter] = useState(
        filters.position_id || 'all',
    );
    const [mobileFilterOpen, setMobileFilterOpen] = useState(false);
    const [sortBy, setSortBy] = useState(filters.sort_by || 'name');
    const [sortDirection, setSortDirection] = useState(
        filters.sort_direction || 'asc',
    );
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selectedStaff, setSelectedStaff] = useState<Staff | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (newOverrides: Partial<StaffFilters> = {}) => {
        router.get(
            '/staff',
            {
                search: search || undefined,
                is_active: statusFilter !== 'all' ? statusFilter : undefined,
                position_id:
                    positionFilter !== 'all' ? positionFilter : undefined,
                sort_by: sortBy,
                sort_direction: sortDirection,
                ...newOverrides,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const handleSortChange = () => {
        const nextDirection = sortDirection === 'asc' ? 'desc' : 'asc';
        setSortBy('name');
        setSortDirection(nextDirection);
        applyFilters({ sort_by: 'name', sort_direction: nextDirection });
    };

    const resetFilters = () => {
        setSearch('');
        setStatusFilter('all');
        setPositionFilter('all');
        setSortBy('name');
        setSortDirection('asc');
        router.get('/staff', {}, { preserveState: true, replace: true });
    };

    const handleConfirmDelete = () => {
        if (!selectedStaff) {
            return;
        }

        setIsDeleting(true);
        router.delete(`/staff/${selectedStaff.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setDeleteModalOpen(false);
                setSelectedStaff(null);
                toast.success('Pegawai berhasil dihapus.');
            },
            onError: () => toast.error('Gagal menghapus pegawai.'),
            onFinish: () => setIsDeleting(false),
        });
    };

    const hasFilter = Boolean(
        filters.search || filters.position_id || filters.is_active,
    );
    const activeFilterCount = [filters.position_id, filters.is_active].filter(
        Boolean,
    ).length;

    return (
        <AdminDashboardLayout variant="admin">
            <Head title="Manajemen Pegawai" />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Manajemen Pegawai
                            </h1>
                            <p className="mt-1 text-xs text-muted-foreground sm:text-sm">
                                Kelola data pegawai, jabatan, dan penugasan
                                layanan.
                            </p>
                        </div>
                        {can.create && (
                            <Link
                                href="/staff/create"
                                className="neo-raised active:neo-recessed inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary/90"
                            >
                                <Plus className="size-4" />
                                Tambah Pegawai
                            </Link>
                        )}
                    </div>
                </section>

                <section className="neo-sunken rounded-2xl border border-border bg-card p-4">
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            applyFilters();
                        }}
                        className="space-y-3"
                    >
                        <div className="flex gap-2">
                            <div className="relative min-w-0 flex-1">
                                <Search className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    aria-label="Cari pegawai"
                                    placeholder="Cari berdasarkan nama atau email..."
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    className="h-11 rounded-xl border border-border bg-card pl-10 text-sm text-foreground placeholder:text-muted-foreground/60 focus-visible:ring-primary/20"
                                />
                            </div>
                            <MobileFilterSheet
                                title="Filter Pegawai"
                                activeCount={activeFilterCount}
                                open={mobileFilterOpen}
                                onOpenChange={setMobileFilterOpen}
                            >
                                <StaffAdvancedFilters
                                    positionFilter={positionFilter}
                                    positions={positions}
                                    setPositionFilter={setPositionFilter}
                                    statusFilter={statusFilter}
                                    setStatusFilter={setStatusFilter}
                                />
                                <MobileFilterActions
                                    onReset={resetFilters}
                                    onApply={() => {
                                        setMobileFilterOpen(false);
                                        applyFilters();
                                    }}
                                />
                            </MobileFilterSheet>
                        </div>
                        <ActiveFilterSummary count={activeFilterCount} />
                        <div className="hidden flex-wrap items-center gap-2.5 md:flex">
                            <Select
                                value={positionFilter}
                                onValueChange={setPositionFilter}
                            >
                                <SelectTrigger
                                    aria-label="Filter jabatan"
                                    className="h-11 w-full min-w-[150px] flex-1 rounded-xl border border-border bg-card text-sm sm:w-[170px] sm:flex-initial"
                                >
                                    <SelectValue placeholder="Semua Jabatan" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Semua Jabatan
                                    </SelectItem>
                                    {positions.map((position) => (
                                        <SelectItem
                                            key={position.id}
                                            value={position.id}
                                        >
                                            {position.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <Select
                                value={statusFilter}
                                onValueChange={setStatusFilter}
                            >
                                <SelectTrigger
                                    aria-label="Filter status"
                                    className="h-11 w-full min-w-[150px] flex-1 rounded-xl border border-border bg-card text-sm sm:w-[170px] sm:flex-initial"
                                >
                                    <SelectValue placeholder="Semua Status" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Semua Status
                                    </SelectItem>
                                    <SelectItem value="1">Aktif</SelectItem>
                                    <SelectItem value="0">
                                        Tidak Aktif
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <Button
                                type="submit"
                                className="neo-raised active:neo-recessed h-11 flex-1 rounded-xl bg-primary px-5 text-sm font-medium text-primary-foreground hover:bg-primary/90 sm:flex-none"
                            >
                                Cari
                            </Button>
                            {hasFilter && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={resetFilters}
                                    className="h-11 rounded-xl px-4 text-sm text-muted-foreground hover:bg-primary/5 hover:text-primary"
                                >
                                    Reset
                                </Button>
                            )}
                        </div>
                    </form>
                </section>

                <section className="neo-sunken hidden overflow-hidden rounded-2xl border border-border bg-card lg:block">
                    <div className="overflow-x-auto">
                        <table className="w-full table-fixed text-left text-sm">
                            <thead>
                                <tr className="border-b border-border bg-muted/30 text-xs font-semibold tracking-[0.05em] text-muted-foreground/80 uppercase">
                                    <th
                                        className="w-1/4 cursor-pointer px-5 py-4 hover:text-foreground"
                                        onClick={handleSortChange}
                                    >
                                        Pegawai{' '}
                                        {sortBy === 'name' &&
                                            (sortDirection === 'asc'
                                                ? '↑'
                                                : '↓')}
                                    </th>
                                    <th className="w-[30%] px-5 py-4">
                                        Jabatan
                                    </th>
                                    <th className="w-[15%] px-5 py-4">
                                        Kontak
                                    </th>
                                    <th className="w-[10%] px-5 py-4">
                                        Status
                                    </th>
                                    <th className="w-[20%] px-5 py-4 text-right">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border/50">
                                {staff.data.map((employee) => (
                                    <tr
                                        key={employee.id}
                                        className="transition-colors hover:bg-muted/20"
                                    >
                                        <td className="px-5 py-4">
                                            <p className="font-semibold break-words text-foreground">
                                                {employee.name}
                                            </p>
                                            <p className="mt-0.5 text-xs break-all text-muted-foreground">
                                                {employee.email}
                                            </p>
                                        </td>
                                        <td className="px-5 py-4 text-xs">
                                            {employee.position ? (
                                                <span className="inline-flex max-w-full items-start gap-1.5 font-medium text-foreground">
                                                    <span className="mt-1 size-2 shrink-0 rounded-full bg-primary" />
                                                    <span className="line-clamp-2 break-words">
                                                        {employee.position.name}
                                                    </span>
                                                </span>
                                            ) : (
                                                <span className="text-muted-foreground/40">
                                                    —
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-5 py-4 text-sm text-foreground tabular-nums">
                                            {employee.phone || '—'}
                                        </td>
                                        <td className="px-5 py-4">
                                            <StaffStatus
                                                active={employee.is_active}
                                            />
                                        </td>
                                        <td className="px-5 py-4 text-right">
                                            <div className="flex items-center justify-end gap-2">
                                                <Link
                                                    href={`/staff/${employee.id}`}
                                                    className="neo-raised active:neo-recessed inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-medium text-muted-foreground transition-colors hover:text-primary"
                                                >
                                                    <Eye className="size-3.5" />
                                                    Lihat
                                                </Link>
                                                {can.update && (
                                                    <Link
                                                        href={`/staff/${employee.id}/edit`}
                                                        className="neo-raised active:neo-recessed inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-primary px-3 text-xs font-medium text-primary-foreground transition-colors hover:bg-primary/90"
                                                    >
                                                        <Pencil className="size-3.5" />
                                                        Ubah
                                                    </Link>
                                                )}
                                                {can.delete && (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        onClick={() => {
                                                            setSelectedStaff(
                                                                employee,
                                                            );
                                                            setDeleteModalOpen(
                                                                true,
                                                            );
                                                        }}
                                                        className="neo-raised active:neo-recessed h-9 gap-1.5 rounded-lg border-destructive/30 bg-destructive/5 px-3 text-xs font-medium text-destructive hover:bg-destructive hover:text-destructive-foreground"
                                                    >
                                                        <Trash2 className="size-3.5" />
                                                        Hapus
                                                    </Button>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                <section className="flex flex-col gap-3.5 lg:hidden">
                    {staff.data.map((employee) => (
                        <article
                            key={employee.id}
                            className="neo-subtle rounded-2xl border border-border bg-card p-4 sm:p-5"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold break-words text-foreground">
                                        {employee.name}
                                    </p>
                                    <p className="mt-0.5 text-xs break-all text-muted-foreground">
                                        {employee.email}
                                    </p>
                                </div>
                                <StaffStatus active={employee.is_active} />
                            </div>
                            <div className="mt-3.5 grid gap-2 border-t border-border/50 pt-3 text-xs">
                                <p className="inline-flex items-start gap-1.5 font-medium text-foreground">
                                    <span className="mt-1 size-2 shrink-0 rounded-full bg-primary" />
                                    {employee.position?.name ?? '—'}
                                </p>
                                <p className="text-muted-foreground tabular-nums">
                                    {employee.phone || '—'}
                                </p>
                            </div>
                            <div className="mt-4 flex justify-end">
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            variant="outline"
                                            className="neo-raised active:neo-recessed h-10 gap-2 rounded-xl border-border bg-card"
                                        >
                                            <MoreHorizontal className="size-4" />
                                            Aksi
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="end">
                                        <DropdownMenuItem asChild>
                                            <Link
                                                href={`/staff/${employee.id}`}
                                            >
                                                <Eye className="size-4" /> Lihat
                                            </Link>
                                        </DropdownMenuItem>
                                        {can.update && (
                                            <DropdownMenuItem asChild>
                                                <Link
                                                    href={`/staff/${employee.id}/edit`}
                                                >
                                                    <Pencil className="size-4" />{' '}
                                                    Ubah
                                                </Link>
                                            </DropdownMenuItem>
                                        )}
                                        {can.delete && (
                                            <DropdownMenuItem
                                                className="text-destructive focus:text-destructive"
                                                onClick={() => {
                                                    setSelectedStaff(employee);
                                                    setDeleteModalOpen(true);
                                                }}
                                            >
                                                <Trash2 className="size-4" />{' '}
                                                Hapus
                                            </DropdownMenuItem>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        </article>
                    ))}
                </section>

                {staff.data.length === 0 && (
                    <section className="neo-sunken flex flex-col items-center justify-center rounded-2xl border border-border bg-card px-6 py-14 text-center">
                        <div className="neo-raised mb-3.5 flex size-12 items-center justify-center rounded-full border border-border bg-card text-muted-foreground">
                            {hasFilter ? (
                                <SearchX className="size-6" />
                            ) : (
                                <Users className="size-6" />
                            )}
                        </div>
                        <h2 className="text-base font-semibold text-foreground">
                            {hasFilter
                                ? 'Pegawai Tidak Ditemukan'
                                : 'Belum Ada Pegawai'}
                        </h2>
                        <p className="mt-1 max-w-sm text-xs text-muted-foreground">
                            {hasFilter
                                ? 'Tidak ditemukan data pegawai yang cocok dengan kriteria pencarian Anda.'
                                : 'Belum ada data pegawai yang terdaftar di dalam sistem.'}
                        </p>
                    </section>
                )}

                <div className="mt-2">
                    <Pagination
                        links={staff.links}
                        from={staff.from}
                        to={staff.to}
                        total={staff.total}
                    />
                </div>
            </div>

            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Pegawai?"
                description={
                    selectedStaff
                        ? `Apakah Anda yakin ingin menghapus "${selectedStaff.name}"? Data pegawai akan dinonaktifkan dari sistem.`
                        : undefined
                }
                confirmText="Hapus"
                cancelText="Batal"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
