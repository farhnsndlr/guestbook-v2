import { Head, Link, router } from '@inertiajs/react';
import {
    Briefcase,
    Building2,
    CalendarCheck2,
    Check,
    Eye,
    FolderPlus,
    Link2,
    Pencil,
    Plus,
    Search,
    Trash2,
    UserCheck,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Pagination } from '@/components/pagination';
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
import { useInitials } from '@/hooks/use-initials';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { cn } from '@/lib/utils';
import type {
    PaginatedData,
    Position,
    Staff,
    StaffFilters,
    StaffSummary,
} from '@/types';

type Props = {
    staff: PaginatedData<Staff>;
    positions: Position[];
    summary?: StaffSummary;
    filters: StaffFilters;
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
    };
};

export default function StaffIndex({
    staff,
    positions = [],
    summary,
    filters,
    can,
}: Props) {
    const getInitials = useInitials();

    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(
        filters.is_active || 'all',
    );
    const [positionFilter, setPositionFilter] = useState(
        filters.position_id || 'all',
    );
    const [sortBy, setSortBy] = useState(filters.sort_by || 'name');
    const [sortDirection, setSortDirection] = useState(
        filters.sort_direction || 'asc',
    );

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selectedStaff, setSelectedStaff] = useState<Staff | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    // Detail/Manage Modal
    const [detailModalOpen, setDetailModalOpen] = useState(false);
    const [activeDetailStaff, setActiveDetailStaff] = useState<Staff | null>(
        null,
    );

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

    const handleSortChange = (val: string) => {
        const [field, dir] = val.split(':');
        setSortBy(field);
        setSortDirection(dir as 'asc' | 'desc');
        applyFilters({ sort_by: field, sort_direction: dir as 'asc' | 'desc' });
    };

    const handleDeleteClick = (member: Staff) => {
        setSelectedStaff(member);
        setDeleteModalOpen(true);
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

    const openDetailModal = (member: Staff) => {
        setActiveDetailStaff(member);
        setDetailModalOpen(true);
    };

    return (
        <AdminDashboardLayout>
            <Head title="Pegawai - Manajemen Unit Kerja" />

            <div className="mx-auto flex w-full max-w-7xl min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header */}
                <section className="neo-subtle rounded-xl border border-border bg-card p-4 sm:p-5">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Pegawai
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                Kelola data pegawai, jabatan, dan unit kerja
                                yang menangani layanan.
                            </p>
                        </div>

                        {can.create && (
                            <Button
                                asChild
                                className="neo-raised h-10 w-full shrink-0 gap-1.5 px-4 text-xs font-semibold sm:w-auto sm:text-sm"
                            >
                                <Link href="/staff/create">
                                    <Plus className="size-4" />
                                    Tambah Pegawai
                                </Link>
                            </Button>
                        )}
                    </div>
                </section>

                {/* Summary Cards */}
                {summary && (
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-4">
                        <div className="neo-subtle min-w-0 rounded-xl border border-border bg-card p-4 sm:p-5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="truncate text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                    Total Pegawai
                                </span>
                                <div className="flex size-8 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                    <Users className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 truncate text-2xl font-bold text-foreground">
                                {summary.total_staff}
                            </p>
                            <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                Pegawai terdaftar
                            </p>
                        </div>

                        <div className="neo-subtle min-w-0 rounded-xl border border-border bg-card p-4 sm:p-5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="truncate text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                    Aktif
                                </span>
                                <div className="flex size-8 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600">
                                    <UserCheck className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 truncate text-2xl font-bold text-emerald-600">
                                {summary.active_staff}
                            </p>
                            <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                Status aktif bertugas
                            </p>
                        </div>

                        <div className="neo-subtle min-w-0 rounded-xl border border-border bg-card p-4 sm:p-5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="truncate text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                    Terhubung Akun
                                </span>
                                <div className="flex size-8 shrink-0 items-center justify-center rounded-xl bg-sky-500/10 text-sky-600">
                                    <Link2 className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 truncate text-2xl font-bold text-sky-600">
                                {summary.connected_accounts}
                            </p>
                            <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                Akun Google SSO terhubung
                            </p>
                        </div>

                        <div className="neo-subtle min-w-0 rounded-xl border border-border bg-card p-4 sm:p-5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="truncate text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                    Jumlah Unit Kerja
                                </span>
                                <div className="flex size-8 shrink-0 items-center justify-center rounded-xl bg-purple-500/10 text-purple-600">
                                    <Building2 className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 truncate text-2xl font-bold text-purple-600">
                                {summary.total_teams}
                            </p>
                            <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                Tim aktif tersedia
                            </p>
                        </div>
                    </div>
                )}

                {/* Filter and Search Bar */}
                <section className="neo-sunken rounded-xl bg-background p-4 sm:p-5">
                    <div className="flex flex-col gap-3 lg:flex-row lg:items-center">
                        <form
                            onSubmit={handleSearchSubmit}
                            className="relative w-full min-w-0 flex-1"
                        >
                            <Search className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                placeholder="Cari berdasarkan nama atau email..."
                                className="neo-recessed h-10 w-full rounded-lg border-0 bg-background pl-10 text-xs focus-visible:ring-primary/20 sm:text-sm"
                            />
                        </form>

                        <div className="grid w-full grid-cols-1 gap-2.5 sm:grid-cols-3 lg:flex lg:w-auto lg:items-center">
                            <Select
                                value={positionFilter}
                                onValueChange={handlePositionChange}
                            >
                                <SelectTrigger className="neo-recessed h-10 w-full rounded-lg border-0 bg-background text-xs focus-visible:ring-primary/20 sm:text-sm lg:w-44">
                                    <SelectValue placeholder="Semua Jabatan" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Semua Jabatan
                                    </SelectItem>
                                    {positions.map((pos) => (
                                        <SelectItem key={pos.id} value={pos.id}>
                                            {pos.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={statusFilter}
                                onValueChange={handleStatusChange}
                            >
                                <SelectTrigger className="neo-recessed h-10 w-full rounded-lg border-0 bg-background text-xs focus-visible:ring-primary/20 sm:text-sm lg:w-36">
                                    <SelectValue placeholder="Status" />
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

                            <Select
                                value={`${sortBy}:${sortDirection}`}
                                onValueChange={handleSortChange}
                            >
                                <SelectTrigger className="neo-recessed h-10 w-full rounded-lg border-0 bg-background text-xs focus-visible:ring-primary/20 sm:text-sm lg:w-40">
                                    <SelectValue placeholder="Urutan" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="name:asc">
                                        Nama (A-Z)
                                    </SelectItem>
                                    <SelectItem value="name:desc">
                                        Nama (Z-A)
                                    </SelectItem>
                                    <SelectItem value="email:asc">
                                        Email (A-Z)
                                    </SelectItem>
                                    <SelectItem value="created_at:desc">
                                        Terbaru
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </section>

                {/* Staff Card Grid */}
                {staff.data.length > 0 ? (
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {staff.data.map((member) => {
                            const isOAuthConnected = Boolean(member.user);
                            const isCalendarReady = Boolean(
                                member.calendar_ready,
                            );
                            const memberTeams =
                                member.teams ?? member.active_teams ?? [];
                            const hasTeams = Boolean(memberTeams.length > 0);

                            // Collect distinct service names handled by staff via active teams
                            const distinctServices = new Map<string, string>();
                            memberTeams.forEach((t) => {
                                t.services?.forEach((s) => {
                                    distinctServices.set(
                                        s.code || s.id || s.name,
                                        s.name,
                                    );
                                });
                            });
                            const servicesList = Array.from(
                                distinctServices.values(),
                            );

                            return (
                                <div
                                    key={member.id}
                                    className="neo-subtle flex min-w-0 flex-col justify-between rounded-xl border border-border bg-card p-4 transition-all duration-200 sm:p-5"
                                >
                                    <div className="min-w-0 space-y-3 sm:space-y-4">
                                        {/* Avatar & Header */}
                                        <div className="flex min-w-0 items-start justify-between gap-2.5">
                                            <div className="flex min-w-0 flex-1 items-center gap-2.5 sm:gap-3">
                                                <div className="neo-raised flex size-10 shrink-0 items-center justify-center rounded-xl bg-card text-xs font-bold text-primary sm:size-11 sm:text-sm">
                                                    {getInitials(member.name)}
                                                </div>
                                                <div className="min-w-0 flex-1">
                                                    <h3 className="truncate text-sm font-semibold text-foreground">
                                                        {member.name}
                                                    </h3>
                                                    <p className="mt-0.5 flex min-w-0 items-center gap-1 text-xs text-muted-foreground">
                                                        <Briefcase className="size-3 shrink-0" />
                                                        <span className="truncate">
                                                            {member.position
                                                                ?.name ??
                                                                'Tanpa Jabatan'}
                                                        </span>
                                                    </p>
                                                </div>
                                            </div>

                                            <Badge
                                                variant="outline"
                                                className={cn(
                                                    'shrink-0 text-[10px] font-medium',
                                                    member.is_active
                                                        ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                                        : 'border-rose-300 bg-rose-50 text-rose-800',
                                                )}
                                            >
                                                <span
                                                    className={cn(
                                                        'mr-1 size-1.5 rounded-full',
                                                        member.is_active
                                                            ? 'bg-emerald-500'
                                                            : 'bg-rose-500',
                                                    )}
                                                />
                                                {member.is_active
                                                    ? 'Aktif'
                                                    : 'Non-aktif'}
                                            </Badge>
                                        </div>

                                        {/* Account & Calendar Badges */}
                                        <div className="flex flex-wrap items-center gap-1.5 text-[11px]">
                                            {isOAuthConnected ? (
                                                <span className="inline-flex max-w-full items-center gap-1 rounded-md border border-sky-200 bg-sky-50 px-2 py-0.5 font-medium text-sky-700">
                                                    <Link2 className="size-3 shrink-0" />
                                                    <span className="truncate">
                                                        Akun terhubung
                                                    </span>
                                                </span>
                                            ) : (
                                                <span className="inline-flex max-w-full items-center gap-1 rounded-md border border-border bg-muted/60 px-2 py-0.5 font-medium text-muted-foreground">
                                                    <span className="truncate">
                                                        Belum memiliki akun
                                                    </span>
                                                </span>
                                            )}

                                            {isCalendarReady ? (
                                                <span className="inline-flex max-w-full items-center gap-1 rounded-md border border-emerald-200 bg-emerald-50 px-2 py-0.5 font-medium text-emerald-700">
                                                    <CalendarCheck2 className="size-3 shrink-0" />
                                                    <span className="truncate">
                                                        Kalender siap
                                                    </span>
                                                </span>
                                            ) : (
                                                <span className="inline-flex max-w-full items-center gap-1 rounded-md border border-amber-200 bg-amber-50 px-2 py-0.5 font-medium text-amber-700">
                                                    <span className="truncate">
                                                        Belum terhubung
                                                    </span>
                                                </span>
                                            )}
                                        </div>

                                        {/* Unit Kerja (Teams) Section */}
                                        <div className="neo-sunken min-w-0 space-y-1 rounded-xl bg-background p-2.5 text-xs sm:p-3">
                                            <span className="block text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                                                Unit Kerja
                                            </span>
                                            {hasTeams ? (
                                                <div className="mt-1 flex flex-wrap gap-1">
                                                    {memberTeams.map(
                                                        (t, idx) => (
                                                            <span
                                                                key={
                                                                    t.code ||
                                                                    t.id ||
                                                                    idx
                                                                }
                                                                className="inline-flex max-w-full items-center rounded-md bg-primary/10 px-2 py-0.5 text-[11px] font-medium text-primary"
                                                            >
                                                                <span className="truncate">
                                                                    [{t.code}]{' '}
                                                                    {t.name}
                                                                </span>
                                                            </span>
                                                        ),
                                                    )}
                                                </div>
                                            ) : (
                                                <span className="mt-1 inline-flex max-w-full items-center rounded-md border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 text-[11px] font-medium text-amber-800 dark:text-amber-300">
                                                    <span className="truncate">
                                                        Belum memiliki unit
                                                        kerja
                                                    </span>
                                                </span>
                                            )}
                                        </div>

                                        {/* Layanan Ditangani Section */}
                                        <div className="neo-sunken min-w-0 space-y-1 rounded-xl bg-background p-2.5 text-xs sm:p-3">
                                            <div className="flex items-center justify-between gap-1">
                                                <span className="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                                                    Layanan Ditangani
                                                </span>
                                                <span className="shrink-0 font-mono text-[10px] text-muted-foreground">
                                                    {servicesList.length}{' '}
                                                    layanan
                                                </span>
                                            </div>
                                            {servicesList.length > 0 ? (
                                                <div className="mt-1 flex flex-wrap gap-1">
                                                    {servicesList
                                                        .slice(0, 2)
                                                        .map((srv, idx) => (
                                                            <span
                                                                key={idx}
                                                                className="inline-flex max-w-full items-center gap-1 rounded-md border border-border bg-card/80 px-2 py-0.5 text-[11px] text-foreground shadow-2xs"
                                                            >
                                                                <Check className="size-3 shrink-0 text-emerald-600" />
                                                                <span className="max-w-[140px] truncate">
                                                                    {srv}
                                                                </span>
                                                            </span>
                                                        ))}
                                                    {servicesList.length >
                                                        2 && (
                                                        <span className="shrink-0 rounded-md bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground">
                                                            +
                                                            {servicesList.length -
                                                                2}{' '}
                                                            lainnya
                                                        </span>
                                                    )}
                                                </div>
                                            ) : (
                                                <p className="mt-0.5 text-xs text-muted-foreground italic">
                                                    Tidak ada layanan terkait
                                                </p>
                                            )}
                                        </div>
                                    </div>

                                    {/* Actions Bottom Bar */}
                                    <div className="mt-4 flex items-center justify-between gap-2 border-t border-border/60 pt-3">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="neo-raised h-8 flex-1 justify-center text-xs shadow-none"
                                            onClick={() =>
                                                openDetailModal(member)
                                            }
                                        >
                                            <Eye className="mr-1.5 size-3.5 shrink-0" />
                                            <span className="truncate">
                                                Kelola
                                            </span>
                                        </Button>

                                        {can.update && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                asChild
                                                className="neo-raised size-8 shrink-0 p-0 text-xs shadow-none"
                                            >
                                                <Link
                                                    href={`/staff/${member.id}/edit`}
                                                >
                                                    <Pencil className="size-3.5" />
                                                    <span className="sr-only">
                                                        Ubah
                                                    </span>
                                                </Link>
                                            </Button>
                                        )}

                                        {can.delete && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                className="size-8 shrink-0 p-0 text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                                                onClick={() =>
                                                    handleDeleteClick(member)
                                                }
                                            >
                                                <Trash2 className="size-3.5" />
                                                <span className="sr-only">
                                                    Hapus
                                                </span>
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                ) : (
                    <div className="neo-sunken flex flex-col items-center justify-center rounded-xl bg-background p-8 text-center sm:p-12">
                        <FolderPlus className="mb-3 size-10 text-muted-foreground/60" />
                        <h3 className="font-semibold text-foreground">
                            Belum ada data pegawai.
                        </h3>
                        <p className="mt-1 max-w-sm text-sm text-muted-foreground">
                            Pegawai yang didaftarkan akan dapat ditugaskan ke
                            unit kerja untuk melayani kunjungan.
                        </p>
                        {can.create && (
                            <Button
                                asChild
                                className="neo-raised mt-4 gap-2 text-xs font-semibold sm:text-sm"
                            >
                                <Link href="/staff/create">
                                    <Plus className="size-4" />
                                    Tambah Pegawai
                                </Link>
                            </Button>
                        )}
                    </div>
                )}

                {/* Pagination */}
                {staff.total > staff.per_page && (
                    <div className="mt-2">
                        <Pagination
                            links={staff.links}
                            from={staff.from}
                            to={staff.to}
                            total={staff.total}
                        />
                    </div>
                )}
            </div>

            {/* Staff Detail / Kelola Modal */}
            <Dialog open={detailModalOpen} onOpenChange={setDetailModalOpen}>
                <DialogContent className="max-h-[90vh] w-[calc(100%-2rem)] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="break-words">
                            {activeDetailStaff?.name}
                        </DialogTitle>
                        <DialogDescription>
                            Unit kerja menentukan layanan yang dapat ditangani
                            pegawai.
                        </DialogDescription>
                    </DialogHeader>

                    {activeDetailStaff && (
                        <div className="space-y-4 py-2">
                            {/* Staff Identity Block */}
                            <div className="space-y-2 rounded-xl border border-border bg-muted/30 p-3 text-xs">
                                <div className="flex flex-col gap-0.5 sm:flex-row sm:items-center sm:justify-between sm:gap-2">
                                    <span className="shrink-0 text-muted-foreground">
                                        Jabatan:
                                    </span>
                                    <span className="font-semibold text-foreground sm:text-right">
                                        {activeDetailStaff.position?.name ??
                                            'Belum ditentukan'}
                                    </span>
                                </div>
                                <div className="flex flex-col gap-0.5 sm:flex-row sm:items-center sm:justify-between sm:gap-2">
                                    <span className="shrink-0 text-muted-foreground">
                                        Email:
                                    </span>
                                    <span className="font-medium break-all text-foreground sm:text-right">
                                        {activeDetailStaff.email}
                                    </span>
                                </div>
                                {activeDetailStaff.phone && (
                                    <div className="flex flex-col gap-0.5 sm:flex-row sm:items-center sm:justify-between sm:gap-2">
                                        <span className="shrink-0 text-muted-foreground">
                                            Telepon:
                                        </span>
                                        <span className="font-medium text-foreground sm:text-right">
                                            {activeDetailStaff.phone}
                                        </span>
                                    </div>
                                )}
                                <div className="flex items-center justify-between gap-2">
                                    <span className="shrink-0 text-muted-foreground">
                                        Status Operasional:
                                    </span>
                                    <Badge
                                        variant="outline"
                                        className={cn(
                                            'shrink-0 text-[10px]',
                                            activeDetailStaff.is_active
                                                ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                                : 'border-rose-300 bg-rose-50 text-rose-800',
                                        )}
                                    >
                                        {activeDetailStaff.is_active
                                            ? 'Aktif'
                                            : 'Non-aktif'}
                                    </Badge>
                                </div>
                                <div className="flex flex-col gap-0.5 sm:flex-row sm:items-center sm:justify-between sm:gap-2">
                                    <span className="shrink-0 text-muted-foreground">
                                        Akun Sistem:
                                    </span>
                                    {activeDetailStaff.user ? (
                                        <span className="inline-flex min-w-0 items-center gap-1 font-medium break-all text-sky-700 sm:text-right">
                                            <Link2 className="size-3.5 shrink-0" />
                                            <span>
                                                Google OAuth connected (
                                                {activeDetailStaff.user.email})
                                            </span>
                                        </span>
                                    ) : (
                                        <span className="text-muted-foreground">
                                            Belum memiliki akun
                                        </span>
                                    )}
                                </div>
                                <div className="flex items-center justify-between gap-2">
                                    <span className="shrink-0 text-muted-foreground">
                                        Integrasi Google Calendar:
                                    </span>
                                    {activeDetailStaff.calendar_ready ? (
                                        <Badge
                                            variant="outline"
                                            className="shrink-0 border-emerald-300 bg-emerald-50 text-[10px] text-emerald-800"
                                        >
                                            <CalendarCheck2 className="mr-1 size-3" />
                                            Kalender siap
                                        </Badge>
                                    ) : (
                                        <Badge
                                            variant="outline"
                                            className="shrink-0 border-amber-300 bg-amber-50 text-[10px] text-amber-800"
                                        >
                                            Belum terhubung
                                        </Badge>
                                    )}
                                </div>
                            </div>

                            {/* Unit Kerja (Teams) List */}
                            {(() => {
                                const detailTeams =
                                    activeDetailStaff.teams ??
                                    activeDetailStaff.active_teams ??
                                    [];

                                return (
                                    <>
                                        <div className="space-y-2">
                                            <span className="text-xs font-semibold text-foreground">
                                                Unit Kerja ({detailTeams.length}
                                                )
                                            </span>
                                            {detailTeams.length > 0 ? (
                                                <div className="space-y-1.5">
                                                    {detailTeams.map(
                                                        (team, idx) => (
                                                            <div
                                                                key={
                                                                    team.code ||
                                                                    team.id ||
                                                                    idx
                                                                }
                                                                className="flex min-w-0 items-center justify-between gap-2 rounded-lg border border-border bg-card/50 p-2.5 text-xs"
                                                            >
                                                                <div className="min-w-0 flex-1">
                                                                    <p className="truncate font-semibold text-foreground">
                                                                        [
                                                                        {
                                                                            team.code
                                                                        }
                                                                        ]{' '}
                                                                        {
                                                                            team.name
                                                                        }
                                                                    </p>
                                                                    <p className="text-[11px] text-muted-foreground">
                                                                        {team
                                                                            .services
                                                                            ?.length ??
                                                                            0}{' '}
                                                                        layanan
                                                                        terikat
                                                                    </p>
                                                                </div>
                                                                <Badge
                                                                    variant="outline"
                                                                    className="shrink-0 border-primary/30 text-[10px] text-primary"
                                                                >
                                                                    Anggota
                                                                    Aktif
                                                                </Badge>
                                                            </div>
                                                        ),
                                                    )}
                                                </div>
                                            ) : (
                                                <div className="rounded-xl border border-dashed border-amber-300 bg-amber-50/50 p-3 text-center">
                                                    <p className="text-xs text-amber-800">
                                                        Pegawai belum terdaftar
                                                        di unit kerja mana pun.
                                                    </p>
                                                </div>
                                            )}
                                        </div>

                                        {/* Layanan Ditangani List */}
                                        <div className="space-y-2">
                                            <span className="text-xs font-semibold text-foreground">
                                                Layanan Ditangani (via Unit
                                                Kerja)
                                            </span>
                                            {(() => {
                                                const allServices = new Map<
                                                    string,
                                                    {
                                                        code: string;
                                                        name: string;
                                                    }
                                                >();
                                                detailTeams.forEach((t) => {
                                                    t.services?.forEach((s) => {
                                                        allServices.set(
                                                            s.code ||
                                                                s.id ||
                                                                s.name,
                                                            {
                                                                code: s.code,
                                                                name: s.name,
                                                            },
                                                        );
                                                    });
                                                });
                                                const list = Array.from(
                                                    allServices.values(),
                                                );

                                                if (list.length === 0) {
                                                    return (
                                                        <p className="rounded-lg border border-border bg-card/30 p-2.5 text-xs text-muted-foreground">
                                                            Tidak ada layanan
                                                            yang dapat ditangani
                                                            saat ini.
                                                        </p>
                                                    );
                                                }

                                                return (
                                                    <div className="max-h-40 space-y-1 overflow-y-auto rounded-xl border border-border bg-card/50 p-2">
                                                        {list.map(
                                                            (srv, idx) => (
                                                                <div
                                                                    key={idx}
                                                                    className="flex min-w-0 items-center justify-between gap-2 rounded-lg px-2.5 py-1.5 text-xs hover:bg-muted/30"
                                                                >
                                                                    <span className="truncate font-medium text-foreground">
                                                                        ✓{' '}
                                                                        {
                                                                            srv.name
                                                                        }
                                                                    </span>
                                                                    <span className="shrink-0 font-mono text-[10px] text-muted-foreground">
                                                                        {
                                                                            srv.code
                                                                        }
                                                                    </span>
                                                                </div>
                                                            ),
                                                        )}
                                                    </div>
                                                );
                                            })()}
                                        </div>
                                    </>
                                );
                            })()}
                        </div>
                    )}

                    <DialogFooter className="flex-col-reverse gap-2 sm:flex-row sm:justify-end sm:gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            className="w-full sm:w-auto"
                            onClick={() => setDetailModalOpen(false)}
                        >
                            Tutup
                        </Button>
                        {can.update && activeDetailStaff && (
                            <Button
                                asChild
                                size="sm"
                                className="w-full sm:w-auto"
                            >
                                <Link
                                    href={`/staff/${activeDetailStaff.id}/edit`}
                                >
                                    <Pencil className="mr-1.5 size-3.5" />
                                    Ubah Profil Pegawai
                                </Link>
                            </Button>
                        )}
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            {/* Delete Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Pegawai"
                description={`Apakah Anda yakin ingin menghapus data pegawai "${selectedStaff?.name}"? Tindakan ini tidak dapat dibatalkan.`}
                confirmText="Hapus Pegawai"
                cancelText="Batal"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
