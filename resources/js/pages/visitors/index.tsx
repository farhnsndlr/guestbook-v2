import { Head, Link, router } from '@inertiajs/react';
import {
    CheckCircle2,
    Eye,
    Pencil,
    Plus,
    Search,
    Trash2,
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
import type { PaginatedData, Visitor, VisitorFilters } from '@/types';
import { cn } from '@/lib/utils';

type Props = {
    visitors: PaginatedData<Visitor>;
    filters: VisitorFilters;
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
    };
};

function initials(name: string): string {
    return name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('') || '?';
}

function ActiveBadge({ active }: { active: boolean }) {
    if (active) {
        return (
            <span className="inline-flex items-center gap-1 rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">
                <CheckCircle2 className="h-3 w-3" />
                Aktif
            </span>
        );
    }

    return (
        <span className="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-[#404751]">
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
                    className="h-8 w-8 text-[#404751] hover:bg-[#067ac1]/10 hover:text-[#067ac1]"
                >
                    <span className="sr-only">Aksi</span>
                    <svg className="h-4 w-4" fill="currentColor" viewBox="0 0 24 24">
                        <circle cx="12" cy="6" r="1.5" />
                        <circle cx="12" cy="12" r="1.5" />
                        <circle cx="12" cy="18" r="1.5" />
                    </svg>
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="bg-[#f0f2f5] border-white/40 neo-raised">
                <DropdownMenuItem asChild className="text-sm text-[#404751] hover:bg-[#067ac1]/10 hover:text-[#067ac1] focus:bg-[#067ac1]/10">
                    <Link href={`/visitors/${visitor.id}`} className="flex items-center gap-2">
                        <Eye className="h-4 w-4" />
                        Lihat
                    </Link>
                </DropdownMenuItem>
                {canUpdate && (
                    <DropdownMenuItem asChild className="text-sm text-[#404751] hover:bg-[#067ac1]/10 hover:text-[#067ac1] focus:bg-[#067ac1]/10">
                        <Link href={`/visitors/${visitor.id}/edit`} className="flex items-center gap-2">
                            <Pencil className="h-4 w-4" />
                            Ubah
                        </Link>
                    </DropdownMenuItem>
                )}
                {canDelete && (
                    <DropdownMenuItem
                        onClick={() => onDelete(visitor)}
                        className="flex cursor-pointer items-center gap-2 text-sm text-red-600 hover:bg-red-50 focus:bg-red-50"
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
            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-white/40 bg-[#f0f2f5] text-xs font-semibold text-[#067ac1] neo-sunken">
                {initials(visitor.name)}
            </div>
            <div className="min-w-0">
                <Link
                    href={`/visitors/${visitor.id}`}
                    className="block truncate text-sm font-semibold text-[#0d1c2e] hover:text-[#067ac1]"
                >
                    {visitor.name}
                </Link>
                <p className="truncate text-xs text-[#404751]">{visitor.phone}</p>
            </div>
        </div>
    );
}

export default function VisitorIndex({ visitors, filters, can }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.is_active || 'all');
    const [sortBy, setSortBy] = useState(filters.sort_by || 'name');
    const [sortDirection, setSortDirection] = useState(
        filters.sort_direction || 'asc',
    );

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selectedVisitor, setSelectedVisitor] = useState<Visitor | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (newOverrides: Partial<VisitorFilters> = {}) => {
        const currentParams = {
            search: search || undefined,
            is_active: statusFilter !== 'all' ? statusFilter : undefined,
            sort_by: sortBy,
            sort_direction: sortDirection,
            ...newOverrides,
        };

        router.get('/visitors', currentParams, {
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
        router.get('/visitors', {}, { preserveState: true, replace: true });
    };

    const handleDeleteClick = (visitor: Visitor) => {
        setSelectedVisitor(visitor);
        setDeleteModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!selectedVisitor) return;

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

    const hasFilter = Boolean(search) || statusFilter !== 'all';

    return (
        <AdminDashboardLayout>
            <Head title="Pengunjung" />

            <main className="flex flex-1 flex-col gap-4 p-4">
                {/* Header */}
                <section className="rounded-xl border border-white/40 bg-[#f0f2f5] px-4 py-4 neo-raised">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-lg font-semibold text-[#0d1c2e]">Pengunjung</h1>
                            <p className="text-xs text-[#404751]">Kelola data pengunjung</p>
                        </div>

                        {can.create && (
                            <Link
                                href="/visitors/create"
                                className="inline-flex h-10 items-center justify-center gap-1.5 rounded-lg bg-[#067ac1] px-4 text-xs font-semibold text-white neo-raised active:neo-recessed"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Tambah Pengunjung
                            </Link>
                        )}
                    </div>
                </section>

                {/* Toolbar */}
                <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-3 neo-sunken">
                    <form onSubmit={handleSearchSubmit} className="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <div className="relative flex-1">
                            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#404751]" />
                            <Input
                                type="search"
                                placeholder="Cari nama, telepon, atau nomor identitas..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="h-10 rounded-lg border border-white/40 bg-[#f0f2f5] pl-9 text-sm text-[#0d1c2e] placeholder:text-[#404751]/50"
                            />
                        </div>

                        <div className="flex items-center gap-2">
                            <Select value={statusFilter} onValueChange={handleStatusChange}>
                                <SelectTrigger className="h-10 w-[130px] rounded-lg border border-white/40 bg-[#f0f2f5] text-sm">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Status</SelectItem>
                                    <SelectItem value="1">Aktif</SelectItem>
                                    <SelectItem value="0">Tidak Aktif</SelectItem>
                                </SelectContent>
                            </Select>

                            <Button
                                type="submit"
                                className="h-10 rounded-lg bg-[#067ac1] px-4 text-sm text-white neo-raised active:neo-recessed"
                            >
                                Cari
                            </Button>

                            {hasFilter && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={resetFilters}
                                    className="h-10 rounded-lg px-3 text-sm text-[#404751] hover:bg-[#067ac1]/5 hover:text-[#067ac1]"
                                >
                                    Reset
                                </Button>
                            )}
                        </div>
                    </form>
                </section>

                {/* Data Surface */}
                {visitors.data.length === 0 ? (
                    <section className="flex flex-col items-center justify-center rounded-xl border border-white/40 bg-[#f0f2f5] py-12 text-center neo-sunken">
                        <Users className="mb-3 h-9 w-9 text-[#404751]/40" />
                        <h3 className="text-sm font-semibold text-[#0d1c2e]">
                            {hasFilter ? 'Pengunjung Tidak Ditemukan' : 'Belum Ada Pengunjung'}
                        </h3>
                        <p className="mt-1 text-xs text-[#404751]">
                            {hasFilter
                                ? 'Coba ubah kata kunci atau filter.'
                                : 'Tambahkan data pengunjung pertama.'}
                        </p>
                        {can.create && !hasFilter && (
                            <Link
                                href="/visitors/create"
                                className="mt-4 inline-flex h-10 items-center gap-1.5 rounded-lg bg-[#067ac1] px-4 text-xs font-semibold text-white neo-raised active:neo-recessed"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Tambah Pengunjung
                            </Link>
                        )}
                        {hasFilter && (
                            <button
                                type="button"
                                onClick={resetFilters}
                                className="mt-4 text-xs font-medium text-[#067ac1] hover:underline"
                            >
                                Reset Filter
                            </button>
                        )}
                    </section>
                ) : (
                    <section className="overflow-hidden rounded-xl border border-white/40 bg-[#f0f2f5] neo-sunken">
                        {/* Desktop Table */}
                        <div className="hidden md:block">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b border-white/40 text-xs uppercase tracking-wide text-[#404751]">
                                        <th
                                            className="cursor-pointer px-4 py-3 font-semibold hover:text-[#067ac1]"
                                            onClick={() => handleSortChange('name')}
                                        >
                                            <span className="flex items-center gap-1">
                                                Nama
                                                {sortBy === 'name' && (
                                                    <span className="text-[#067ac1]">
                                                        {sortDirection === 'asc' ? '↑' : '↓'}
                                                    </span>
                                                )}
                                            </span>
                                        </th>
                                        <th className="px-4 py-3 font-semibold">Identitas</th>
                                        <th className="px-4 py-3 font-semibold">Telepon</th>
                                        <th
                                            className="cursor-pointer px-4 py-3 font-semibold hover:text-[#067ac1]"
                                            onClick={() => handleSortChange('is_active')}
                                        >
                                            <span className="flex items-center gap-1">
                                                Status
                                                {sortBy === 'is_active' && (
                                                    <span className="text-[#067ac1]">
                                                        {sortDirection === 'asc' ? '↑' : '↓'}
                                                    </span>
                                                )}
                                            </span>
                                        </th>
                                        <th className="px-4 py-3 text-right font-semibold">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-white/30">
                                    {visitors.data.map((v) => (
                                        <tr key={v.id} className="hover:bg-[#067ac1]/[0.02]">
                                            <td className="px-4 py-3">
                                                <VisitorIdentity visitor={v} />
                                            </td>
                                            <td className="px-4 py-3">
                                                {v.identification_type ? (
                                                    <div>
                                                        <p className="text-xs text-[#404751]">{v.identification_type}</p>
                                                        <p className="truncate font-mono text-xs text-[#0d1c2e]">
                                                            {v.identification_number}
                                                        </p>
                                                    </div>
                                                ) : (
                                                    <span className="text-xs text-[#404751]/60">—</span>
                                                )}
                                            </td>
                                            <td className="px-4 py-3 text-xs text-[#404751]">{v.phone}</td>
                                            <td className="px-4 py-3">
                                                <ActiveBadge active={v.is_active} />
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
                        <div className="divide-y divide-white/30 md:hidden">
                            {visitors.data.map((v) => (
                                <div key={v.id} className="flex items-start justify-between gap-3 p-4">
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center gap-3">
                                            <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-white/40 bg-[#f0f2f5] text-xs font-semibold text-[#067ac1] neo-sunken">
                                                {initials(v.name)}
                                            </div>
                                            <div className="min-w-0">
                                                <Link href={`/visitors/${v.id}`} className="block truncate text-sm font-semibold text-[#0d1c2e]">
                                                    {v.name}
                                                </Link>
                                                <p className="truncate text-xs text-[#404751]">{v.phone}</p>
                                            </div>
                                        </div>
                                        {v.identification_type && (
                                            <p className="mt-2 truncate text-xs text-[#404751]">
                                                {v.identification_type}:{' '}
                                                <span className="font-mono">{v.identification_number}</span>
                                            </p>
                                        )}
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
                        <div className="border-t border-white/40 p-4">
                            <Pagination
                                links={visitors.links}
                                from={visitors.from}
                                to={visitors.to}
                                total={visitors.total}
                            />
                        </div>
                    </section>
                )}
            </main>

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
