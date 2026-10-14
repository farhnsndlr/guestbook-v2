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
    const [statusFilter, setStatusFilter] = useState(filters.is_active || 'all');
    const [sortBy, setSortBy] = useState(filters.sort_by || 'name');
    const [sortDirection, setSortDirection] = useState(filters.sort_direction || 'asc');

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selectedTeam, setSelectedTeam] = useState<TeamWithMembers | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    // Detail/Manage Modal
    const [detailModalOpen, setDetailModalOpen] = useState(false);
    const [activeDetailTeam, setActiveDetailTeam] = useState<TeamWithMembers | null>(null);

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

            <div className="space-y-6">
                {/* Header */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground">
                            Tim Kerja
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Kelola unit kerja dan anggota yang bertanggung jawab terhadap layanan.
                        </p>
                    </div>

                    {can.create && (
                        <Button asChild className="gap-2 shadow-sm">
                            <Link href="/teams/create">
                                <Plus className="h-4 w-4" />
                                Tambah Tim
                            </Link>
                        </Button>
                    )}
                </div>

                {/* Summary Cards */}
                {summary && (
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.45),-4px_-4px_10px_rgb(255_255_255/0.7)]">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                                    Total Tim
                                </span>
                                <div className="flex size-8 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                    <Users className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 text-2xl font-bold text-foreground">
                                {summary.total_teams}
                            </p>
                            <p className="text-xs text-muted-foreground mt-0.5">Unit kerja terdaftar</p>
                        </div>

                        <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.45),-4px_-4px_10px_rgb(255_255_255/0.7)]">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                                    Tim Aktif
                                </span>
                                <div className="flex size-8 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600">
                                    <CheckCircle2 className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 text-2xl font-bold text-emerald-600">
                                {summary.active_teams}
                            </p>
                            <p className="text-xs text-muted-foreground mt-0.5">Operasional & aktif</p>
                        </div>

                        <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.45),-4px_-4px_10px_rgb(255_255_255/0.7)]">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                                    Total Anggota
                                </span>
                                <div className="flex size-8 items-center justify-center rounded-xl bg-sky-500/10 text-sky-600">
                                    <UserCheck className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 text-2xl font-bold text-sky-600">
                                {summary.total_members}
                            </p>
                            <p className="text-xs text-muted-foreground mt-0.5">Pegawai aktif terpetakan</p>
                        </div>
                    </div>
                )}

                {/* Filter and Search Bar */}
                <div className="flex flex-col gap-3 rounded-2xl bg-[#f0f2f5] p-4 shadow-[inset_2px_2px_5px_rgb(190_199_210/0.45),inset_-2px_-2px_5px_rgb(255_255_255/0.7)] sm:flex-row sm:items-center">
                    <form onSubmit={handleSearchSubmit} className="relative flex-1">
                        <Search className="absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari nama atau kode tim..."
                            className="h-10 pl-10 text-sm"
                        />
                    </form>

                    <div className="flex flex-wrap items-center gap-2">
                        <Select value={statusFilter} onValueChange={handleStatusChange}>
                            <SelectTrigger className="h-10 w-[140px] text-xs">
                                <SelectValue placeholder="Status" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Semua Status</SelectItem>
                                <SelectItem value="1">Aktif</SelectItem>
                                <SelectItem value="0">Tidak Aktif</SelectItem>
                            </SelectContent>
                        </Select>

                        <Select
                            value={`${sortBy}:${sortDirection}`}
                            onValueChange={handleSortChange}
                        >
                            <SelectTrigger className="h-10 w-[170px] text-xs">
                                <SelectValue placeholder="Urutan" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="name:asc">Nama (A-Z)</SelectItem>
                                <SelectItem value="name:desc">Nama (Z-A)</SelectItem>
                                <SelectItem value="code:asc">Kode (A-Z)</SelectItem>
                                <SelectItem value="code:desc">Kode (Z-A)</SelectItem>
                                <SelectItem value="created_at:desc">Terbaru</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                {/* Team Card Grid */}
                {teams.data.length > 0 ? (
                    <div className="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">
                        {teams.data.map((team) => (
                            <div
                                key={team.id}
                                className="flex flex-col justify-between rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)] transition-all duration-200"
                            >
                                <div className="space-y-3">
                                    <div className="flex items-start justify-between gap-2">
                                        <div>
                                            <div className="flex items-center gap-1.5">
                                                <h3 className="font-semibold text-foreground text-base">
                                                    {team.name}
                                                </h3>
                                            </div>
                                            <p className="font-mono text-xs text-muted-foreground mt-0.5">
                                                Kode: {team.code}
                                            </p>
                                        </div>
                                        <Badge
                                            variant="outline"
                                            className={`text-[10px] font-medium ${
                                                team.is_active
                                                    ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                                    : 'border-rose-300 bg-rose-50 text-rose-800'
                                            }`}
                                        >
                                            <span
                                                className={`mr-1 size-1.5 rounded-full ${
                                                    team.is_active ? 'bg-emerald-500' : 'bg-rose-500'
                                                }`}
                                            />
                                            {team.is_active ? 'Aktif' : 'Non-aktif'}
                                        </Badge>
                                    </div>

                                    {team.description && (
                                        <p className="text-xs text-muted-foreground line-clamp-2">
                                            {team.description}
                                        </p>
                                    )}

                                    {/* Stats snippet */}
                                    <div className="grid grid-cols-2 gap-2 rounded-xl bg-white/40 p-2.5 text-xs shadow-inner">
                                        <div>
                                            <span className="text-muted-foreground block text-[11px]">Ketua Tim:</span>
                                            <span className="font-medium text-foreground truncate block">
                                                {team.leader?.name ?? '—'}
                                            </span>
                                        </div>
                                        <div>
                                            <span className="text-muted-foreground block text-[11px]">Layanan Aktif:</span>
                                            <span className="font-medium text-foreground block">
                                                {team.active_services_count ?? 0} layanan
                                            </span>
                                        </div>
                                    </div>

                                    {/* Members Section */}
                                    <div className="space-y-1.5">
                                        <div className="flex items-center justify-between text-xs">
                                            <span className="font-medium text-muted-foreground">
                                                Anggota ({team.active_members_count ?? 0})
                                            </span>
                                        </div>

                                        {team.members && team.members.length > 0 ? (
                                            <div className="flex flex-wrap gap-1">
                                                {team.members.slice(0, 3).map((m) => (
                                                    <span
                                                        key={m.id}
                                                        className="inline-flex items-center gap-1 rounded-md bg-white/70 px-2 py-0.5 text-[11px] font-medium text-foreground shadow-sm"
                                                    >
                                                        <Check className="h-3 w-3 text-emerald-600" />
                                                        {m.name}
                                                    </span>
                                                ))}
                                                {team.members.length > 3 && (
                                                    <span className="rounded-md bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
                                                        +{team.members.length - 3} lainnya
                                                    </span>
                                                )}
                                            </div>
                                        ) : (
                                            <div className="rounded-lg bg-amber-500/10 p-2.5 text-[11px] text-amber-800 flex items-center justify-between">
                                                <span className="flex items-center gap-1">
                                                    <AlertCircle className="size-3.5" />
                                                    Tim ini belum memiliki anggota aktif.
                                                </span>
                                                {can.update && (
                                                    <Link
                                                        href={`/teams/${team.id}/edit`}
                                                        className="font-semibold underline hover:text-amber-900 ml-1"
                                                    >
                                                        Tambah
                                                    </Link>
                                                )}
                                            </div>
                                        )}
                                    </div>
                                </div>

                                <div className="mt-4 pt-3 border-t border-muted/30 flex items-center justify-between gap-2">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        className="flex-1 justify-center shadow-sm text-xs h-8"
                                        onClick={() => openDetailModal(team)}
                                    >
                                        <Eye className="mr-1.5 h-3.5 w-3.5" />
                                        Detail & Anggota
                                    </Button>

                                    {can.update && (
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            asChild
                                            className="h-8 px-2.5 text-xs shadow-sm"
                                        >
                                            <Link href={`/teams/${team.id}/edit`}>
                                                <Pencil className="h-3.5 w-3.5" />
                                                <span className="sr-only">Ubah</span>
                                            </Link>
                                        </Button>
                                    )}

                                    {can.update && (
                                        <Button
                                            variant="ghost"
                                            size="sm"
                                            className="h-8 px-2 text-rose-600 hover:text-rose-700 hover:bg-rose-50"
                                            onClick={() => handleDeleteClick(team)}
                                        >
                                            <Trash2 className="h-3.5 w-3.5" />
                                            <span className="sr-only">Hapus</span>
                                        </Button>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                ) : (
                    <div className="flex flex-col items-center justify-center rounded-2xl bg-[#f0f2f5] p-12 text-center shadow-[inset_2px_2px_5px_rgb(190_199_210/0.45),inset_-2px_-2px_5px_rgb(255_255_255/0.7)]">
                        <FolderPlus className="mb-3 h-10 w-10 text-muted-foreground/60" />
                        <h3 className="font-semibold text-foreground">Tidak ada tim kerja ditemukan</h3>
                        <p className="text-sm text-muted-foreground">
                            Coba ubah kata kunci atau filter status pencarian Anda.
                        </p>
                    </div>
                )}

                {/* Pagination */}
                {teams.total > teams.per_page && (
                    <div className="mt-6">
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
            <Dialog
                open={detailModalOpen}
                onOpenChange={setDetailModalOpen}
            >
                <DialogContent className="max-h-[90vh] w-[calc(100%-2rem)] overflow-y-auto sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{activeDetailTeam?.name}</DialogTitle>
                        <DialogDescription>
                            Anggota tim akan tersedia sebagai PIC untuk layanan yang dimiliki tim ini.
                        </DialogDescription>
                    </DialogHeader>

                    {activeDetailTeam && (
                        <div className="space-y-4 py-2">
                            <div className="rounded-xl border bg-muted/30 p-3 text-xs space-y-2">
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">Kode Unit Kerja:</span>
                                    <span className="font-mono font-semibold text-foreground">
                                        {activeDetailTeam.code}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">Status Operasional:</span>
                                    <Badge
                                        variant="outline"
                                        className={
                                            activeDetailTeam.is_active
                                                ? 'border-emerald-300 bg-emerald-50 text-emerald-800 text-[10px]'
                                                : 'border-rose-300 bg-rose-50 text-rose-800 text-[10px]'
                                        }
                                    >
                                        {activeDetailTeam.is_active ? 'Aktif' : 'Non-aktif'}
                                    </Badge>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">Ketua Tim:</span>
                                    <span className="font-medium text-foreground">
                                        {activeDetailTeam.leader?.name ?? 'Belum ditentukan'}
                                    </span>
                                </div>
                            </div>

                            {activeDetailTeam.description && (
                                <div className="space-y-1">
                                    <p className="text-xs font-semibold text-muted-foreground">Deskripsi:</p>
                                    <p className="text-xs text-foreground bg-white/40 p-2.5 rounded-lg border">
                                        {activeDetailTeam.description}
                                    </p>
                                </div>
                            )}

                            {/* Members list */}
                            <div className="space-y-2">
                                <div className="flex items-center justify-between">
                                    <span className="text-xs font-semibold text-foreground">
                                        Daftar Pegawai Anggota ({activeDetailTeam.members?.length ?? 0})
                                    </span>
                                </div>

                                {activeDetailTeam.members && activeDetailTeam.members.length > 0 ? (
                                    <div className="max-h-52 overflow-y-auto rounded-xl border bg-white/50 p-2 space-y-1">
                                        {activeDetailTeam.members.map((m) => (
                                            <div
                                                key={m.id}
                                                className="flex items-center justify-between rounded-lg px-3 py-2 text-xs hover:bg-muted/40 transition-colors"
                                            >
                                                <div>
                                                    <p className="font-medium text-foreground">{m.name}</p>
                                                    <p className="text-[11px] text-muted-foreground">{m.email}</p>
                                                </div>
                                                <Check className="size-4 text-emerald-600" />
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <div className="rounded-xl border border-dashed border-amber-300 bg-amber-50/50 p-4 text-center space-y-2">
                                        <AlertCircle className="mx-auto size-5 text-amber-600" />
                                        <p className="text-xs text-amber-800 font-medium">
                                            Tim ini belum memiliki anggota aktif.
                                        </p>
                                        {can.update && (
                                            <Button size="sm" variant="outline" asChild className="h-7 text-xs">
                                                <Link href={`/teams/${activeDetailTeam.id}/edit`}>
                                                    Tambah Anggota
                                                </Link>
                                            </Button>
                                        )}
                                    </div>
                                )}
                            </div>
                        </div>
                    )}

                    <DialogFooter className="gap-2 sm:gap-0">
                        {can.update && activeDetailTeam && (
                            <Button asChild size="sm">
                                <Link href={`/teams/${activeDetailTeam.id}/edit`}>
                                    <Pencil className="mr-1.5 h-3.5 w-3.5" />
                                    Kelola Anggota & Layanan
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
