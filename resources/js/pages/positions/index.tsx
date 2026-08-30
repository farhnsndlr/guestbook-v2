import { Head, Link, router } from '@inertiajs/react';
import {
    Briefcase,
    CheckCircle2,
    Eye,
    Pencil,
    Plus,
    Search,
    SearchX,
    Trash2,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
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
import type { PaginatedData, Position, PositionFilters } from '@/types';

type Props = {
    positions: PaginatedData<Position>;
    filters: PositionFilters;
    can: {
        create: boolean;
    };
};

export default function PositionIndex({ positions, filters, can }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.is_active || 'all');
    const [sortBy, setSortBy] = useState(filters.sort_by || 'name');
    const [sortDirection, setSortDirection] = useState(
        filters.sort_direction || 'asc',
    );

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selectedPosition, setSelectedPosition] = useState<Position | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (newOverrides: Partial<PositionFilters> = {}) => {
        const currentParams = {
            search: search || undefined,
            is_active: statusFilter !== 'all' ? statusFilter : undefined,
            sort_by: sortBy,
            sort_direction: sortDirection,
            ...newOverrides,
        };

        router.get('/positions', currentParams, {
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

    const resetFilters = () => {
        setSearch('');
        setStatusFilter('all');
        router.get('/positions', {}, { preserveState: true, replace: true });
    };

    const handleDeleteClick = (position: Position) => {
        setSelectedPosition(position);
        setDeleteModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!selectedPosition) {
            return;
        }

        setIsDeleting(true);
        router.delete(`/positions/${selectedPosition.id}`, {
            onSuccess: () => {
                setDeleteModalOpen(false);
                setSelectedPosition(null);
                toast.success('Jabatan berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus jabatan.');
            },
            onFinish: () => {
                setIsDeleting(false);
            },
        });
    };

    const hasFilter = Boolean(filters.search || (filters.is_active && filters.is_active !== 'all'));

    return (
        <AdminDashboardLayout variant="admin">
            <Head title="Kelola Jabatan" />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                {/* Header */}
                <section className="rounded-2xl border border-border bg-card p-5 sm:p-6 neo-raised">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Kelola Jabatan
                            </h1>
                            <p className="mt-1 text-xs text-muted-foreground sm:text-sm">
                                Kelola master data jabatan struktural dan fungsional pada sistem Ditdaya.
                            </p>
                        </div>

                        {can.create && (
                            <Link
                                href="/positions/create"
                                className="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90 transition-colors"
                            >
                                <Plus className="h-4 w-4" />
                                Tambah Jabatan
                            </Link>
                        )}
                    </div>
                </section>

                {/* Search & Filter Toolbar */}
                <section className="rounded-2xl border border-border bg-card p-4 neo-sunken">
                    <form onSubmit={handleSearchSubmit} className="flex flex-col gap-3 sm:flex-row sm:items-center">
                        <div className="relative flex-1">
                            <Search className="absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                aria-label="Cari jabatan"
                                placeholder="Cari berdasarkan nama jabatan..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="h-11 rounded-xl border border-border bg-card pl-10 text-sm text-foreground placeholder:text-muted-foreground/60 focus-visible:ring-primary/20"
                            />
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5">
                            <Select value={statusFilter} onValueChange={handleStatusChange}>
                                <SelectTrigger aria-label="Filter status" className="h-11 w-full min-w-[150px] flex-1 rounded-xl border border-border bg-card text-sm sm:w-[170px] sm:flex-initial">
                                    <SelectValue placeholder="Semua Status" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Status</SelectItem>
                                    <SelectItem value="1">Aktif</SelectItem>
                                    <SelectItem value="0">Nonaktif</SelectItem>
                                </SelectContent>
                            </Select>

                            <Button
                                type="submit"
                                className="h-11 flex-1 rounded-xl bg-primary px-5 text-sm font-medium text-primary-foreground neo-raised active:neo-recessed sm:flex-none hover:bg-primary/90"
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

                {/* Desktop Table */}
                <section className="hidden rounded-2xl border border-border bg-card neo-raised lg:block overflow-hidden">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="border-b border-border bg-muted/30 text-xs font-semibold uppercase tracking-[0.05em] text-muted-foreground/80">
                                    <th className="px-5 py-4">Nama Jabatan</th>
                                    <th className="px-5 py-4">Deskripsi</th>
                                    <th className="px-5 py-4">Status</th>
                                    <th className="px-5 py-4 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border/50">
                                {positions.data.map((pos) => (
                                    <tr key={pos.id} className="transition-colors hover:bg-muted/20">
                                        <td className="px-5 py-4">
                                            <p className="font-semibold text-foreground">{pos.name}</p>
                                        </td>
                                        <td className="px-5 py-4 text-xs text-muted-foreground max-w-xs truncate">
                                            {pos.description || '—'}
                                        </td>
                                        <td className="px-5 py-4">
                                            {pos.is_active ? (
                                                <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold text-emerald-700 neo-sunken">
                                                    <CheckCircle2 className="h-3 w-3 text-emerald-500" />
                                                    Aktif
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold text-muted-foreground neo-sunken">
                                                    <XCircle className="h-3 w-3 text-muted-foreground" />
                                                    Nonaktif
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-5 py-4 text-right">
                                            <div className="flex items-center justify-end gap-2">
                                                <Link
                                                    href={`/positions/${pos.id}`}
                                                    className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-medium text-muted-foreground neo-raised active:neo-recessed hover:text-primary transition-colors"
                                                >
                                                    <Eye className="h-3.5 w-3.5" />
                                                    Lihat
                                                </Link>
                                                {can.create && (
                                                    <>
                                                        <Link
                                                            href={`/positions/${pos.id}/edit`}
                                                            className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-primary px-3 text-xs font-medium text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90 transition-colors"
                                                        >
                                                            <Pencil className="h-3.5 w-3.5" />
                                                            Ubah
                                                        </Link>
                                                        <button
                                                            type="button"
                                                            onClick={() => handleDeleteClick(pos)}
                                                            className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-destructive/20 bg-destructive/10 px-3 text-xs font-medium text-destructive hover:bg-destructive/20 transition-colors"
                                                        >
                                                            <Trash2 className="h-3.5 w-3.5" />
                                                            Hapus
                                                        </button>
                                                    </>
                                                )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                {/* Mobile / Tablet cards */}
                <section className="flex flex-col gap-3.5 lg:hidden">
                    {positions.data.map((pos) => (
                        <div key={pos.id} className="rounded-2xl border border-border bg-card p-4 sm:p-5 neo-raised">
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0 flex-1">
                                    <p className="break-words font-semibold text-foreground">{pos.name}</p>
                                    {pos.description && (
                                        <p className="break-words text-xs text-muted-foreground mt-1 line-clamp-2">
                                            {pos.description}
                                        </p>
                                    )}
                                </div>
                                <div>
                                    {pos.is_active ? (
                                        <span className="inline-flex shrink-0 items-center gap-1 rounded-full border border-border bg-card px-2.5 py-0.5 text-xs font-semibold text-emerald-700 neo-sunken">
                                            <CheckCircle2 className="h-3 w-3 text-emerald-500" />
                                            Aktif
                                        </span>
                                    ) : (
                                        <span className="inline-flex shrink-0 items-center gap-1 rounded-full border border-border bg-card px-2.5 py-0.5 text-xs font-semibold text-muted-foreground neo-sunken">
                                            <XCircle className="h-3 w-3" />
                                            Nonaktif
                                        </span>
                                    )}
                                </div>
                            </div>

                            <div className="mt-4 flex gap-2.5">
                                <Link
                                    href={`/positions/${pos.id}`}
                                    className="flex-1 inline-flex h-10 items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-3 text-xs font-medium text-muted-foreground neo-raised active:neo-recessed hover:text-primary transition-colors"
                                >
                                    <Eye className="h-3.5 w-3.5" />
                                    Lihat
                                </Link>
                                {can.create && (
                                    <>
                                        <Link
                                            href={`/positions/${pos.id}/edit`}
                                            className="flex-1 inline-flex h-10 items-center justify-center gap-1.5 rounded-xl bg-primary px-3 text-xs font-medium text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90 transition-colors"
                                        >
                                            <Pencil className="h-3.5 w-3.5" />
                                            Ubah
                                        </Link>
                                        <button
                                            type="button"
                                            onClick={() => handleDeleteClick(pos)}
                                            className="inline-flex h-10 items-center justify-center gap-1.5 rounded-xl border border-destructive/20 bg-destructive/10 px-3.5 text-xs font-medium text-destructive hover:bg-destructive/20 transition-colors"
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                        </button>
                                    </>
                                )}
                            </div>
                        </div>
                    ))}
                </section>

                {/* Empty state */}
                {positions.data.length === 0 && (
                    <section className="flex flex-col items-center justify-center rounded-2xl border border-border bg-card px-6 py-14 text-center neo-sunken">
                        <div className="mb-3.5 flex h-12 w-12 items-center justify-center rounded-full border border-border bg-card text-muted-foreground neo-raised">
                            {hasFilter ? <SearchX className="h-6 w-6" /> : <Briefcase className="h-6 w-6" />}
                        </div>
                        <h3 className="text-base font-semibold text-foreground">
                            {hasFilter ? 'Jabatan Tidak Ditemukan' : 'Belum Ada Data Jabatan'}
                        </h3>
                        <p className="mt-1 text-xs text-muted-foreground max-w-sm">
                            {hasFilter
                                ? 'Tidak ditemukan data jabatan yang cocok dengan kriteria pencarian Anda.'
                                : 'Mulai dengan menambahkan data jabatan baru ke dalam sistem Ditdaya.'}
                        </p>
                        {hasFilter ? (
                            <button
                                type="button"
                                onClick={resetFilters}
                                className="mt-4 inline-flex h-10 items-center justify-center rounded-xl border border-border bg-card px-5 text-xs font-medium text-muted-foreground neo-raised active:neo-recessed hover:text-primary transition-colors"
                            >
                                Reset Filter
                            </button>
                        ) : can.create && (
                            <Link
                                href="/positions/create"
                                className="mt-4 inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-xs font-semibold text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90 transition-colors"
                            >
                                <Plus className="h-4 w-4" />
                                Tambah Jabatan Baru
                            </Link>
                        )}
                    </section>
                )}

                <div className="mt-2">
                    <Pagination
                        links={positions.links}
                        from={positions.from}
                        to={positions.to}
                        total={positions.total}
                    />
                </div>
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Jabatan?"
                description={`Apakah Anda yakin ingin menghapus jabatan "${selectedPosition?.name}"? Data jabatan ini akan dinonaktifkan/dihapus dari daftar.`}
                confirmText="Hapus Jabatan"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
