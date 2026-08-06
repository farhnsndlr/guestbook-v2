import { Head, Link, router } from '@inertiajs/react';
import {
    Calendar,
    CalendarPlus,
    CheckCircle2,
    Clock,
    Eye,
    MoreHorizontal,
    Pencil,
    Search,
    Trash2,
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
import type { Appointment, AppointmentFilters, BreadcrumbItem, PaginatedData, Staff as StaffType } from '@/types';

type Props = {
    appointments: PaginatedData<Appointment>;
    staff: StaffType[];
    filters: AppointmentFilters;
    can: {
        create: boolean;
    };
};

const statusBadge = (status: string) => {
    switch (status) {
        case 'Pending':
            return <Badge variant="secondary" className="gap-1"><Clock className="h-3 w-3" />Menunggu</Badge>;
        case 'Approved':
            return <Badge variant="default" className="gap-1 bg-emerald-600 text-white"><CheckCircle2 className="h-3 w-3" />Disetujui</Badge>;
        case 'Rejected':
            return <Badge variant="destructive" className="gap-1"><XCircle className="h-3 w-3" />Ditolak</Badge>;
        case 'Rescheduled':
            return <Badge variant="secondary" className="gap-1 text-amber-600"><Clock className="h-3 w-3" />Dijadwal Ulang</Badge>;
        case 'Cancelled':
            return <Badge variant="secondary" className="gap-1 text-muted-foreground"><XCircle className="h-3 w-3" />Dibatalkan</Badge>;
        case 'No Show':
            return <Badge variant="outline" className="gap-1 text-red-600"><XCircle className="h-3 w-3" />No Show</Badge>;
        default:
            return <Badge>{status}</Badge>;
    }
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
    {
        title: 'Janji Temu',
        href: '/appointments',
    },
];

export default function AppointmentIndex({ appointments, staff, filters, can }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');
    const [staffFilter, setStaffFilter] = useState(filters.staff_id || 'all');
    const [sortBy, setSortBy] = useState(filters.sort_by || 'scheduled_at');
    const [sortDirection, setSortDirection] = useState(
        filters.sort_direction || 'asc',
    );

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selected, setSelected] = useState<Appointment | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (newOverrides: Partial<AppointmentFilters> = {}) => {
        const currentParams = {
            search: search || undefined,
            status: statusFilter !== 'all' ? statusFilter : undefined,
            staff_id: staffFilter !== 'all' ? staffFilter : undefined,
            sort_by: sortBy,
            sort_direction: sortDirection,
            ...newOverrides,
        };

        router.get('/appointments', currentParams, {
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
        applyFilters({ status: val !== 'all' ? val : undefined });
    };

    const handleStaffChange = (val: string) => {
        setStaffFilter(val);
        applyFilters({ staff_id: val !== 'all' ? val : undefined });
    };

    const handleSortChange = (field: string) => {
        const nextDirection =
            sortBy === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortBy(field);
        setSortDirection(nextDirection);
        applyFilters({ sort_by: field, sort_direction: nextDirection });
    };

    const handleDeleteClick = (appointment: Appointment) => {
        setSelected(appointment);
        setDeleteModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!selected) return;
        setIsDeleting(true);
        router.delete(`/appointments/${selected.id}`, {
            onSuccess: () => {
                setDeleteModalOpen(false);
                setSelected(null);
                toast.success('Janji temu berhasil dihapus.');
            },
            onError: () => toast.error('Gagal menghapus janji temu.'),
            onFinish: () => setIsDeleting(false),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Daftar Janji Temu" />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Daftar Janji Temu</h1>
                        <p className="text-sm text-muted-foreground">Kelola janji temu dan permohonan pertemuan.</p>
                    </div>
                    {can.create && (
                        <Button asChild className="gap-2">
                            <Link href="/appointments/create">
                                <CalendarPlus className="h-4 w-4" />
                                Buat Janji Temu
                            </Link>
                        </Button>
                    )}
                </div>

                <Card>
                    <CardContent className="p-4">
                        <form onSubmit={handleSearchSubmit} className="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <div className="relative flex-1">
                                <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input type="search" placeholder="Cari berdasarkan pengunjung atau keperluan..." value={search} onChange={(e) => setSearch(e.target.value)} className="pl-9" />
                            </div>
                            <div className="flex items-center gap-2">
                                <Select value={statusFilter} onValueChange={handleStatusChange}>
                                    <SelectTrigger className="w-[140px]"><SelectValue placeholder="Status" /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Status</SelectItem>
                                        <SelectItem value="Pending">Menunggu</SelectItem>
                                        <SelectItem value="Approved">Disetujui</SelectItem>
                                        <SelectItem value="Rejected">Ditolak</SelectItem>
                                    </SelectContent>
                                </Select>
                                <Select value={staffFilter} onValueChange={handleStaffChange}>
                                    <SelectTrigger className="w-[160px]"><SelectValue placeholder="Pegawai" /></SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">Semua Pegawai</SelectItem>
                                        {staff.map((s) => (
                                            <SelectItem key={s.id} value={s.id}>{s.name}</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Button type="submit" variant="secondary">Cari</Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                {appointments.data.length === 0 ? (
                    <Card className="flex flex-col items-center justify-center p-12 text-center">
                        <div className="flex h-16 w-16 items-center justify-center rounded-full bg-muted">
                            <Calendar className="h-8 w-8 text-muted-foreground" />
                        </div>
                        <h3 className="mt-4 text-lg font-semibold">Tidak ada janji temu</h3>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {search || statusFilter !== 'all' || staffFilter !== 'all'
                                ? 'Tidak ada data yang sesuai. Coba bersihkan filter.'
                                : 'Buat janji temu pertama untuk memulai.'}
                        </p>
                    </Card>
                ) : (
                    <Card>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b bg-muted/50 text-xs font-medium uppercase text-muted-foreground">
                                    <tr>
                                        <th scope="col" className="px-6 py-3.5">Pengunjung</th>
                                        <th scope="col" className="hidden px-6 py-3.5 md:table-cell">Layanan</th>
                                        <th scope="col" className="hidden px-6 py-3.5 md:table-cell">Pegawai</th>
                                        <th scope="col" className="cursor-pointer px-6 py-3.5 hover:text-foreground" onClick={() => handleSortChange('scheduled_at')}>
                                            <div className="flex items-center gap-1">Jadwal{sortBy === 'scheduled_at' && <span>{sortDirection === 'asc' ? '↑' : '↓'}</span>}</div>
                                        </th>
                                        <th scope="col" className="cursor-pointer px-6 py-3.5 hover:text-foreground" onClick={() => handleSortChange('status')}>
                                            <div className="flex items-center gap-1">Status{sortBy === 'status' && <span>{sortDirection === 'asc' ? '↑' : '↓'}</span>}</div>
                                        </th>
                                        <th scope="col" className="px-6 py-3.5 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {appointments.data.map((a) => (
                                        <tr key={a.id} className="transition-colors hover:bg-muted/40">
                                            <td className="px-6 py-4">
                                                <Link href={`/appointments/${a.id}`} className="font-medium text-foreground hover:underline">{a.visitor?.name}</Link>
                                                {a.purpose && <div className="text-xs text-muted-foreground truncate max-w-[200px]">{a.purpose}</div>}
                                            </td>
                                            <td className="hidden px-6 py-4 text-muted-foreground md:table-cell">{a.service?.code}</td>
                                            <td className="hidden px-6 py-4 text-muted-foreground md:table-cell">{a.staff?.name}</td>
                                            <td className="px-6 py-4 text-muted-foreground">{new Date(a.scheduled_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' })}</td>
                                            <td className="px-6 py-4">{statusBadge(a.status)}</td>
                                            <td className="px-6 py-4 text-right">
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger asChild>
                                                        <Button variant="ghost" size="icon" className="h-8 w-8">
                                                            <MoreHorizontal className="h-4 w-4" />
                                                            <span className="sr-only">Aksi</span>
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        <DropdownMenuItem asChild>
                                                            <Link href={`/appointments/${a.id}`} className="gap-2"><Eye className="h-4 w-4" />Lihat Detail</Link>
                                                        </DropdownMenuItem>
                                                        {can.create && (
                                                            <>
                                                                <DropdownMenuItem asChild>
                                                                    <Link href={`/appointments/${a.id}/edit`} className="gap-2"><Pencil className="h-4 w-4" />Ubah</Link>
                                                                </DropdownMenuItem>
                                                                <DropdownMenuItem onClick={() => handleDeleteClick(a)} className="gap-2 text-destructive focus:text-destructive"><Trash2 className="h-4 w-4" />Hapus</DropdownMenuItem>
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
                        <div className="border-t px-6">
                            <Pagination links={appointments.links} from={appointments.from} to={appointments.to} total={appointments.total} />
                        </div>
                    </Card>
                )}
            </div>

            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Janji Temu"
                description={`Apakah Anda yakin ingin menghapus janji temu dengan "${selected?.visitor?.name}"?`}
                confirmText="Hapus"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AppLayout>
    );
}
