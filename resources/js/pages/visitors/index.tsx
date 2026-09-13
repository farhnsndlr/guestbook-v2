import { Head, Link, router } from '@inertiajs/react';
import {
    CheckCircle2,
    Download,
    Eye,
    Pencil,
    Plus,
    Search,
    Trash2,
    Users,
    XCircle,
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
import { cn } from '@/lib/utils';
import type { PaginatedData, Visitor, VisitorFilters } from '@/types';

type Props = {
    visitors: PaginatedData<Visitor>;
    filters: VisitorFilters;
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
        viewIdentity: boolean;
    };
    layout_variant: 'admin' | 'staff';
};

function initials(name: string): string {
    return (
        name
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part[0]?.toUpperCase() ?? '')
            .join('') || '?'
    );
}

function ActiveBadge({ active }: { active: boolean }) {
    if (active) {
        return (
            <span className="inline-flex items-center gap-1 rounded-full border border-border bg-card px-2 py-0.5 text-xs font-medium text-emerald-600">
                <CheckCircle2 className="h-3 w-3" />
                Aktif
            </span>
        );
    }

    return (
        <span className="inline-flex items-center gap-1 rounded-full border border-border bg-card px-2 py-0.5 text-xs font-medium text-muted-foreground">
            <XCircle className="h-3 w-3" />
            Tidak Aktif
        </span>
    );
}

