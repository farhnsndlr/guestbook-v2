import { Head, Link, router } from '@inertiajs/react';
import {
    Briefcase,
    CheckCircle2,
    Eye,
    MoreHorizontal,
    Pencil,
    Plus,
    Search,
    Trash2,
    UserPlus,
    Users,
    XCircle,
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
import type { PaginatedData, Position, Staff, StaffFilters } from '@/types';

type Props = {
    staff: PaginatedData<Staff>;
    positions: Position[];
    filters: StaffFilters;
    can: {
        create: boolean;
    };
};

export default function StaffIndex({ staff, positions = [], filters, can }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.is_active || 'all');
    const [positionFilter, setPositionFilter] = useState(filters.position_id || 'all');
    const [sortBy, setSortBy] = useState(filters.sort_by || 'name');
    const [sortDirection, setSortDirection] = useState(
        filters.sort_direction || 'asc',
    );

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selectedStaff, setSelectedStaff] = useState<Staff | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (newOverrides: Partial<StaffFilters> = {}) => {
        const currentParams = {
            search: search || undefined,
            is_active: statusFilter !== 'all' ? statusFilter : undefined,
            position_id: positionFilter !== 'all' ? positionFilter : undefined,
            sort_by: sortBy,
            sort_direction: sortDirection,
            ...newOverrides,
        };

        router.get('/staff', currentParams, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilters({ search });
    };

    const handleStatusChange = (val: string) => {
        setStatusFilter(val);
        applyFilters({ is_active: val !== 'all' ? val : undefined });
    };

    const handlePositionChange = (val: string) => {
        setPositionFilter(val);
        applyFilters({ position_id: val !== 'all' ? val : undefined });
    };

    const handleSortChange = (field: string) => {
        const nextDirection =
            sortBy === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortBy(field);
        setSortDirection(nextDirection);
        applyFilters({ sort_by: field, sort_direction: nextDirection });
    };

    const handleDeleteClick = (staffItem: Staff) => {
        setSelectedStaff(staffItem);
        setDeleteModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!selectedStaff) {
            return;
        }

        setIsDeleting(true);
        router.delete(`/staff/${selectedStaff.id}`, {
            onSuccess: () => {
                setDeleteModalOpen(false);
                setSelectedStaff(null);
                toast.success('Pegawai berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus pegawai.');
            },
            onFinish: () => {
                setIsDeleting(false);
            },
        });
    };

    return (
        <AdminDashboardLayout variant="admin">
            <Head title="Daftar Pegawai - Master Data" />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                <section className="rounded-2xl border border-border bg-card p-5 sm:p-6 neo-raised">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-3">
                            <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary neo-sunken">
                                <Users className="h-5 w-5" />
                            </div>
                            <div>
                                <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                    Daftar Pegawai
                                </h1>
                                <p className="text-xs text-muted-foreground sm:text-sm">
                                    Kelola master data pegawai dan jabatan untuk penugasan layanan pengunjung.
                                </p>
                            </div>
                        </div>

                        {can.create && (
                            <Link
                                href="/staff/create"
                                className="inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90 transition-colors"
                            >
                                <UserPlus className="h-4 w-4" />
                                Tambah Pegawai
                            </Link>
                        )}
                    </div>
                </section>

                <section className="rounded-2xl border border-border bg-card p-4 sm:p-5 neo-raised">
                    <form
                        onSubmit={handleSearchSubmit}
                        className="flex flex-col gap-3 lg:flex-row lg:items-center"
                    >
                        <div className="relative flex-1">
                            <Search className="absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                placeholder="Cari berdasarkan nama atau email..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="h-11 w-full rounded-xl border border-border bg-card pl-10 text-sm placeholder:text-muted-foreground/60"
                            />
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5">
                            <Select
                                value={positionFilter}
                                onValueChange={handlePositionChange}
                            >
                                <SelectTrigger className="h-11 min-w-[160px] rounded-xl border border-border bg-card text-sm">
                                    <SelectValue placeholder="Semua Jabatan" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Semua Jabatan
                                    </SelectItem>
                                    {positions.map((p) => (
                                        <SelectItem key={p.id} value={p.id}>
                                            {p.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={statusFilter}
                                onValueChange={handleStatusChange}
                            >
                                <SelectTrigger className="h-11 min-w-[140px] rounded-xl border border-border bg-card text-sm">
                                    <SelectValue placeholder="Status" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Semua Status
                                    </SelectItem>
                                    <SelectItem value="1">
                                        Aktif
                                    </SelectItem>
                                    <SelectItem value="0">
                                        Tidak Aktif
                                    </SelectItem>
                                </SelectContent>
                            </Select>

                            <Button
                                type="submit"
                                className="h-11 rounded-xl border border-border bg-card px-5 text-sm font-semibold text-foreground neo-raised active:neo-recessed hover:text-primary transition-colors"
                            >
                                Cari
                            </Button>
                        </div>
                    </form>
                </section>

                {staff.data.length === 0 ? (
                    <section className="flex flex-col items-center justify-center rounded-2xl border border-border bg-card p-12 text-center neo-raised">
                        <div className="flex h-16 w-16 items-center justify-center rounded-2xl bg-muted neo-sunken">
                            <Users className="h-8 w-8 text-muted-foreground" />
                        </div>
                        <h3 className="mt-4 text-base font-bold text-foreground sm:text-lg">
                            Tidak Ada Pegawai Ditemukan
                        </h3>
                        <p className="mt-1 max-w-sm text-xs text-muted-foreground sm:text-sm">
                            {search || statusFilter !== 'all' || positionFilter !== 'all'
                                ? 'Tidak ada data yang sesuai dengan filter pencarian saat ini.'
                                : 'Belum ada data pegawai. Tambahkan pegawai pertama untuk memulai.'}
                        </p>
                        {can.create && (
                            <Link
                                href="/staff/create"
                                className="mt-6 inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90 transition-colors"
                            >
                                <Plus className="h-4 w-4" />
                                Tambah Pegawai
                            </Link>
                        )}
                    </section>
                ) : (
                    <section className="flex flex-col overflow-hidden rounded-2xl border border-border bg-card neo-raised">
                        <div className="hidden overflow-x-auto md:block">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b border-border bg-muted/40 text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="cursor-pointer px-6 py-4 hover:text-foreground transition-colors"
                                            onClick={() => handleSortChange('name')}
                                        >
                                            <div className="flex items-center gap-1.5">
                                                <span>Nama Pegawai</span>
                                                {sortBy === 'name' && (
                                                    <span className="text-primary font-bold">
                                                        {sortDirection === 'asc' ? '↑' : '↓'}
                                                    </span>
                                                )}
                                            </div>
                                        </th>
                                        <th scope="col" className="px-6 py-4">
                                            Jabatan
                                        </th>
                                        <th scope="col" className="px-6 py-4">
                                            Kontak
                                        </th>
                                        <th
                                            scope="col"
                                            className="cursor-pointer px-6 py-4 hover:text-foreground transition-colors"
                                            onClick={() => handleSortChange('is_active')}
                                        >
                                            <div className="flex items-center gap-1.5">
                                                <span>Status</span>
                                                {sortBy === 'is_active' && (
                                                    <span className="text-primary font-bold">
                                                        {sortDirection === 'asc' ? '↑' : '↓'}
                                                    </span>
                                                )}
                                            </div>
                                        </th>
                                        <th scope="col" className="px-6 py-4 text-right">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border/60">
                                    {staff.data.map((s) => (
                                        <tr
                                            key={s.id}
                                            className="transition-colors hover:bg-muted/30"
                                        >
                                            <td className="px-6 py-4">
                                                <Link
                                                    href={`/staff/${s.id}`}
                                                    className="font-semibold text-foreground hover:text-primary transition-colors"
                                                >
                                                    {s.name}
                                                </Link>
                                                <p className="text-xs text-muted-foreground mt-0.5">
                                                    {s.email}
                                                </p>
                                            </td>
                                            <td className="px-6 py-4">
                                                <span className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1 text-xs font-semibold text-foreground neo-sunken">
                                                    <Briefcase className="h-3.5 w-3.5 text-primary" />
                                                    {s.position?.name ?? '—'}
                                                </span>
                                            </td>
                                            <td className="px-6 py-4 font-mono text-xs text-muted-foreground">
                                                {s.phone || '—'}
                                            </td>
                                            <td className="px-6 py-4">
                                                {s.is_active ? (
                                                    <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold text-emerald-700 neo-raised">
                                                        <CheckCircle2 className="h-3.5 w-3.5 text-emerald-500" />
                                                        Aktif
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold text-muted-foreground neo-raised">
                                                        <XCircle className="h-3.5 w-3.5" />
                                                        Tidak Aktif
                                                    </span>
                                                )}
                                            </td>
                                            <td className="px-6 py-4 text-right">
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <button
                                                            type="button"
                                                            className="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground neo-raised active:neo-recessed hover:text-primary transition-colors"
                                                        >
                                                            <MoreHorizontal className="h-4 w-4" />
                                                            <span className="sr-only">Aksi</span>
                                                        </button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end" className="w-40">
                                                        <DropdownMenuItem asChild>
                                                            <Link
                                                                href={`/staff/${s.id}`}
                                                                className="flex items-center gap-2 cursor-pointer"
                                                            >
                                                                <Eye className="h-4 w-4" />
                                                                Lihat Detail
                                                            </Link>
                                                        </DropdownMenuItem>
                                                        {can.create && (
                                                            <>
                                                                <DropdownMenuItem asChild>
                                                                    <Link
                                                                        href={`/staff/${s.id}/edit`}
                                                                        className="flex items-center gap-2 cursor-pointer"
                                                                    >
                                                                        <Pencil className="h-4 w-4" />
                                                                        Ubah Data
                                                                    </Link>
                                                                </DropdownMenuItem>
                                                                <DropdownMenuItem
                                                                    onClick={() => handleDeleteClick(s)}
                                                                    className="flex items-center gap-2 text-destructive focus:text-destructive cursor-pointer"
                                                                >
                                                                    <Trash2 className="h-4 w-4" />
                                                                    Hapus
                                                                </DropdownMenuItem>
                                                            </>
                                                        )}
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        <div className="divide-y divide-border/60 md:hidden">
                            {staff.data.map((s) => (
                                <div key={s.id} className="p-4 space-y-3">
                                    <div className="flex items-start justify-between gap-3">
                                        <div>
                                            <Link
                                                href={`/staff/${s.id}`}
                                                className="font-bold text-foreground hover:text-primary transition-colors text-sm"
                                            >
                                                {s.name}
                                            </Link>
                                            <p className="text-xs text-muted-foreground mt-0.5">
                                                {s.email}
                                            </p>
                                        </div>
                                        {s.is_active ? (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-border bg-card px-2.5 py-0.5 text-[11px] font-semibold text-emerald-700 neo-raised">
                                                <CheckCircle2 className="h-3 w-3 text-emerald-500" />
                                                Aktif
                                            </span>
                                        ) : (
                                            <span className="inline-flex items-center gap-1 rounded-full border border-border bg-card px-2.5 py-0.5 text-[11px] font-semibold text-muted-foreground neo-raised">
                                                <XCircle className="h-3 w-3" />
                                                Nonaktif
                                            </span>
                                        )}
                                    </div>

                                    <div className="flex items-center gap-2 text-xs">
                                        <span className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1 font-semibold text-foreground neo-sunken">
                                            <Briefcase className="h-3.5 w-3.5 text-primary" />
                                            {s.position?.name ?? '—'}
                                        </span>
                                        {s.phone && (
                                            <span className="font-mono text-muted-foreground text-xs">
                                                {s.phone}
                                            </span>
                                        )}
                                    </div>

                                    <div className="flex items-center justify-end gap-2 pt-1">
                                        <Link
                                            href={`/staff/${s.id}`}
                                            className="inline-flex h-9 items-center gap-1.5 rounded-xl border border-border bg-card px-3 text-xs font-medium text-foreground neo-raised active:neo-recessed"
                                        >
                                            <Eye className="h-3.5 w-3.5" />
                                            Detail
                                        </Link>
                                        {can.create && (
                                            <>
                                                <Link
                                                    href={`/staff/${s.id}/edit`}
                                                    className="inline-flex h-9 items-center gap-1.5 rounded-xl bg-primary px-3 text-xs font-medium text-primary-foreground neo-raised active:neo-recessed"
                                                >
                                                    <Pencil className="h-3.5 w-3.5" />
                                                    Ubah
                                                </Link>
                                                <button
                                                    type="button"
                                                    onClick={() => handleDeleteClick(s)}
                                                    className="inline-flex h-9 w-9 items-center justify-center rounded-xl border border-destructive/20 bg-destructive/10 text-destructive hover:bg-destructive/20"
                                                >
                                                    <Trash2 className="h-3.5 w-3.5" />
                                                </button>
                                            </>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>

                        <div className="border-t border-border px-5 py-3">
                            <Pagination
                                links={staff.links}
                                from={staff.from}
                                to={staff.to}
                                total={staff.total}
                            />
                        </div>
                    </section>
                )}
            </div>

            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Pegawai"
                description={`Apakah Anda yakin ingin menghapus "${selectedStaff?.name}"? Data pegawai akan dinonaktifkan dari sistem.`}
                confirmText="Hapus Pegawai"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
