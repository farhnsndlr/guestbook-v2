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
import type { PaginatedData, Position, Staff, StaffFilters, StaffSummary } from '@/types';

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
    const [statusFilter, setStatusFilter] = useState(filters.is_active || 'all');
    const [positionFilter, setPositionFilter] = useState(filters.position_id || 'all');
    const [sortBy, setSortBy] = useState(filters.sort_by || 'name');
    const [sortDirection, setSortDirection] = useState(filters.sort_direction || 'asc');

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selectedStaff, setSelectedStaff] = useState<Staff | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    // Detail/Manage Modal
    const [detailModalOpen, setDetailModalOpen] = useState(false);
    const [activeDetailStaff, setActiveDetailStaff] = useState<Staff | null>(null);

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

            <div className="space-y-6">
                {/* Header */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground">
                            Pegawai
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Kelola data pegawai, jabatan, dan unit kerja yang menangani layanan.
                        </p>
                    </div>

                    {can.create && (
                        <Button asChild className="gap-2 shadow-sm">
                            <Link href="/staff/create">
                                <Plus className="h-4 w-4" />
                                Tambah Pegawai
                            </Link>
                        </Button>
                    )}
                </div>

                {/* Summary Cards */}
                {summary && (
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.45),-4px_-4px_10px_rgb(255_255_255/0.7)]">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                                    Total Pegawai
                                </span>
                                <div className="flex size-8 items-center justify-center rounded-xl bg-primary/10 text-primary">
                                    <Users className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 text-2xl font-bold text-foreground">
                                {summary.total_staff}
                            </p>
                            <p className="text-xs text-muted-foreground mt-0.5">Pegawai terdaftar</p>
                        </div>

                        <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.45),-4px_-4px_10px_rgb(255_255_255/0.7)]">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                                    Aktif
                                </span>
                                <div className="flex size-8 items-center justify-center rounded-xl bg-emerald-500/10 text-emerald-600">
                                    <UserCheck className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 text-2xl font-bold text-emerald-600">
                                {summary.active_staff}
                            </p>
                            <p className="text-xs text-muted-foreground mt-0.5">Status aktif bertugas</p>
                        </div>

                        <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.45),-4px_-4px_10px_rgb(255_255_255/0.7)]">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                                    Terhubung Akun
                                </span>
                                <div className="flex size-8 items-center justify-center rounded-xl bg-sky-500/10 text-sky-600">
                                    <Link2 className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 text-2xl font-bold text-sky-600">
                                {summary.connected_accounts}
                            </p>
                            <p className="text-xs text-muted-foreground mt-0.5">Akun Google SSO terhubung</p>
                        </div>

                        <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.45),-4px_-4px_10px_rgb(255_255_255/0.7)]">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-muted-foreground uppercase tracking-wider">
                                    Jumlah Unit Kerja
                                </span>
                                <div className="flex size-8 items-center justify-center rounded-xl bg-purple-500/10 text-purple-600">
                                    <Building2 className="size-4" />
                                </div>
                            </div>
                            <p className="mt-2 text-2xl font-bold text-purple-600">
                                {summary.total_teams}
                            </p>
                            <p className="text-xs text-muted-foreground mt-0.5">Tim aktif tersedia</p>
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
                            placeholder="Cari berdasarkan nama atau email..."
                            className="h-10 pl-10 text-sm"
                        />
                    </form>

                    <div className="flex flex-wrap items-center gap-2">
                        <Select value={positionFilter} onValueChange={handlePositionChange}>
                            <SelectTrigger className="h-10 w-[150px] text-xs">
                                <SelectValue placeholder="Semua Jabatan" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Semua Jabatan</SelectItem>
                                {positions.map((pos) => (
                                    <SelectItem key={pos.id} value={pos.id}>
                                        {pos.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <Select value={statusFilter} onValueChange={handleStatusChange}>
                            <SelectTrigger className="h-10 w-[130px] text-xs">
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
                            <SelectTrigger className="h-10 w-[160px] text-xs">
                                <SelectValue placeholder="Urutan" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="name:asc">Nama (A-Z)</SelectItem>
                                <SelectItem value="name:desc">Nama (Z-A)</SelectItem>
                                <SelectItem value="email:asc">Email (A-Z)</SelectItem>
                                <SelectItem value="created_at:desc">Terbaru</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                {/* Staff Card Grid */}
                {staff.data.length > 0 ? (
                    <div className="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">
                        {staff.data.map((member) => {
                            const isOAuthConnected = Boolean(member.user);
                            const isCalendarReady = Boolean(member.calendar_ready);
                            const memberTeams = member.teams ?? member.active_teams ?? [];
                            const hasTeams = Boolean(memberTeams.length > 0);

                            // Collect distinct service names handled by staff via active teams
                            const distinctServices = new Map<string, string>();
                            memberTeams.forEach((t) => {
                                t.services?.forEach((s) => {
                                    distinctServices.set(s.code || s.id || s.name, s.name);
                                });
                            });
                            const servicesList = Array.from(distinctServices.values());

                            return (
                                <div
                                    key={member.id}
                                    className="flex flex-col justify-between rounded-2xl border border-white/60 bg-[#f0f2f5] p-5 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)] transition-all duration-200"
                                >
                                    <div className="space-y-4">
                                        {/* Avatar & Header */}
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="flex items-center gap-3">
                                                <div className="flex size-11 items-center justify-center rounded-2xl bg-gradient-to-br from-primary/20 to-primary/5 text-sm font-bold text-primary shadow-inner">
                                                    {getInitials(member.name)}
                                                </div>
                                                <div className="min-w-0">
                                                    <h3 className="font-semibold text-foreground text-sm truncate">
                                                        {member.name}
                                                    </h3>
                                                    <p className="text-xs text-muted-foreground truncate flex items-center gap-1 mt-0.5">
                                                        <Briefcase className="size-3 shrink-0" />
                                                        {member.position?.name ?? 'Tanpa Jabatan'}
                                                    </p>
                                                </div>
                                            </div>

                                            <Badge
                                                variant="outline"
                                                className={`text-[10px] shrink-0 font-medium ${
                                                    member.is_active
                                                        ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                                        : 'border-rose-300 bg-rose-50 text-rose-800'
                                                }`}
                                            >
                                                <span
                                                    className={`mr-1 size-1.5 rounded-full ${
                                                        member.is_active ? 'bg-emerald-500' : 'bg-rose-500'
                                                    }`}
                                                />
                                                {member.is_active ? 'Aktif' : 'Non-aktif'}
                                            </Badge>
                                        </div>

                                        {/* Account & Calendar Badges */}
                                        <div className="flex flex-wrap items-center gap-1.5 text-[11px]">
                                            {isOAuthConnected ? (
                                                <span className="inline-flex items-center gap-1 rounded-md bg-sky-50 px-2 py-0.5 font-medium text-sky-700 border border-sky-200">
                                                    <Link2 className="size-3" />
                                                    Akun terhubung
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center gap-1 rounded-md bg-muted/60 px-2 py-0.5 font-medium text-muted-foreground border">
                                                    Belum memiliki akun
                                                </span>
                                            )}

                                            {isCalendarReady ? (
                                                <span className="inline-flex items-center gap-1 rounded-md bg-emerald-50 px-2 py-0.5 font-medium text-emerald-700 border border-emerald-200">
                                                    <CalendarCheck2 className="size-3" />
                                                    Kalender siap
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center gap-1 rounded-md bg-amber-50 px-2 py-0.5 font-medium text-amber-700 border border-amber-200">
                                                    Belum terhubung
                                                </span>
                                            )}
                                        </div>

                                        {/* Unit Kerja (Teams) Section */}
                                        <div className="space-y-1 rounded-xl bg-white/40 p-3 text-xs shadow-inner">
                                            <span className="text-[11px] font-semibold text-muted-foreground uppercase tracking-wider block">
                                                Unit Kerja
                                            </span>
                                            {hasTeams ? (
                                                <div className="flex flex-wrap gap-1 mt-1">
                                                    {memberTeams.map((t, idx) => (
                                                        <span
                                                            key={t.code || t.id || idx}
                                                            className="inline-flex items-center rounded-md bg-primary/10 px-2 py-0.5 text-[11px] font-medium text-primary"
                                                        >
                                                            [{t.code}] {t.name}
                                                        </span>
                                                    ))}
                                                </div>
                                            ) : (
                                                <span className="inline-flex items-center rounded-md border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 text-[11px] font-medium text-amber-800 dark:text-amber-300 mt-1">
                                                    Belum memiliki unit kerja
                                                </span>
                                            )}
                                        </div>

                                        {/* Layanan Ditangani Section */}
                                        <div className="space-y-1 rounded-xl bg-white/40 p-3 text-xs shadow-inner">
                                            <div className="flex items-center justify-between">
                                                <span className="text-[11px] font-semibold text-muted-foreground uppercase tracking-wider">
                                                    Layanan Ditangani
                                                </span>
                                                <span className="font-mono text-[10px] text-muted-foreground">
                                                    {servicesList.length} layanan
                                                </span>
                                            </div>
                                            {servicesList.length > 0 ? (
                                                <div className="flex flex-wrap gap-1 mt-1">
                                                    {servicesList.slice(0, 2).map((srv, idx) => (
                                                        <span
                                                            key={idx}
                                                            className="inline-flex items-center gap-1 rounded-md bg-white/80 px-2 py-0.5 text-[11px] text-foreground border shadow-2xs"
                                                        >
                                                            <Check className="size-3 text-emerald-600" />
                                                            <span className="truncate max-w-[140px]">{srv}</span>
                                                        </span>
                                                    ))}
                                                    {servicesList.length > 2 && (
                                                        <span className="rounded-md bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground">
                                                            +{servicesList.length - 2} lainnya
                                                        </span>
                                                    )}
                                                </div>
                                            ) : (
                                                <p className="text-xs text-muted-foreground italic mt-0.5">
                                                    Tidak ada layanan terkait
                                                </p>
                                            )}
                                        </div>
                                    </div>

                                    {/* Actions Bottom Bar */}
                                    <div className="mt-4 pt-3 border-t border-muted/30 flex items-center justify-between gap-2">
                                        <Button
                                            variant="outline"
                                            size="sm"
                                            className="flex-1 justify-center shadow-sm text-xs h-8"
                                            onClick={() => openDetailModal(member)}
                                        >
                                            <Eye className="mr-1.5 h-3.5 w-3.5" />
                                            Kelola
                                        </Button>

                                        {can.update && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                asChild
                                                className="h-8 px-2.5 text-xs shadow-sm"
                                            >
                                                <Link href={`/staff/${member.id}/edit`}>
                                                    <Pencil className="h-3.5 w-3.5" />
                                                    <span className="sr-only">Ubah</span>
                                                </Link>
                                            </Button>
                                        )}

                                        {can.delete && (
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                className="h-8 px-2 text-rose-600 hover:text-rose-700 hover:bg-rose-50"
                                                onClick={() => handleDeleteClick(member)}
                                            >
                                                <Trash2 className="h-3.5 w-3.5" />
                                                <span className="sr-only">Hapus</span>
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                ) : (
                    <div className="flex flex-col items-center justify-center rounded-2xl bg-[#f0f2f5] p-12 text-center shadow-[inset_2px_2px_5px_rgb(190_199_210/0.45),inset_-2px_-2px_5px_rgb(255_255_255/0.7)]">
                        <FolderPlus className="mb-3 h-10 w-10 text-muted-foreground/60" />
                        <h3 className="font-semibold text-foreground">Belum ada data pegawai.</h3>
                        <p className="text-sm text-muted-foreground mt-1 max-w-sm">
                            Pegawai yang didaftarkan akan dapat ditugaskan ke unit kerja untuk melayani kunjungan.
                        </p>
                        {can.create && (
                            <Button asChild className="mt-4 gap-2 shadow-sm">
                                <Link href="/staff/create">
                                    <Plus className="h-4 w-4" />
                                    Tambah Pegawai
                                </Link>
                            </Button>
                        )}
                    </div>
                )}

                {/* Pagination */}
                {staff.total > staff.per_page && (
                    <div className="mt-6">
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
                        <DialogTitle>{activeDetailStaff?.name}</DialogTitle>
                        <DialogDescription>
                            Unit kerja menentukan layanan yang dapat ditangani pegawai.
                        </DialogDescription>
                    </DialogHeader>

                    {activeDetailStaff && (
                        <div className="space-y-4 py-2">
                            {/* Staff Identity Block */}
                            <div className="rounded-xl border bg-muted/30 p-3 text-xs space-y-2">
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">Jabatan:</span>
                                    <span className="font-semibold text-foreground">
                                        {activeDetailStaff.position?.name ?? 'Belum ditentukan'}
                                    </span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">Email:</span>
                                    <span className="font-medium text-foreground">
                                        {activeDetailStaff.email}
                                    </span>
                                </div>
                                {activeDetailStaff.phone && (
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground">Telepon:</span>
                                        <span className="font-medium text-foreground">
                                            {activeDetailStaff.phone}
                                        </span>
                                    </div>
                                )}
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">Status Operasional:</span>
                                    <Badge
                                        variant="outline"
                                        className={
                                            activeDetailStaff.is_active
                                                ? 'border-emerald-300 bg-emerald-50 text-emerald-800 text-[10px]'
                                                : 'border-rose-300 bg-rose-50 text-rose-800 text-[10px]'
                                        }
                                    >
                                        {activeDetailStaff.is_active ? 'Aktif' : 'Non-aktif'}
                                    </Badge>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">Akun Sistem:</span>
                                    {activeDetailStaff.user ? (
                                        <span className="inline-flex items-center gap-1 font-medium text-sky-700">
                                            <Link2 className="size-3.5" />
                                            Google OAuth connected ({activeDetailStaff.user.email})
                                        </span>
                                    ) : (
                                        <span className="text-muted-foreground">Belum memiliki akun</span>
                                    )}
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-muted-foreground">Integrasi Google Calendar:</span>
                                    {activeDetailStaff.calendar_ready ? (
                                        <Badge variant="outline" className="border-emerald-300 bg-emerald-50 text-emerald-800 text-[10px]">
                                            <CalendarCheck2 className="size-3 mr-1" />
                                            Kalender siap
                                        </Badge>
                                    ) : (
                                        <Badge variant="outline" className="border-amber-300 bg-amber-50 text-amber-800 text-[10px]">
                                            Belum terhubung
                                        </Badge>
                                    )}
                                </div>
                            </div>

                            {/* Unit Kerja (Teams) List */}
                            {(() => {
                                const detailTeams = activeDetailStaff.teams ?? activeDetailStaff.active_teams ?? [];

                                return (
                                    <>
                                        <div className="space-y-2">
                                            <span className="text-xs font-semibold text-foreground">
                                                Unit Kerja ({detailTeams.length})
                                            </span>
                                            {detailTeams.length > 0 ? (
                                                <div className="space-y-1.5">
                                                    {detailTeams.map((team, idx) => (
                                                        <div
                                                            key={team.code || team.id || idx}
                                                            className="rounded-lg border bg-white/50 p-2.5 text-xs flex items-center justify-between"
                                                        >
                                                            <div>
                                                                <p className="font-semibold text-foreground">
                                                                    [{team.code}] {team.name}
                                                                </p>
                                                                <p className="text-[11px] text-muted-foreground">
                                                                    {team.services?.length ?? 0} layanan terikat
                                                                </p>
                                                            </div>
                                                            <Badge variant="outline" className="text-[10px] border-primary/30 text-primary">
                                                                Anggota Aktif
                                                            </Badge>
                                                        </div>
                                                    ))}
                                                </div>
                                            ) : (
                                                <div className="rounded-xl border border-dashed border-amber-300 bg-amber-50/50 p-3 text-center">
                                                    <p className="text-xs text-amber-800">
                                                        Pegawai belum terdaftar di unit kerja mana pun.
                                                    </p>
                                                </div>
                                            )}
                                        </div>

                                        {/* Layanan Ditangani List */}
                                        <div className="space-y-2">
                                            <span className="text-xs font-semibold text-foreground">
                                                Layanan Ditangani (via Unit Kerja)
                                            </span>
                                            {(() => {
                                                const allServices = new Map<string, { code: string; name: string }>();
                                                detailTeams.forEach((t) => {
                                                    t.services?.forEach((s) => {
                                                        allServices.set(s.code || s.id || s.name, { code: s.code, name: s.name });
                                                    });
                                                });
                                                const list = Array.from(allServices.values());

                                                if (list.length === 0) {
                                                    return (
                                                        <p className="text-xs text-muted-foreground bg-white/30 p-2.5 rounded-lg border">
                                                            Tidak ada layanan yang dapat ditangani saat ini.
                                                        </p>
                                                    );
                                                }

                                                return (
                                                    <div className="max-h-40 overflow-y-auto rounded-xl border bg-white/50 p-2 space-y-1">
                                                        {list.map((srv, idx) => (
                                                            <div
                                                                key={idx}
                                                                className="flex items-center justify-between rounded-lg px-2.5 py-1.5 text-xs hover:bg-muted/30"
                                                            >
                                                                <span className="font-medium text-foreground">
                                                                    ✓ {srv.name}
                                                                </span>
                                                                <span className="font-mono text-[10px] text-muted-foreground">
                                                                    {srv.code}
                                                                </span>
                                                            </div>
                                                        ))}
                                                    </div>
                                                );
                                            })()}
                                        </div>
                                    </>
                                );
                            })()}
                        </div>
                    )}

                    <DialogFooter className="gap-2 sm:gap-0">
                        {can.update && activeDetailStaff && (
                            <Button asChild size="sm">
                                <Link href={`/staff/${activeDetailStaff.id}/edit`}>
                                    <Pencil className="mr-1.5 h-3.5 w-3.5" />
                                    Ubah Profil Pegawai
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