function RowActions({
    visitor,
    canUpdate,
    canDelete,
    onDelete,
}: {
    visitor: Visitor;
    canUpdate: boolean;
    canDelete: boolean;
    onDelete: (visitor: Visitor) => void;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label="Aksi pengunjung"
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
                        href={`/visitors/${visitor.id}`}
                        className="flex items-center gap-2"
                    >
                        <Eye className="h-4 w-4" />
                        Lihat
                    </Link>
                </DropdownMenuItem>
                {canUpdate && (
                    <DropdownMenuItem
                        asChild
                        className="text-sm text-muted-foreground hover:bg-primary/10 hover:text-primary focus:bg-primary/10"
                    >
                        <Link
                            href={`/visitors/${visitor.id}/edit`}
                            className="flex items-center gap-2"
                        >
                            <Pencil className="h-4 w-4" />
                            Ubah
                        </Link>
                    </DropdownMenuItem>
                )}
                {canDelete && (
                    <DropdownMenuItem
                        onClick={() => onDelete(visitor)}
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

function VisitorIdentity({ visitor }: { visitor: Visitor }) {
    return (
        <div className="flex items-center gap-3">
            <div className="neo-sunken flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-card text-xs font-semibold text-primary">
                {initials(visitor.name)}
            </div>
            <div className="min-w-0">
                <Link
                    href={`/visitors/${visitor.id}`}
                    className="block truncate text-sm font-semibold text-foreground hover:text-primary"
                >
                    {visitor.name}
                </Link>
                <p className="truncate text-xs text-muted-foreground/70">
                    {[visitor.institution_name, visitor.phone]
                        .filter(Boolean)
                        .join(' · ') || '—'}
                </p>
            </div>
        </div>
    );
}

export default function VisitorIndex({
    visitors,
    filters,
    can,
    layout_variant,
}: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(
        filters.is_active !== undefined ? String(filters.is_active) : 'all',
    );
    const [startDate, setStartDate] = useState(filters.start_date || '');
    const [endDate, setEndDate] = useState(filters.end_date || '');
    const [isExporting, setIsExporting] = useState(false);
    const [sortBy, setSortBy] = useState(filters.sort_by || 'created_at');
    const [sortDirection, setSortDirection] = useState<'asc' | 'desc'>(
        filters.sort_direction || 'desc',
    );

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selectedVisitor, setSelectedVisitor] = useState<Visitor | null>(
        null,
    );
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (overrides?: Partial<typeof filters>) => {
        const query: Record<string, string | undefined> = {
            search: search || undefined,
            is_active: statusFilter !== 'all' ? statusFilter : undefined,
            sort_by: sortBy !== 'created_at' ? sortBy : undefined,
            sort_direction:
                sortDirection !== 'desc' ? sortDirection : undefined,
            start_date: startDate || undefined,
            end_date: endDate || undefined,
            ...overrides,
        };
        Object.keys(query).forEach(
            (k) => query[k] === undefined && delete query[k],
        );
        router.get('/visitors', query as any, {
            preserveState: true,
            replace: true,
        });
    };

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (startDate && endDate && startDate > endDate) {
            toast.error('Tanggal mulai tidak boleh setelah tanggal akhir.');
            return;
        }
        applyFilters();
    };

    const exportVisitors = async () => {
        setIsExporting(true);
        const params = new URLSearchParams();
        if (search) params.set('search', search);
        if (statusFilter !== 'all') params.set('is_active', statusFilter);
        if (startDate) params.set('start_date', startDate);
        if (endDate) params.set('end_date', endDate);
        try {
            const response = await fetch(`/visitors/export?${params.toString()}`);
            if (!response.ok) throw new Error();
            const blob = await response.blob();
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = response.headers.get('content-disposition')?.match(/filename="?([^";]+)"?/)?.[1] || 'Pengunjung.xlsx';
            link.click();
            URL.revokeObjectURL(url);
        } catch {
            toast.error('Export gagal. Silakan coba kembali.');
        } finally {
            setIsExporting(false);
        }
    };

    const handleStatusChange = (val: string) => {
        setStatusFilter(val);
        applyFilters({ is_active: val !== 'all' ? (val as any) : undefined });
    };

    const handleSortChange = (field: string) => {
        const nextDirection =
            sortBy === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortBy(field);
        setSortDirection(nextDirection);
        applyFilters({ sort_by: field, sort_direction: nextDirection });
    };

    const resetFilters = () => {
        setSearch('');
        setStatusFilter('all');
        setStartDate('');
        setEndDate('');
        setSortBy('created_at');
        setSortDirection('desc');
        router.get('/visitors', {}, { preserveState: true, replace: true });
    };

    const handleDeleteClick = (visitor: Visitor) => {
        setSelectedVisitor(visitor);
        setDeleteModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!selectedVisitor) {
return;
}

        setIsDeleting(true);
        router.delete(`/visitors/${selectedVisitor.id}`, {
            onSuccess: () => {
                setDeleteModalOpen(false);
                setSelectedVisitor(null);
                toast.success('Pengunjung berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus pengunjung.');
            },
            onFinish: () => {
                setIsDeleting(false);
            },
        });
    };

    const hasFilter = Boolean(search || startDate || endDate) || statusFilter !== 'all';

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Pengunjung" />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header */}
                <section className="neo-subtle rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Pengunjung
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                Kelola data master pengunjung dan riwayat
                                kunjungan.
                            </p>
                        </div>

                        {can.create && (
                            <Link
                                href="/visitors/create"
                                className="neo-raised active:neo-recessed inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-xs font-semibold text-primary-foreground hover:bg-primary/90 sm:text-sm"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Tambah Pengunjung
                            </Link>
                        )}
                    </div>
                </section>

                {/* Toolbar */}
                <section className="neo-sunken rounded-xl border border-border bg-card p-3">
                    <form
                        onSubmit={handleSearchSubmit}
                        className="flex flex-col gap-3"
                    >
                        <div className="relative flex-1">
                            <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                aria-label="Cari pengunjung"
                                placeholder="Cari nama, telepon, atau nomor identitas..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="h-10 rounded-lg border border-border bg-card pl-9 text-sm text-foreground placeholder:text-muted-foreground/60"
                            />
                        </div>

                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-4">
                            <label className="text-xs font-medium text-muted-foreground">
                                Tanggal Mulai
                                <Input type="date" value={startDate} onChange={(event) => setStartDate(event.target.value)} className="mt-1 h-10" />
                            </label>
                            <label className="text-xs font-medium text-muted-foreground">
                                Tanggal Akhir
                                <Input type="date" value={endDate} onChange={(event) => setEndDate(event.target.value)} className="mt-1 h-10" />
                            </label>
                            <Select
                                value={statusFilter}
                                onValueChange={handleStatusChange}
                            >
                                <SelectTrigger
                                    aria-label="Filter status"
                                    className="h-10 w-full flex-1 rounded-lg border border-border bg-card text-sm sm:w-[130px] sm:flex-initial"
                                >
                                    <SelectValue />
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
                                className="neo-raised active:neo-recessed h-10 rounded-lg bg-primary px-4 text-sm text-primary-foreground hover:bg-primary/90"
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
                            <Button type="button" variant="outline" disabled={isExporting} onClick={exportVisitors} className="h-10 gap-2">
                                <Download className="h-4 w-4" />
                                {isExporting ? 'Mempersiapkan file...' : 'Export Excel'}
                            </Button>
                        </div>
                    </form>
                </section>

                {/* Data Surface */}
                {visitors.data.length === 0 ? (
                    <section className="neo-sunken flex flex-col items-center justify-center rounded-xl border border-border bg-card px-6 py-12 text-center">
                        <div className="neo-raised mb-4 flex h-14 w-14 items-center justify-center rounded-full border border-border bg-card text-muted-foreground/50">
                            <Users className="h-6 w-6" />
                        </div>
                        <h3 className="text-sm font-semibold text-foreground">
                            {hasFilter
                                ? 'Pengunjung Tidak Ditemukan'
                                : 'Belum Ada Pengunjung'}
                        </h3>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {hasFilter
                                ? 'Tidak ada pengunjung yang sesuai dengan pencarian atau filter.'
                                : 'Belum ada data pengunjung yang tersedia.'}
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
                                href="/visitors/create"
                                className="neo-raised active:neo-recessed mt-4 inline-flex h-10 items-center gap-1.5 rounded-lg bg-primary px-4 text-xs font-semibold text-primary-foreground hover:bg-primary/90"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Tambah Pengunjung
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
                                        <th
                                            className="cursor-pointer px-4 py-3 font-semibold hover:text-primary"
                                            onClick={() =>
                                                handleSortChange('name')
                                            }
                                        >
                                            <span className="flex items-center gap-1">
                                                Nama
                                                {sortBy === 'name' && (
                                                    <span className="text-primary">
                                                        {sortDirection === 'asc'
                                                            ? '↑'
                                                            : '↓'}
                                                    </span>
                                                )}
                                            </span>
                                        </th>
                                        <th className="px-4 py-3 font-semibold">
                                            Instansi
                                        </th>
                                        <th className="px-4 py-3 font-semibold">
                                            Telepon
                                        </th>
                                        <th
                                            className="cursor-pointer px-4 py-3 font-semibold hover:text-primary"
                                            onClick={() =>
                                                handleSortChange('is_active')
                                            }
                                        >
                                            <span className="flex items-center gap-1">
                                                Status
                                                {sortBy === 'is_active' && (
                                                    <span className="text-primary">
                                                        {sortDirection === 'asc'
                                                            ? '↑'
                                                            : '↓'}
                                                    </span>
                                                )}
                                            </span>
                                        </th>
                                        <th className="px-4 py-3 text-right font-semibold">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {visitors.data.map((v) => (
                                        <tr
                                            key={v.id}
                                            className="hover:bg-primary/[0.02]"
                                        >
                                            <td className="px-4 py-3">
                                                <VisitorIdentity visitor={v} />
                                            </td>
                                            <td className="px-4 py-3">
                                                <span className="truncate text-sm text-muted-foreground">
                                                    {v.institution_name || '—'}
                                                </span>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-muted-foreground">
                                                {v.phone}
                                            </td>
                                            <td className="px-4 py-3">
                                                <ActiveBadge
                                                    active={v.is_active}
                                                />
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <RowActions
                                                    visitor={v}
                                                    canUpdate={can.update}
                                                    canDelete={can.delete}
                                                    onDelete={handleDeleteClick}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {/* Mobile List */}
                        <div className="divide-y divide-border lg:hidden">
                            {visitors.data.map((v) => (
                                <div
                                    key={v.id}
                                    className="flex items-start justify-between gap-3 p-4"
                                >
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center gap-3">
                                            <div className="neo-sunken flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-card text-xs font-semibold text-primary">
                                                {initials(v.name)}
                                            </div>
                                            <div className="min-w-0">
                                                <Link
                                                    href={`/visitors/${v.id}`}
                                                    className="block truncate text-sm font-semibold text-foreground"
                                                >
                                                    {v.name}
                                                </Link>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {v.phone}
                                                </p>
                                            </div>
                                        </div>
                                        <p className="mt-2 truncate text-xs text-muted-foreground">
                                            {v.institution_name ||
                                                'Tanpa instansi'}
                                        </p>
                                        <div className="mt-2">
                                            <ActiveBadge active={v.is_active} />
                                        </div>
                                    </div>
                                    <div className="shrink-0">
                                        <RowActions
                                            visitor={v}
                                            canUpdate={can.update}
                                            canDelete={can.delete}
                                            onDelete={handleDeleteClick}
                                        />
                                    </div>
                                </div>
                            ))}
                        </div>

                        {/* Pagination */}
                        <div className="border-t border-border p-4">
                            <Pagination
                                links={visitors.links}
                                from={visitors.from}
                                to={visitors.to}
                                total={visitors.total}
                            />
                        </div>
                    </section>
                )}
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Pengunjung"
                description={`Apakah Anda yakin ingin menghapus "${selectedVisitor?.name}"? Data akan dihapus secara lunak (soft-delete).`}
                confirmText="Hapus"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
