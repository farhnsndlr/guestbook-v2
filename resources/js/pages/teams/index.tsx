import { Head, Link, router } from '@inertiajs/react';
import {
    AlertCircle,
    Check,
    CheckCircle2,
    Eye,
    FolderPlus,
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
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { cn } from '@/lib/utils';
import type { PaginatedData, Team, TeamFilters } from '@/types';

type MemberItem = {
    id: string;
    name: string;
    email: string;
};

type TeamWithMembers = Team & {
    members?: MemberItem[];
};

type Props = {
    teams: PaginatedData<TeamWithMembers>;
    summary?: {
        total_teams: number;
        active_teams: number;
        total_members: number;
    };
    filters: TeamFilters;
    can: {
        create: boolean;
        update: boolean;
    };
};

export default function TeamIndex({ teams, summary, filters, can }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(
        filters.is_active || 'all',
    );
    const [sortBy, setSortBy] = useState(filters.sort_by || 'name');
    const [sortDirection, setSortDirection] = useState(
        filters.sort_direction || 'asc',
    );

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selectedTeam, setSelectedTeam] = useState<TeamWithMembers | null>(
        null,
    );
    const [isDeleting, setIsDeleting] = useState(false);

    // Detail/Manage Modal
    const [detailModalOpen, setDetailModalOpen] = useState(false);
    const [activeDetailTeam, setActiveDetailTeam] =
        useState<TeamWithMembers | null>(null);

    const applyFilters = (newOverrides: Partial<TeamFilters> = {}) => {
        const currentParams = {
            search: search || undefined,
            is_active: statusFilter !== 'all' ? statusFilter : undefined,
            sort_by: sortBy,
            sort_direction: sortDirection,
            ...newOverrides,
        };

        router.get('/teams', currentParams, {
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

    const handleDeleteClick = (team: TeamWithMembers) => {
        setSelectedTeam(team);
        setDeleteModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!selectedTeam) {
            return;
        }

        setIsDeleting(true);
        router.delete(`/teams/${selectedTeam.id}`, {
            onSuccess: () => {
                setDeleteModalOpen(false);
                setSelectedTeam(null);
                toast.success('Tim berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus tim.');
            },
            onFinish: () => {
                setIsDeleting(false);
            },
        });
    };

    const openDetailModal = (team: TeamWithMembers) => {
        setActiveDetailTeam(team);
        setDetailModalOpen(true);
    };

    return (
        <AdminDashboardLayout>
            <Head title="Tim Kerja - Manajemen Unit Kerja" />

            <div className="mx-auto flex w-full max-w-7xl min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header */}
                <section className="neo-subtle rounded-xl border border-border bg-card p-4 sm:p-5">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Tim Kerja
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                Kelola unit kerja dan anggota yang bertanggung
                                jawab terhadap layanan.
                            </p>
                        </div>

                        {can.create && (
                            <Button
                                asChild
                                className="neo-raised h-10 w-full shrink-0 gap-1.5 px-4 text-xs font-semibold sm:w-auto sm:text-sm"
                            >
                                <Link href="/teams/create">
                                    <Plus className="size-4" />
                                    Tambah Tim
                                </Link>
                            </Button>
                        )}
                    </div>
                </section>

                {/* Summary Cards */}
                {summary && (
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 lg:grid-cols-3">
                        <div className="neo-subtle min-w-0 rounded-xl border border-border bg-card p-4 sm:p-5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="truncate text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                    Total Tim
                                </span>
                                <div className="flex size-8 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                    <Users className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 truncate text-2xl font-bold text-foreground">
                                {summary.total_teams}
                            </p>
                            <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                Unit kerja terdaftar
                            </p>
                        </div>

                        <div className="neo-subtle min-w-0 rounded-xl border border-border bg-card p-4 sm:p-5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="truncate text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                    Tim Aktif
                                </span>
                                <div className="flex size-8 shrink-0 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600">
                                    <CheckCircle2 className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 truncate text-2xl font-bold text-emerald-600">
                                {summary.active_teams}
                            </p>
                            <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                Operasional & aktif
                            </p>
                        </div>

                        <div className="neo-subtle min-w-0 rounded-xl border border-border bg-card p-4 sm:col-span-2 sm:p-5 lg:col-span-1">
                            <div className="flex items-center justify-between gap-2">
                                <span className="truncate text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                    Total Anggota
                                </span>
                                <div className="flex size-8 shrink-0 items-center justify-center rounded-xl bg-sky-500/10 text-sky-600">
                                    <UserCheck className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 truncate text-2xl font-bold text-sky-600">
                                {summary.total_members}
                            </p>
                            <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                Pegawai aktif terpetakan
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
                                placeholder="Cari nama atau kode tim..."
                                className="neo-recessed h-10 w-full rounded-lg border-0 bg-background pl-10 text-xs focus-visible:ring-primary/20 sm:text-sm"
                            />
                        </form>

                        <div className="grid w-full grid-cols-1 gap-2.5 sm:grid-cols-2 lg:flex lg:w-auto lg:items-center">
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
                                <SelectTrigger className="neo-recessed h-10 w-full rounded-lg border-0 bg-background text-xs focus-visible:ring-primary/20 sm:text-sm lg:w-44">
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
                                    <SelectItem value="code:desc">
                                        Kode (Z-A)
                                    </SelectItem>
                                    <SelectItem value="created_at:desc">
                                        Terbaru
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                </section>

                {/* Team Card Grid */}
                {teams.data.length > 0 ? (
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {teams.data.map((team) => (
                            <div
                                key={team.id}
                                className="neo-subtle flex min-w-0 flex-col justify-between rounded-xl border border-border bg-card p-4 transition-all duration-200 sm:p-5"
                            >
                                <div className="min-w-0 space-y-3 sm:space-y-4">
                                    <div className="flex min-w-0 items-start justify-between gap-2.5">
                                        <div className="min-w-0 flex-1">
                                            <h3 className="text-base font-semibold break-words text-foreground">
                                                {team.name}
                                            </h3>
                                            <p className="mt-0.5 font-mono text-xs text-muted-foreground">
                                                Kode: {team.code}
                                            </p>
                                        </div>
                                        <Badge
                                            variant="outline"
                                            className={cn(
                                                'shrink-0 text-[10px] font-medium',
                                                team.is_active
                                                    ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                                    : 'border-rose-300 bg-rose-50 text-rose-800',
                                            )}
                                        >
                                            <span
                                                className={cn(
                                                    'mr-1 size-1.5 rounded-full',
                                                    team.is_active
                                                        ? 'bg-emerald-500'
                                                        : 'bg-rose-500',
                                                )}
                                            />
                                            {team.is_active
                                                ? 'Aktif'
                                                : 'Non-aktif'}
                                        </Badge>
                                    </div>

                                    {team.description ? (
                                        <p className="line-clamp-2 text-xs break-words text-muted-foreground">
                                            {team.description}
                                        </p>
                                    ) : (
                                        <p className="text-xs text-muted-foreground/60 italic">
                                            Belum ada deskripsi tim kerja.
                                        </p>
                                    )}

                                    {/* Stats snippet */}
                                    <div className="neo-sunken grid min-w-0 grid-cols-2 gap-2 rounded-xl bg-background p-2.5 text-xs sm:p-3">
                                        <div className="min-w-0">
                                            <span className="block text-[11px] text-muted-foreground">
                                                Ketua Tim:
                                            </span>
                                            <span className="block truncate font-medium text-foreground">
                                                {team.leader?.name ?? '—'}
                                            </span>
                                        </div>
                                        <div className="min-w-0">
                                            <span className="block text-[11px] text-muted-foreground">
                                                Layanan Aktif:
                                            </span>
                                            <span className="block truncate font-medium text-foreground">
                                                {team.active_services_count ??
                                                    0}{' '}
                                                layanan
                                            </span>
                                        </div>
                                    </div>

                                    {/* Members Section */}
                                    <div className="min-w-0 space-y-1.5">
                                        <div className="flex items-center justify-between text-xs">
                                            <span className="font-medium text-muted-foreground">
                                                Anggota (
                                                {team.active_members_count ?? 0}
                                                )
                                            </span>
                                        </div>

                                        {team.members &&
                                        team.members.length > 0 ? (
                                            <div className="flex flex-wrap gap-1">
                                                {team.members
                                                    .slice(0, 3)
                                                    .map((m) => (
                                                        <span
                                                            key={m.id}
                                                            className="inline-flex max-w-full items-center gap-1 rounded-md border border-border bg-card/80 px-2 py-0.5 text-[11px] font-medium text-foreground shadow-2xs"
                                                        >
                                                            <Check className="size-3 shrink-0 text-emerald-600" />
                                                            <span className="truncate">
                                                                {m.name}
                                                            </span>
                                                        </span>
                                                    ))}
                                                {team.members.length > 3 && (
                                                    <span className="shrink-0 rounded-md bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
                                                        +
                                                        {team.members.length -
                                                            3}{' '}
                                                        lainnya
                                                    </span>
                                                )}
                                            </div>
                                        ) : (
                                            <div className="flex items-center justify-between rounded-lg border border-amber-500/20 bg-amber-500/10 p-2.5 text-[11px] text-amber-800 dark:text-amber-300">
                                                <span className="flex min-w-0 items-center gap-1">
                                                    <AlertCircle className="size-3.5 shrink-0" />
                                                    <span className="truncate">
                                                        Tim ini belum memiliki
                                                        anggota aktif.
                                                    </span>
                                                </span>
                                                {can.update && (
                                                    <Link
                                                        href={`/teams/${team.id}/edit`}
                                                        className="ml-1 shrink-0 font-semibold underline hover:text-amber-900 dark:hover:text-amber-200"
                                                    >
                                                        Tambah
                                                    </Link>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                </div>

                                <div className="mt-4 flex items-center justify-between gap-2 border-t border-border/60 pt-3">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="neo-raised h-8 flex-1 justify-center text-xs shadow-none"
                                        onClick={() => openDetailModal(team)}
                                    >
                                        <Eye className="mr-1.5 size-3.5 shrink-0" />
                                        <span className="truncate">
                                            Detail & Anggota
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
                                                href={`/teams/${team.id}/edit`}
                                            >
                                                <Pencil className="size-3.5" />
                                                <span className="sr-only">
                                                    Ubah
                                                </span>
                                            </Link>
                                        </Button>
                                    )}

                                    {can.update && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="size-8 shrink-0 p-0 text-rose-600 hover:bg-rose-50 hover:text-rose-700"
                                            onClick={() =>
                                                handleDeleteClick(team)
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
                        ))}
                    </div>
                ) : (
                    <div className="neo-sunken flex flex-col items-center justify-center rounded-xl bg-background p-8 text-center sm:p-12">
                        <FolderPlus className="mb-3 size-10 text-muted-foreground/60" />
                        <h3 className="font-semibold text-foreground">
                            Tidak ada tim kerja ditemukan
                        </h3>
                        <p className="mt-1 max-w-sm text-sm text-muted-foreground">
                            Coba ubah kata kunci atau filter status pencarian
                            Anda.
                        </p>
                        {can.create && (
                            <Button
                                asChild
                                className="neo-raised mt-4 gap-2 text-xs font-semibold sm:text-sm"
                            >
                                <Link href="/teams/create">
                                    <Plus className="size-4" />
                                    Tambah Tim
                                </Link>
                            </Button>
                        )}
                    </div>
                )}

                {/* Pagination */}
                {teams.total > teams.per_page && (
                    <div className="mt-2">
                        <Pagination
                            links={teams.links}
                            from={teams.from}
                            to={teams.to}
                            total={teams.total}
                        />
                    </div>
                )}
            </div>

            {/* Team Detail Modal */}
            <Dialog open={detailModalOpen} onOpenChange={setDetailModalOpen}>
                <DialogContent className="max-h-[90vh] w-[calc(100%-2rem)] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle className="break-words">
                            {activeDetailTeam?.name}
                        </DialogTitle>
                        <DialogDescription>
                            Anggota tim akan tersedia sebagai PIC untuk layanan
                            yang dimiliki tim ini.
                        </DialogDescription>
                    </DialogHeader>

                    {activeDetailTeam && (
                        <div className="space-y-4 py-2">
                            <div className="space-y-2 rounded-xl border border-border bg-muted/30 p-3 text-xs">
                                <div className="flex flex-col gap-0.5 sm:flex-row sm:items-center sm:justify-between sm:gap-2">
                                    <span className="shrink-0 text-muted-foreground">
                                        Kode Unit Kerja:
                                    </span>
                                    <span className="font-mono font-semibold text-foreground sm:text-right">
                                        {activeDetailTeam.code}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between gap-2">
                                    <span className="shrink-0 text-muted-foreground">
                                        Status Operasional:
                                    </span>
                                    <Badge
                                        variant="outline"
                                        className={cn(
                                            'shrink-0 text-[10px]',
                                            activeDetailTeam.is_active
                                                ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                                : 'border-rose-300 bg-rose-50 text-rose-800',
                                        )}
                                    >
                                        {activeDetailTeam.is_active
                                            ? 'Aktif'
                                            : 'Non-aktif'}
                                    </Badge>
                                </div>
                                <div className="flex flex-col gap-0.5 sm:flex-row sm:items-center sm:justify-between sm:gap-2">
                                    <span className="shrink-0 text-muted-foreground">
                                        Ketua Tim:
                                    </span>
                                    <span className="font-medium text-foreground sm:text-right">
                                        {activeDetailTeam.leader?.name ??
                                            'Belum ditentukan'}
                                    </span>
                                </div>
                            </div>

                            {activeDetailTeam.description && (
                                <div className="space-y-1">
                                    <p className="text-xs font-semibold text-muted-foreground">
                                        Deskripsi:
                                    </p>
                                    <p className="rounded-lg border border-border bg-card/40 p-2.5 text-xs break-words text-foreground">
                                        {activeDetailTeam.description}
                                    </p>
                                </div>
                            )}

                            {/* Members list */}
                            <div className="space-y-2">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-semibold text-foreground">
                                        Daftar Pegawai Anggota (
                                        {activeDetailTeam.members?.length ?? 0})
                                    </span>
                                </div>

                                {activeDetailTeam.members &&
                                activeDetailTeam.members.length > 0 ? (
                                    <div className="max-h-52 space-y-1 overflow-y-auto rounded-xl border border-border bg-card/50 p-2">
                                        {activeDetailTeam.members.map((m) => (
                                            <div
                                                key={m.id}
                                                className="flex min-w-0 items-center justify-between gap-2 rounded-lg px-3 py-2 text-xs transition-colors hover:bg-muted/40"
                                            >
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate font-medium text-foreground">
                                                        {m.name}
                                                    </p>
                                                    <p className="truncate text-[11px] text-muted-foreground">
                                                        {m.email}
                                                    </p>
                                                </div>
                                                <Check className="size-4 shrink-0 text-emerald-600" />
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="space-y-2 rounded-xl border border-dashed border-amber-300 bg-amber-50/50 p-4 text-center">
                                        <AlertCircle className="mx-auto size-5 text-amber-600" />
                                        <p className="text-xs font-medium text-amber-800">
                                            Tim ini belum memiliki anggota
                                            aktif.
                                        </p>
                                        {can.update && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                asChild
                                                className="h-7 text-xs"
                                            >
                                                <Link
                                                    href={`/teams/${activeDetailTeam.id}/edit`}
                                                >
                                                    Tambah Anggota
                                                </Link>
                                            </Button>
                                        )}
                                    </div>
                                )}
                            </div>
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
                        {can.update && activeDetailTeam && (
                            <Button
                                asChild
                                size="sm"
                                className="w-full sm:w-auto"
                            >
                                <Link
                                    href={`/teams/${activeDetailTeam.id}/edit`}
                                >
                                    <Pencil className="mr-1.5 size-3.5" />
                                    Kelola Anggota & Layanan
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
                title="Hapus Tim Kerja"
                description={`Apakah Anda yakin ingin menghapus tim "${selectedTeam?.name}"? Tindakan ini dapat memengaruhi layanan yang ditangani tim.`}
                confirmText="Hapus Tim"
                cancelText="Batal"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
