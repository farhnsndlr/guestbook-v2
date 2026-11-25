import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    Building2,
    CheckCircle2,
    Clock,
    Eye,
    FolderPlus,
    Hash,
    Layers,
    Pencil,
    Plus,
    Search,
    Shield,
    Trash2,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Pagination } from '@/components/pagination';
import {
    ServiceInfoField,
    ServiceStaffChips,
    ServiceStatusBadge,
    ServiceWorkflowBadge,
} from '@/components/service-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type {
    PaginatedData,
    Service,
    ServiceFilters,
    ServiceSummary,
} from '@/types';

type Props = {
    services: PaginatedData<Service>;
    summary?: ServiceSummary;
    filters: ServiceFilters;
    can: {
        create: boolean;
    };
};

export default function ServiceIndex({
    services,
    summary,
    filters,
    can,
}: Props) {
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

    // Detail/Manage Modal
    const [detailModalOpen, setDetailModalOpen] = useState(false);
    const [activeDetailService, setActiveDetailService] =
        useState<Service | null>(null);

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

    const handleSortChange = (val: string) => {
        const [field, dir] = val.split(':');
        setSortBy(field);
        setSortDirection(dir as 'asc' | 'desc');
        applyFilters({ sort_by: field, sort_direction: dir as 'asc' | 'desc' });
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
            preserveScroll: true,
            onSuccess: () => {
                setDeleteModalOpen(false);
                setSelectedService(null);
                toast.success('Layanan berhasil dihapus.');
            },
            onError: () => toast.error('Gagal menghapus layanan.'),
            onFinish: () => setIsDeleting(false),
        });
    };

    const openDetailModal = (service: Service) => {
        setActiveDetailService(service);
        setDetailModalOpen(true);
    };

    return (
        <AdminDashboardLayout>
            <Head title="Layanan - Manajemen Layanan Ditdaya" />

            <div className="mx-auto flex w-full max-w-7xl min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 lg:p-8">
                {/* Header */}
                <header className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-3">
                            <div className="neo-raised rounded-xl p-3 text-primary">
                                <Layers className="size-6" />
                            </div>
                            <div>
                                <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                    Layanan
                                </h1>
                                <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                    Kelola layanan Ditdaya, unit penanggung
                                    jawab, dan konfigurasi operasional.
                                </p>
                            </div>
                        </div>

                        {can.create && (
                            <Button
                                asChild
                                className="neo-raised inline-flex h-10 w-full shrink-0 items-center justify-center gap-1.5 px-4 text-xs font-semibold sm:w-auto sm:text-sm"
                            >
                                <Link href="/services/create">
                                    <Plus className="size-4" />
                                    Tambah Layanan
                                </Link>
                            </Button>
                        )}
                    </div>
                </header>

                {/* Summary Cards */}
                {summary && (
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.45),-4px_-4px_10px_rgb(255_255_255/0.7)]">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                    Total Layanan
                                </span>
                                <div className="flex size-8 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                    <Layers className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 text-2xl font-bold text-foreground">
                                {summary.total_services}
                            </p>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                Master jenis layanan
                            </p>
                        </div>

                        <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.45),-4px_-4px_10px_rgb(255_255_255/0.7)]">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                    Layanan Aktif
                                </span>
                                <div className="flex size-8 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600">
                                    <CheckCircle2 className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 text-2xl font-bold text-emerald-600">
                                {summary.active_services}
                            </p>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                Dapat dipilih publik
                            </p>
                        </div>

                        <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.45),-4px_-4px_10px_rgb(255_255_255/0.7)]">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                    Layanan Terkelola
                                </span>
                                <div className="flex size-8 items-center justify-center rounded-xl bg-sky-500/10 text-sky-600">
                                    <Shield className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 text-2xl font-bold text-sky-600">
                                {summary.services_with_owner}
                            </p>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                Memiliki unit penanggung jawab
                            </p>
                        </div>

                        <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.45),-4px_-4px_10px_rgb(255_255_255/0.7)]">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                    Total Unit Pengelola
                                </span>
                                <div className="flex size-8 items-center justify-center rounded-xl bg-purple-500/10 text-purple-600">
                                    <Building2 className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 text-2xl font-bold text-purple-600">
                                {summary.total_owner_teams}
                            </p>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                Unit kerja menangani layanan
                            </p>
                        </div>
                    </div>
                )}

                {/* Filter and Search Bar */}
                <div className="flex flex-col gap-3 rounded-2xl bg-card p-4 shadow-[inset_2px_2px_5px_rgb(190_199_210/0.45),inset_-2px_-2px_5px_rgb(255_255_255/0.7)] lg:flex-row lg:items-center">
                    <form
                        onSubmit={handleSearchSubmit}
                        className="flex min-w-0 flex-1 items-center gap-2"
                    >
                        <div className="relative min-w-0 flex-1">
                            <Search
                                className="pointer-events-none absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <Input
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                aria-label="Cari nama, kode layanan, atau deskripsi"
                                placeholder="Cari nama, kode layanan, atau deskripsi..."
                                className="h-10 w-full pl-10 text-sm"
                            />
                        </div>
                        <Button
                            type="submit"
                            variant="secondary"
                            className="h-10 shrink-0 rounded-xl px-4 text-xs font-semibold sm:text-sm"
                        >
                            Cari
                        </Button>
                    </form>

                    <div className="grid w-full grid-cols-1 gap-2 sm:grid-cols-2 lg:flex lg:w-auto lg:shrink-0 lg:items-center">
                        <Select
                            value={statusFilter}
                            onValueChange={handleStatusChange}
                        >
                            <SelectTrigger
                                aria-label="Filter status layanan"
                                className="h-10 w-full text-xs sm:text-sm lg:w-[155px]"
                            >
                                <SelectValue placeholder="Status" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Semua Status
                                </SelectItem>
                                <SelectItem value="1">Aktif</SelectItem>
                                <SelectItem value="0">Tidak Aktif</SelectItem>
                            </SelectContent>
                        </Select>

                        <Select
                            value={`${sortBy}:${sortDirection}`}
                            onValueChange={handleSortChange}
                        >
                            <SelectTrigger
                                aria-label="Urutkan layanan"
                                className="h-10 w-full text-xs sm:text-sm lg:w-[180px]"
                            >
                                <SelectValue placeholder="Urutan" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="name:asc">
                                    Nama (A-Z)
                                </SelectItem>
                                <SelectItem value="name:desc">
                                    Nama (Z-A)
                                </SelectItem>
                                <SelectItem value="code:asc">
                                    Kode (A-Z)
                                </SelectItem>
                                <SelectItem value="created_at:desc">
                                    Terbaru
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                {/* Service Card Grid */}
                {services.data.length > 0 ? (
                    <div className="grid grid-cols-1 gap-5 min-[900px]:grid-cols-2 xl:grid-cols-3">
                        {services.data.map((service) => {
                            const isLeadership = Boolean(
                                service.is_leadership ||
                                service.workflow_type ===
                                    'leadership_correspondence',
                            );
                            const hasOwner = Boolean(service.owner_team);
                            const supportingTeams =
                                service.supporting_teams ??
                                (service.owner_team
                                    ? [
                                          {
                                              id: service.owner_team.id,
                                              code: service.owner_team.code,
                                              name: service.owner_team.name,
                                          },
                                      ]
                                    : []);

                            return (
                                <article
                                    key={service.id}
                                    className="flex min-w-0 flex-col justify-between rounded-2xl border border-white/60 bg-card p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)] transition-all duration-200"
                                >
                                    <div className="min-w-0 space-y-4">
                                        {/* 1–4. Header: Nama Layanan, Kode, Status */}
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0 flex-1">
                                                <h3 className="text-base leading-snug font-bold break-words text-foreground sm:text-lg">
                                                    {service.name}
                                                </h3>
                                                <p className="mt-1 font-mono text-xs tracking-wider break-all text-muted-foreground uppercase">
                                                    {service.code}
                                                </p>
                                            </div>

                                            <ServiceStatusBadge
                                                isActive={service.is_active}
                                            />
                                        </div>

                                        {/* 3. Deskripsi */}
                                        {service.description && (
                                            <p className="line-clamp-2 text-sm leading-relaxed break-words text-muted-foreground">
                                                {service.description}
                                            </p>
                                        )}

                                        {/* 5. Metadata: Workflow, Prefix, Estimasi Waktu */}
                                        <div className="flex flex-wrap items-center gap-2 rounded-xl border border-border/50 bg-white/45 p-3 text-xs">
                                            <ServiceWorkflowBadge
                                                isLeadership={isLeadership}
                                            />

                                            {service.queue_prefix ? (
                                                <span className="inline-flex items-center gap-1 rounded-lg border border-border/60 bg-white/80 px-2.5 py-1 font-mono font-medium text-foreground shadow-2xs">
                                                    <Hash
                                                        className="size-3.5 text-muted-foreground"
                                                        aria-hidden="true"
                                                    />
                                                    Prefix:{' '}
                                                    {service.queue_prefix}
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center gap-1 rounded-lg border border-border/50 bg-muted/70 px-2.5 py-1 font-mono text-muted-foreground">
                                                    Tanpa Prefix
                                                </span>
                                            )}

                                            <span className="inline-flex items-center gap-1 rounded-lg border border-border/60 bg-white/80 px-2.5 py-1 font-medium text-muted-foreground shadow-2xs">
                                                <Clock
                                                    className="size-3.5"
                                                    aria-hidden="true"
                                                />
                                                {service.default_duration_minutes
                                                    ? `${service.default_duration_minutes} menit`
                                                    : '30 menit (Standar)'}
                                            </span>
                                        </div>

                                        {/* 6. Ownership & Handler Teams Section */}
                                        <div className="space-y-3 rounded-xl border border-white/50 bg-white/45 p-3.5 shadow-inner">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span className="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                                                    Unit Penanggung Jawab
                                                </span>
                                                {hasOwner ? (
                                                    <span className="rounded-full border border-emerald-200 bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-800">
                                                        Tersedia
                                                    </span>
                                                ) : (
                                                    <span className="rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-[11px] font-medium text-amber-800">
                                                        Belum diatur
                                                    </span>
                                                )}
                                            </div>

                                            {hasOwner && service.owner_team ? (
                                                <div className="space-y-3">
                                                    <div className="min-w-0">
                                                        <p className="text-sm leading-snug font-semibold break-words text-foreground">
                                                            {
                                                                service
                                                                    .owner_team
                                                                    .name
                                                            }
                                                            <span className="ml-1.5 font-mono text-xs font-medium text-muted-foreground">
                                                                (
                                                                {
                                                                    service
                                                                        .owner_team
                                                                        .code
                                                                }
                                                                )
                                                            </span>
                                                        </p>
                                                    </div>

                                                    <ServiceInfoField
                                                        label={`Pegawai Penanggung Jawab (${service.owner_team.staff_count})`}
                                                    >
                                                        <ServiceStaffChips
                                                            staff={
                                                                service
                                                                    .owner_team
                                                                    .staff
                                                            }
                                                            limit={2}
                                                        />
                                                    </ServiceInfoField>
                                                </div>
                                            ) : (
                                                <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                                                    <span>
                                                        Belum memiliki unit
                                                        pengelola
                                                    </span>
                                                    <Link
                                                        href={`/service-ownership?search=${service.code}`}
                                                        className="inline-flex items-center gap-1 font-semibold text-primary hover:underline"
                                                    >
                                                        Konfigurasi
                                                        <ArrowRight
                                                            className="size-3.5"
                                                            aria-hidden="true"
                                                        />
                                                    </Link>
                                                </div>
                                            )}

                                            <div className="border-t border-border/40 pt-2.5">
                                                <ServiceInfoField
                                                    label={`Tim Pengampu (${supportingTeams.length})`}
                                                >
                                                    {supportingTeams.length >
                                                    0 ? (
                                                        <div className="flex flex-wrap gap-1.5">
                                                            {supportingTeams.map(
                                                                (team) => {
                                                                    const isOwner =
                                                                        service
                                                                            .owner_team
                                                                            ?.id ===
                                                                        team.id;

                                                                    return (
                                                                        <span
                                                                            key={
                                                                                team.id
                                                                            }
                                                                            className={`inline-flex max-w-full min-w-0 flex-wrap items-center gap-1 rounded-lg border px-2 py-1 text-xs leading-snug whitespace-normal ${
                                                                                isOwner
                                                                                    ? 'border-primary/30 bg-primary/10 font-semibold text-primary'
                                                                                    : 'border-border/60 bg-white/80 font-medium text-foreground'
                                                                            }`}
                                                                        >
                                                                            <span className="break-words">
                                                                                {
                                                                                    team.name
                                                                                }
                                                                            </span>
                                                                            <span className="font-mono text-[11px] text-muted-foreground">
                                                                                (
                                                                                {
                                                                                    team.code
                                                                                }

                                                                                )
                                                                            </span>
                                                                        </span>
                                                                    );
                                                                },
                                                            )}
                                                        </div>
                                                    ) : (
                                                        <p className="text-xs text-muted-foreground italic">
                                                            Belum ada tim
                                                            pengampu aktif
                                                        </p>
                                                    )}
                                                </ServiceInfoField>
                                            </div>
                                        </div>
                                    </div>

                                    {/* Actions Bottom Bar */}
                                    <div className="mt-4 flex flex-wrap items-center gap-2 border-t border-border/50 pt-4">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                            className="h-9 min-w-[140px] flex-1 justify-center gap-1.5 rounded-xl px-3 text-xs font-semibold shadow-sm"
                                        >
                                            <Link
                                                href={`/service-ownership?search=${service.code}`}
                                            >
                                                <Users
                                                    className="size-4 shrink-0 text-primary"
                                                    aria-hidden="true"
                                                />
                                                <span>Penanggung Jawab</span>
                                            </Link>
                                        </Button>

                                        <div className="flex shrink-0 items-center gap-1.5">
                                            <Tooltip>
                                                <TooltipTrigger asChild>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="icon"
                                                        className="size-9 rounded-xl shadow-sm"
                                                        aria-label={`Detail layanan ${service.name}`}
                                                        onClick={() =>
                                                            openDetailModal(
                                                                service,
                                                            )
                                                        }
                                                    >
                                                        <Eye
                                                            className="size-4"
                                                            aria-hidden="true"
                                                        />
                                                    </Button>
                                                </TooltipTrigger>
                                                <TooltipContent>
                                                    Detail Layanan
                                                </TooltipContent>
                                            </Tooltip>

                                            <Tooltip>
                                                <TooltipTrigger asChild>
                                                    <Button
                                                        variant="outline"
                                                        size="icon"
                                                        asChild
                                                        className="size-9 rounded-xl shadow-sm"
                                                    >
                                                        <Link
                                                            href={`/services/${service.id}/edit`}
                                                            aria-label={`Edit layanan ${service.name}`}
                                                        >
                                                            <Pencil
                                                                className="size-4"
                                                                aria-hidden="true"
                                                            />
                                                        </Link>
                                                    </Button>
                                                </TooltipTrigger>
                                                <TooltipContent>
                                                    Edit Layanan
                                                </TooltipContent>
                                            </Tooltip>

                                            <Tooltip>
                                                <TooltipTrigger asChild>
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="icon"
                                                        className="size-9 rounded-xl border-rose-200/80 text-rose-600 shadow-sm hover:bg-rose-50 hover:text-rose-700"
                                                        aria-label={`Hapus layanan ${service.name}`}
                                                        onClick={() =>
                                                            handleDeleteClick(
                                                                service,
                                                            )
                                                        }
                                                    >
                                                        <Trash2
                                                            className="size-4"
                                                            aria-hidden="true"
                                                        />
                                                    </Button>
                                                </TooltipTrigger>
                                                <TooltipContent>
                                                    Hapus Layanan
                                                </TooltipContent>
                                            </Tooltip>
                                        </div>
                                    </div>
                                </article>
                            );
                        })}
                    </div>
                ) : (
                    <div className="flex flex-col items-center justify-center rounded-2xl bg-[#f0f2f5] p-12 text-center shadow-[inset_2px_2px_5px_rgb(190_199_210/0.45),inset_-2px_-2px_5px_rgb(255_255_255/0.7)]">
                        <FolderPlus className="mb-3 h-10 w-10 text-muted-foreground/60" />
                        <h3 className="font-semibold text-foreground">
                            Tidak ada layanan ditemukan
                        </h3>
                        <p className="mt-1 max-w-sm text-sm text-muted-foreground">
                            Coba sesuaikan kata kunci atau filter status
                            pencarian Anda.
                        </p>
                        {can.create && (
                            <Button asChild className="mt-4 gap-2 shadow-sm">
                                <Link href="/services/create">
                                    <Plus className="h-4 w-4" />
                                    Tambah Layanan
                                </Link>
                            </Button>
                        )}
                    </div>
                )}

                {/* Pagination */}
                {services.total > services.per_page && (
                    <div className="mt-6">
                        <Pagination
                            links={services.links}
                            from={services.from}
                            to={services.to}
                            total={services.total}
                        />
                    </div>
                )}
            </div>

            {/* Service Detail / Kelola Modal */}
            <Dialog open={detailModalOpen} onOpenChange={setDetailModalOpen}>
                <DialogContent className="max-h-[90vh] w-[calc(100%-2rem)] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{activeDetailService?.name}</DialogTitle>
                        <DialogDescription>
                            Konfigurasi operasional dan penanggung jawab layanan
                            Ditdaya.
                        </DialogDescription>
                    </DialogHeader>

                    {activeDetailService && (
                        <div className="space-y-4 py-2">
                            <div className="space-y-2 rounded-xl border bg-muted/30 p-3 text-xs">
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">
                                        Kode Layanan:
                                    </span>
                                    <span className="font-mono font-semibold text-foreground">
                                        {activeDetailService.code}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">
                                        Prefix Tiket Antrean:
                                    </span>
                                    <span className="font-mono font-semibold text-foreground">
                                        {activeDetailService.queue_prefix ??
                                            '—'}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">
                                        Tipe Alur Kerja (Workflow):
                                    </span>
                                    <Badge
                                        variant="outline"
                                        className="text-[10px]"
                                    >
                                        {activeDetailService.is_leadership ||
                                        activeDetailService.workflow_type ===
                                            'leadership_correspondence'
                                            ? 'Leadership Correspondence'
                                            : 'General'}
                                    </Badge>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">
                                        Durasi Rencana Janji Temu:
                                    </span>
                                    <span className="font-medium text-foreground">
                                        {activeDetailService.default_duration_minutes
                                            ? `${activeDetailService.default_duration_minutes} menit`
                                            : 'Standar (30 menit)'}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">
                                        Status Operasional:
                                    </span>
                                    <Badge
                                        variant="outline"
                                        className={
                                            activeDetailService.is_active
                                                ? 'border-emerald-300 bg-emerald-50 text-[10px] text-emerald-800'
                                                : 'border-rose-300 bg-rose-50 text-[10px] text-rose-800'
                                        }
                                    >
                                        {activeDetailService.is_active
                                            ? 'Aktif'
                                            : 'Non-aktif'}
                                    </Badge>
                                </div>
                            </div>

                            {activeDetailService.description && (
                                <div className="space-y-1">
                                    <p className="text-xs font-semibold text-muted-foreground">
                                        Deskripsi:
                                    </p>
                                    <p className="rounded-lg border bg-white/40 p-2.5 text-xs text-foreground">
                                        {activeDetailService.description}
                                    </p>
                                </div>
                            )}

                            {/* Owner Team Block */}
                            <div className="space-y-2">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-semibold text-foreground">
                                        Unit Penanggung Jawab
                                    </span>
                                    <Button
                                        variant="ghost"
                                        size="sm"
                                        asChild
                                        className="h-6 px-2 text-xs text-primary hover:bg-primary/10"
                                    >
                                        <Link
                                            href={`/service-ownership?search=${activeDetailService.code}`}
                                        >
                                            Kelola Penanggung Jawab
                                            <ArrowRight className="ml-1 size-3" />
                                        </Link>
                                    </Button>
                                </div>

                                {activeDetailService.owner_team ? (
                                    <div className="space-y-2 rounded-xl border bg-white/50 p-3">
                                        <div className="flex items-center justify-between text-xs">
                                            <span className="font-semibold text-foreground">
                                                [
                                                {
                                                    activeDetailService
                                                        .owner_team.code
                                                }
                                                ]{' '}
                                                {
                                                    activeDetailService
                                                        .owner_team.name
                                                }
                                            </span>
                                            <Badge
                                                variant="outline"
                                                className="border-emerald-300 bg-emerald-50 text-[10px] text-emerald-800"
                                            >
                                                Unit Utama
                                            </Badge>
                                        </div>

                                        <p className="text-[11px] text-muted-foreground">
                                            Pegawai yang ditugaskan sebagai PIC
                                            layanan:
                                        </p>

                                        {activeDetailService.owner_team.staff &&
                                        activeDetailService.owner_team.staff
                                            .length > 0 ? (
                                            <div className="max-h-36 space-y-1 overflow-y-auto">
                                                {activeDetailService.owner_team.staff.map(
                                                    (st) => (
                                                        <div
                                                            key={st.id}
                                                            className="flex items-center justify-between rounded-lg bg-muted/30 px-2.5 py-1.5 text-xs"
                                                        >
                                                            <span className="font-medium text-foreground">
                                                                ✓ {st.name}
                                                            </span>
                                                            <span className="text-[11px] text-muted-foreground">
                                                                {st.email}
                                                            </span>
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        ) : (
                                            <p className="text-xs text-amber-700 italic">
                                                Unit kerja ini belum memiliki
                                                anggota aktif.
                                            </p>
                                        )}
                                    </div>
                                ) : (
                                    <div className="space-y-2 rounded-xl border border-dashed border-amber-300 bg-amber-50/50 p-4 text-center">
                                        <p className="text-xs font-medium text-amber-800">
                                            Layanan ini belum memiliki unit
                                            kerja penanggung jawab.
                                        </p>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            asChild
                                            className="h-7 text-xs"
                                        >
                                            <Link
                                                href={`/service-ownership?search=${activeDetailService.code}`}
                                            >
                                                Tetapkan Penanggung Jawab
                                            </Link>
                                        </Button>
                                    </div>
                                )}
                            </div>
                        </div>
                    )}

                    <DialogFooter className="gap-2 sm:gap-0">
                        {activeDetailService && (
                            <Button asChild size="sm">
                                <Link
                                    href={`/services/${activeDetailService.id}/edit`}
                                >
                                    <Pencil className="mr-1.5 h-3.5 w-3.5" />
                                    Ubah Konfigurasi Layanan
                                </Link>
                            </Button>
                        )}
                        <Button
                            variant="outline"
                            size="sm"
                            onClick={() => setDetailModalOpen(false)}
                        >
                            Tutup
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Delete Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Layanan"
                description={`Apakah Anda yakin ingin menghapus layanan "${selectedService?.name}"? Tindakan ini dapat memengaruhi penjadwalan antrean yang sedang aktif.`}
                confirmText="Hapus Layanan"
                cancelText="Batal"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
