import { Head, Link, router } from '@inertiajs/react';
import {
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
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, PaginatedData, Staff, StaffFilters, Team, WorkUnit } from '@/types';

type Props = {
    staff: PaginatedData<Staff>;
    workUnits: WorkUnit[];
    teams: Team[];
    filters: StaffFilters;
    can: {
        create: boolean;
    };
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
    {
        title: 'Master Data',
        href: '#',
    },
    {
        title: 'Pegawai',
        href: '/staff',
    },
];

export default function StaffIndex({ staff, workUnits, teams, filters, can }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.is_active || 'all');
    const [workUnitFilter, setWorkUnitFilter] = useState(filters.work_unit_id || 'all');
    const [teamFilter, setTeamFilter] = useState(filters.team_id || 'all');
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
            work_unit_id: workUnitFilter !== 'all' ? workUnitFilter : undefined,
            team_id: teamFilter !== 'all' ? teamFilter : undefined,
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

    const handleWorkUnitChange = (val: string) => {
        setWorkUnitFilter(val);
        setTeamFilter('all');
        applyFilters({ work_unit_id: val !== 'all' ? val : undefined, team_id: undefined });
    };

    const handleTeamChange = (val: string) => {
        setTeamFilter(val);
        applyFilters({ team_id: val !== 'all' ? val : undefined });
    };

    const handleSortChange = (field: string) => {
        const nextDirection =
            sortBy === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortBy(field);
        setSortDirection(nextDirection);
        applyFilters({ sort_by: field, sort_direction: nextDirection });
    };

    const handleDeleteClick = (staff: Staff) => {
        setSelectedStaff(staff);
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
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Daftar Pegawai - Master Data" />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Daftar Pegawai
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Kelola data pegawai untuk penugasan dan layanan pengunjung.
                        </p>
                    </div>

                    {can.create && (
                        <Button asChild className="gap-2">
                            <Link href="/staff/create">
                                <UserPlus className="h-4 w-4" />
                                Tambah Pegawai
                            </Link>
                        </Button>
                    )}
                </div>

                {/* Filters & Search */}
                <Card>
                    <CardContent className="p-4">
                        <form
                            onSubmit={handleSearchSubmit}
                            className="flex flex-col gap-3 sm:flex-row sm:items-center"
                        >
                            <div className="relative flex-1">
                                <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    placeholder="Cari berdasarkan nama, email, atau NIP..."
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    className="pl-9"
                                />
                            </div>

                            <div className="flex items-center gap-2">
                                <Select
                                    value={workUnitFilter}
                                    onValueChange={handleWorkUnitChange}
                                >
                                    <SelectTrigger className="w-[140px]">
                                        <SelectValue placeholder="Unit Kerja" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Semua
                                        </SelectItem>
                                        {workUnits.map((wu) => (
                                            <SelectItem key={wu.id} value={wu.id}>
                                                {wu.code}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>

                                <Select
                                    value={teamFilter}
                                    onValueChange={handleTeamChange}
                                >
                                    <SelectTrigger className="w-[120px]">
                                        <SelectValue placeholder="Tim" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Semua
                                        </SelectItem>
                                        {teams.map((t) => (
                                            <SelectItem key={t.id} value={t.id}>
                                                {t.code}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>

                                <Select
                                    value={statusFilter}
                                    onValueChange={handleStatusChange}
                                >
                                    <SelectTrigger className="w-[130px]">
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

                                <Button type="submit" variant="secondary">
                                    Cari
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                {/* Table or Empty State */}
                {staff.data.length === 0 ? (
                    <Card className="flex flex-col items-center justify-center p-12 text-center">
                        <div className="flex h-16 w-16 items-center justify-center rounded-full bg-muted">
                            <Users className="h-8 w-8 text-muted-foreground" />
                        </div>
                        <h3 className="mt-4 text-lg font-semibold">
                            Tidak ada pegawai
                        </h3>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {search || statusFilter !== 'all' || workUnitFilter !== 'all' || teamFilter !== 'all'
                                ? 'Tidak ada data yang sesuai. Coba bersihkan filter.'
                                : 'Tambahkan pegawai pertama untuk memulai.'}
                        </p>
                        {can.create && (
                            <Button asChild className="mt-6 gap-2">
                                <Link href="/staff/create">
                                    <Plus className="h-4 w-4" />
                                    Tambah Pegawai
                                </Link>
                            </Button>
                        )}
                    </Card>
                ) : (
                    <Card>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b bg-muted/50 text-xs font-medium uppercase text-muted-foreground">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="cursor-pointer px-6 py-3.5 hover:text-foreground"
                                            onClick={() =>
                                                handleSortChange('name')
                                            }
                                        >
                                            <div className="flex items-center gap-1">
                                                Nama
                                                {sortBy === 'name' && (
                                                    <span>
                                                        {sortDirection === 'asc'
                                                            ? '↑'
                                                            : '↓'}
                                                    </span>
                                                )}
                                            </div>
                                        </th>
                                        <th
                                            scope="col"
                                            className="cursor-pointer px-6 py-3.5 hover:text-foreground"
                                            onClick={() =>
                                                handleSortChange('employee_number')
                                            }
                                        >
                                            <div className="flex items-center gap-1">
                                                NIP
                                                {sortBy === 'employee_number' && (
                                                    <span>
                                                        {sortDirection === 'asc'
                                                            ? '↑'
                                                            : '↓'}
                                                    </span>
                                                )}
                                            </div>
                                        </th>
                                        <th
                                            scope="col"
                                            className="hidden px-6 py-3.5 md:table-cell"
                                        >
                                            Unit Kerja
                                        </th>
                                        <th
                                            scope="col"
                                            className="hidden px-6 py-3.5 md:table-cell"
                                        >
                                            Tim
                                        </th>
                                        <th
                                            scope="col"
                                            className="hidden px-6 py-3.5 md:table-cell"
                                        >
                                            Jabatan
                                        </th>
                                        <th
                                            scope="col"
                                            className="cursor-pointer px-6 py-3.5 hover:text-foreground"
                                            onClick={() =>
                                                handleSortChange('is_active')
                                            }
                                        >
                                            <div className="flex items-center gap-1">
                                                Status
                                                {sortBy === 'is_active' && (
                                                    <span>
                                                        {sortDirection === 'asc'
                                                            ? '↑'
                                                            : '↓'}
                                                    </span>
                                                )}
                                            </div>
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-right"
                                        >
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {staff.data.map((s) => (
                                        <tr
                                            key={s.id}
                                            className="transition-colors hover:bg-muted/40"
                                        >
                                            <td className="px-6 py-4 font-medium text-foreground">
                                                <Link
                                                    href={`/staff/${s.id}`}
                                                    className="hover:underline"
                                                >
                                                    {s.name}
                                                </Link>
                                                <div className="text-xs text-muted-foreground">
                                                    {s.email}
                                                </div>
                                            </td>
                                            <td className="px-6 py-4 font-mono text-muted-foreground">
                                                {s.employee_number || '-'}
                                            </td>
                                            <td className="hidden px-6 py-4 text-muted-foreground md:table-cell">
                                                {s.work_unit ? (
                                                    <Link
                                                        href={`/work-units/${s.work_unit.id}`}
                                                        className="hover:underline"
                                                    >
                                                        {s.work_unit.code}
                                                    </Link>
                                                ) : (
                                                    '-'
                                                )}
                                            </td>
                                            <td className="hidden px-6 py-4 text-muted-foreground md:table-cell">
                                                {s.team ? (
                                                    <Link
                                                        href={`/teams/${s.team.id}`}
                                                        className="hover:underline"
                                                    >
                                                        {s.team.code}
                                                    </Link>
                                                ) : (
                                                    '-'
                                                )}
                                            </td>
                                            <td className="hidden px-6 py-4 text-muted-foreground md:table-cell">
                                                {s.position?.name || '-'}
                                            </td>
                                            <td className="px-6 py-4">
                                                {s.is_active ? (
                                                    <Badge
                                                        variant="default"
                                                        className="gap-1 bg-emerald-600 text-white hover:bg-emerald-700"
                                                    >
                                                        <CheckCircle2 className="h-3 w-3" />
                                                        Aktif
                                                    </Badge>
                                                ) : (
                                                    <Badge
                                                        variant="secondary"
                                                        className="gap-1 text-muted-foreground"
                                                    >
                                                        <XCircle className="h-3 w-3" />
                                                        Tidak Aktif
                                                    </Badge>
                                                )}
                                            </td>
                                            <td className="px-6 py-4 text-right">
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger
                                                        asChild
                                                    >
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            className="h-8 w-8"
                                                        >
                                                            <MoreHorizontal className="h-4 w-4" />
                                                            <span className="sr-only">
                                                                Aksi
                                                            </span>
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        <DropdownMenuItem
                                                            asChild
                                                        >
                                                            <Link
                                                                href={`/staff/${s.id}`}
                                                                className="gap-2"
                                                            >
                                                                <Eye className="h-4 w-4" />
                                                                Lihat Detail
                                                            </Link>
                                                        </DropdownMenuItem>
                                                        {can.create && (
                                                            <>
                                                                <DropdownMenuItem
                                                                    asChild
                                                                >
                                                                    <Link
                                                                        href={`/staff/${s.id}/edit`}
                                                                        className="gap-2"
                                                                    >
                                                                        <Pencil className="h-4 w-4" />
                                                                        Ubah
                                                                    </Link>
                                                                </DropdownMenuItem>
                                                                <DropdownMenuItem
                                                                    onClick={() =>
                                                                        handleDeleteClick(
                                                                            s,
                                                                        )
                                                                    }
                                                                    className="gap-2 text-destructive focus:text-destructive"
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

                        {/* Pagination */}
                        <div className="border-t px-6">
                            <Pagination
                                links={staff.links}
                                from={staff.from}
                                to={staff.to}
                                total={staff.total}
                            />
                        </div>
                    </Card>
                )}
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Pegawai"
                description={`Apakah Anda yakin ingin menghapus "${selectedStaff?.name}"? Data akan dihapus secara lunak (soft-delete).`}
                confirmText="Hapus"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AppLayout>
    );
}
