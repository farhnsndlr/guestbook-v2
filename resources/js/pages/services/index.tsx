import { Head, Link, router } from '@inertiajs/react';
import {
    CheckCircle2,
    Eye,
    Layers,
    Pencil,
    Plus,
    Search,
    SearchX,
    Trash2,
    Users,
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
import type { PaginatedData, Service, ServiceFilters } from '@/types';

type ServiceWithCount = Service & {
    staff_count?: number;
};

type Props = {
    services: PaginatedData<ServiceWithCount>;
    filters: ServiceFilters;
    can: {
        create: boolean;
    };
};

export default function ServiceIndex({ services, filters, can }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(
        filters.is_active || 'all',
    );
    const [sortBy, setSortBy] = useState(filters.sort_by || 'name');
    const [sortDirection, setSortDirection] = useState(
        filters.sort_direction || 'asc',
    );

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selectedService, setSelectedService] = useState<Service | null>(
        null,
    );
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (newOverrides: Partial<ServiceFilters> = {}) => {
        const currentParams = {
            search: search || undefined,
            is_active: statusFilter !== 'all' ? statusFilter : undefined,
            sort_by: sortBy,
            sort_direction: sortDirection,
            ...newOverrides,
        };

        router.get('/services', currentParams, {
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
        router.get('/services', {}, { preserveState: true, replace: true });
    };

    const handleDeleteClick = (service: Service) => {
        setSelectedService(service);
        setDeleteModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!selectedService) {
            return;
        }

        setIsDeleting(true);
        router.delete(`/services/${selectedService.id}`, {
            onSuccess: () => {
                setDeleteModalOpen(false);
                setSelectedService(null);
                toast.success('Layanan berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus layanan.');
            },
            onFinish: () => {
                setIsDeleting(false);
            },
        });
    };

    const hasFilter = Boolean(
        filters.search || (filters.is_active && filters.is_active !== 'all'),
    );

    return (
        <AdminDashboardLayout variant="admin">
            <Head title="Manajemen Layanan" />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                {/* Header */}
                <section className="neo-raised rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Manajemen Layanan
                            </h1>
                            <p className="mt-1 text-xs text-muted-foreground sm:text-sm">
                                Kelola master data layanan publik Ditdaya dan
                                penugasan pegawai penanggung jawab.
                            </p>
                        </div>

                        {can.create && (
                            <Link
                                href="/services/create"
                                className="neo-raised active:neo-recessed inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary/90"
                            >
                                <Plus className="h-4 w-4" />
                                Tambah Layanan
                            </Link>
                        )}
                    </div>
                </section>

                {/* Search & Filter Toolbar */}
                <section className="neo-sunken rounded-2xl border border-border bg-card p-4">
                    <form
                        onSubmit={handleSearchSubmit}
                        className="flex flex-col gap-3 sm:flex-row sm:items-center"
                    >
                        <div className="relative flex-1">
                            <Search className="absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                aria-label="Cari layanan"
                                placeholder="Cari berdasarkan nama, kode, atau deskripsi layanan..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="h-11 rounded-xl border border-border bg-card pl-10 text-sm text-foreground placeholder:text-muted-foreground/60 focus-visible:ring-primary/20"
                            />
                        </div>

                        <div className="flex flex-wrap items-center gap-2.5">
                            <Select
                                value={statusFilter}
                                onValueChange={handleStatusChange}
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
                                    <SelectItem value="0">Nonaktif</SelectItem>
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

                {/* Table & Cards or Empty State */}
                {services.data.length > 0 ? (
                    <>
                        {/* Desktop Table */}
                        <section className="neo-raised hidden overflow-hidden rounded-2xl border border-border bg-card lg:block">
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead>
                                        <tr className="border-b border-border bg-muted/30 text-xs font-semibold tracking-[0.05em] text-muted-foreground/80 uppercase">
                                            <th className="w-[28%] px-5 py-3.5">
                                                Nama Layanan
                                            </th>
                                            <th className="px-5 py-3.5">
                                                Deskripsi
                                            </th>
                                            <th className="w-[140px] px-5 py-3.5">
                                                Pegawai
                                            </th>
                                            <th className="w-[110px] px-5 py-3.5">
                                                Status
                                            </th>
                                            <th className="w-[180px] px-5 py-3.5 text-right">
                                                Aksi
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border/50">
                                        {services.data.map((svc) => (
                                            <tr
                                                key={svc.id}
                                                className="transition-colors hover:bg-muted/20"
                                            >
                                                <td className="px-5 py-3.5 align-middle">
                                                    <Link
                                                        href={`/services/${svc.id}`}
                                                        className="line-clamp-2 font-semibold text-foreground transition-colors hover:text-primary"
                                                    >
                                                        {svc.name}
                                                    </Link>
                                                </td>
                                                <td className="px-5 py-3.5 align-middle">
                                                    <p className="line-clamp-2 text-xs leading-relaxed text-muted-foreground">
                                                        {svc.description || '—'}
                                                    </p>
                                                </td>
                                                <td className="px-5 py-3.5 align-middle">
                                                    <span className="neo-sunken inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1 text-xs font-medium whitespace-nowrap text-foreground">
                                                        <Users className="h-3.5 w-3.5 shrink-0 text-muted-foreground" />
                                                        <span>
                                                            {svc.staff_count ??
                                                                0}{' '}
                                                            Pegawai
                                                        </span>
                                                    </span>
                                                </td>
                                                <td className="px-5 py-3.5 align-middle">
                                                    {svc.is_active ? (
                                                        <span className="neo-sunken inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold whitespace-nowrap text-emerald-700">
                                                            <CheckCircle2 className="h-3.5 w-3.5 shrink-0 text-emerald-500" />
                                                            Aktif
                                                        </span>
                                                    ) : (
                                                        <span className="neo-sunken inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold whitespace-nowrap text-muted-foreground">
                                                            <XCircle className="h-3.5 w-3.5 shrink-0 text-muted-foreground" />
                                                            Nonaktif
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-5 py-3.5 text-right align-middle">
                                                    <div className="flex items-center justify-end gap-1.5">
                                                        <Link
                                                            href={`/services/${svc.id}`}
                                                            className="neo-raised active:neo-recessed inline-flex h-8 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-2.5 text-xs font-medium text-muted-foreground transition-colors hover:text-primary"
                                                        >
                                                            <Eye className="h-3.5 w-3.5 shrink-0" />
                                                            Lihat
                                                        </Link>
                                                        {can.create && (
                                                            <>
                                                                <Link
                                                                    href={`/services/${svc.id}/edit`}
                                                                    className="neo-raised active:neo-recessed inline-flex h-8 items-center justify-center gap-1.5 rounded-lg bg-primary px-2.5 text-xs font-medium text-primary-foreground transition-colors hover:bg-primary/90"
                                                                >
                                                                    <Pencil className="h-3.5 w-3.5 shrink-0" />
                                                                    Ubah
                                                                </Link>
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        handleDeleteClick(
                                                                            svc,
                                                                        )
                                                                    }
                                                                    className="inline-flex h-8 items-center justify-center gap-1.5 rounded-lg border border-destructive/20 bg-destructive/10 px-2.5 text-xs font-medium text-destructive transition-colors hover:bg-destructive hover:text-destructive-foreground"
                                                                >
                                                                    <Trash2 className="h-3.5 w-3.5 shrink-0" />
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
                            {services.data.map((svc) => (
                                <div
                                    key={svc.id}
                                    className="neo-raised rounded-2xl border border-border bg-card p-4 sm:p-5"
                                >
                                    <div className="flex items-start justify-between gap-3">
                                        <div className="min-w-0 flex-1">
                                            <p className="font-semibold break-words text-foreground">
                                                {svc.name}
                                            </p>
                                            {svc.description && (
                                                <p className="mt-1 line-clamp-2 text-xs break-words text-muted-foreground">
                                                    {svc.description}
                                                </p>
                                            )}
                                            <div className="mt-2.5 flex items-center gap-2">
                                                <span className="neo-sunken inline-flex items-center gap-1.5 rounded-md border border-border bg-card px-2.5 py-1 text-xs text-muted-foreground">
                                                    <Users className="h-3.5 w-3.5 shrink-0" />
                                                    {svc.staff_count ?? 0}{' '}
                                                    Pegawai
                                                </span>
                                            </div>
                                        </div>
                                        <div>
                                            {svc.is_active ? (
                                                <span className="neo-sunken inline-flex shrink-0 items-center gap-1 rounded-full border border-border bg-card px-2.5 py-0.5 text-xs font-semibold text-emerald-700">
                                                    <CheckCircle2 className="h-3 w-3 shrink-0 text-emerald-500" />
                                                    Aktif
                                                </span>
                                            ) : (
                                                <span className="neo-sunken inline-flex shrink-0 items-center gap-1 rounded-full border border-border bg-card px-2.5 py-0.5 text-xs font-semibold text-muted-foreground">
                                                    <XCircle className="h-3 w-3 shrink-0" />
                                                    Nonaktif
                                                </span>
                                            )}
                                        </div>
                                    </div>

                                    <div className="mt-4 flex gap-2">
                                        <Link
                                            href={`/services/${svc.id}`}
                                            className="neo-raised active:neo-recessed inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-3 text-xs font-medium text-muted-foreground transition-colors hover:text-primary"
                                        >
                                            <Eye className="h-3.5 w-3.5 shrink-0" />
                                            Lihat
                                        </Link>
                                        {can.create && (
                                            <>
                                                <Link
                                                    href={`/services/${svc.id}/edit`}
                                                    className="neo-raised active:neo-recessed inline-flex h-9 flex-1 items-center justify-center gap-1.5 rounded-xl bg-primary px-3 text-xs font-medium text-primary-foreground transition-colors hover:bg-primary/90"
                                                >
                                                    <Pencil className="h-3.5 w-3.5 shrink-0" />
                                                    Ubah
                                                </Link>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        handleDeleteClick(svc)
                                                    }
                                                    className="inline-flex h-9 items-center justify-center gap-1.5 rounded-xl border border-destructive/20 bg-destructive/10 px-3.5 text-xs font-medium text-destructive transition-colors hover:bg-destructive hover:text-destructive-foreground"
                                                >
                                                    <Trash2 className="h-3.5 w-3.5 shrink-0" />
                                                </button>
                                            </>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </section>

                        <div className="mt-2">
                            <Pagination
                                links={services.links}
                                from={services.from}
                                to={services.to}
                                total={services.total}
                            />
                        </div>
                    </>
                ) : (
                    /* Empty state */
                    <section className="neo-sunken flex flex-col items-center justify-center rounded-2xl border border-border bg-card px-6 py-14 text-center">
                        <div className="neo-raised mb-3.5 flex h-12 w-12 items-center justify-center rounded-full border border-border bg-card text-muted-foreground">
                            {hasFilter ? (
                                <SearchX className="h-6 w-6" />
                            ) : (
                                <Layers className="h-6 w-6" />
                            )}
                        </div>
                        <h3 className="text-base font-semibold text-foreground">
                            {hasFilter
                                ? 'Layanan Tidak Ditemukan'
                                : 'Belum Ada Data Layanan'}
                        </h3>
                        <p className="mt-1 max-w-sm text-xs text-muted-foreground">
                            {hasFilter
                                ? 'Tidak ditemukan data layanan yang cocok dengan kriteria pencarian Anda.'
                                : 'Mulai dengan menambahkan data layanan publik baru ke dalam sistem Ditdaya.'}
                        </p>
                        {hasFilter ? (
                            <button
                                type="button"
                                onClick={resetFilters}
                                className="neo-raised active:neo-recessed mt-4 inline-flex h-10 items-center justify-center rounded-xl border border-border bg-card px-5 text-xs font-medium text-muted-foreground transition-colors hover:text-primary"
                            >
                                Reset Filter
                            </button>
                        ) : (
                            can.create && (
                                <Link
                                    href="/services/create"
                                    className="neo-raised active:neo-recessed mt-4 inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-xs font-semibold text-primary-foreground transition-colors hover:bg-primary/90"
                                >
                                    <Plus className="h-4 w-4" />
                                    Tambah Layanan Baru
                                </Link>
                            )
                        )}
                    </section>
                )}
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Layanan?"
                description={`Apakah Anda yakin ingin menghapus layanan "${selectedService?.name}" (${selectedService?.code})? Data layanan ini akan dinonaktifkan/dihapus dari daftar.`}
                confirmText="Hapus Layanan"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
