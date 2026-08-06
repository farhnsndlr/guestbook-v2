import { Head, Link, router } from '@inertiajs/react';
import { CheckCircle2, Clock, Eye, MoreHorizontal, Pencil, Plus, Search, Trash2, Users, XCircle } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, PaginatedData, Staff as StaffType, Visit, VisitFilters } from '@/types';

type Props = {
    visits: PaginatedData<Visit>;
    staff: StaffType[];
    filters: VisitFilters;
    can: { create: boolean };
};

const statusLabel: Record<string, string> = {
    Created: 'Dibuat', Verified: 'Terverifikasi', 'Checked-in': 'Check-in',
    Waiting: 'Menunggu', 'In Service': 'Dalam Layanan', Completed: 'Selesai',
};
const sourceLabel: Record<string, string> = { 'Walk-in': 'Walk-in', Appointment: 'Janji Temu' };

const statusBadge = (status: string) => {
    const color = status === 'Completed' ? 'bg-emerald-600 text-white' :
        status === 'In Service' ? 'bg-blue-600 text-white' :
        status === 'Created' ? 'bg-muted' : 'bg-muted';
    return <Badge variant={status === 'Completed' ? 'default' : 'secondary'} className={`gap-1 ${color}`}>{statusLabel[status] || status}</Badge>;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Kunjungan', href: '/visits' },
];

export default function VisitIndex({ visits, staff, filters, can }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.visit_status || 'all');
    const [sourceFilter, setSourceFilter] = useState(filters.visit_source || 'all');
    const [staffFilter, setStaffFilter] = useState(filters.staff_id || 'all');
    const [sortBy, setSortBy] = useState(filters.sort_by || 'created_at');
    const [sortDirection, setSortDirection] = useState(filters.sort_direction || 'desc');

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selected, setSelected] = useState<Visit | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (overrides: Partial<VisitFilters> = {}) => {
        router.get('/visits', {
            search: search || undefined,
            visit_status: statusFilter !== 'all' ? statusFilter : undefined,
            visit_source: sourceFilter !== 'all' ? sourceFilter : undefined,
            staff_id: staffFilter !== 'all' ? staffFilter : undefined,
            sort_by: sortBy, sort_direction: sortDirection, ...overrides,
        }, { preserveState: true, preserveScroll: true, replace: true });
    };

    const handleDelete = (v: Visit) => { setSelected(v); setDeleteModalOpen(true); };
    const handleConfirmDelete = () => {
        if (!selected) return;
        setIsDeleting(true);
        router.delete(`/visits/${selected.id}`, {
            onSuccess: () => { setDeleteModalOpen(false); setSelected(null); toast.success('Kunjungan berhasil dihapus.'); },
            onError: () => toast.error('Gagal menghapus kunjungan.'),
            onFinish: () => setIsDeleting(false),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Daftar Kunjungan" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div><h1 className="text-2xl font-bold tracking-tight">Daftar Kunjungan</h1><p className="text-sm text-muted-foreground">Kelola kunjungan walk-in dan janji temu.</p></div>
                    {can.create && <Button asChild className="gap-2"><Link href="/visits/create"><Plus className="h-4 w-4" />Tambah Kunjungan</Link></Button>}
                </div>
                <Card><CardContent className="p-4">
                    <form onSubmit={(e) => { e.preventDefault(); applyFilters(); }} className="flex flex-col gap-3 sm:flex-row sm:items-center">
                        <div className="relative flex-1"><Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" /><Input type="search" placeholder="Cari..." value={search} onChange={(e) => setSearch(e.target.value)} className="pl-9" /></div>
                        <div className="flex items-center gap-2">
                            <Select value={sourceFilter} onValueChange={(v) => { setSourceFilter(v); applyFilters({ visit_source: v !== 'all' ? v : undefined }); }}>
                                <SelectTrigger className="w-[140px]"><SelectValue placeholder="Sumber" /></SelectTrigger>
                                <SelectContent><SelectItem value="all">Semua</SelectItem><SelectItem value="Walk-in">Walk-in</SelectItem><SelectItem value="Appointment">Janji Temu</SelectItem></SelectContent>
                            </Select>
                            <Select value={statusFilter} onValueChange={(v) => { setStatusFilter(v); applyFilters({ visit_status: v !== 'all' ? v : undefined }); }}>
                                <SelectTrigger className="w-[140px]"><SelectValue placeholder="Status" /></SelectTrigger>
                                <SelectContent>{Object.entries(statusLabel).map(([k, v]) => <SelectItem key={k} value={k}>{v}</SelectItem>)}</SelectContent>
                            </Select>
                            <Button type="submit" variant="secondary">Cari</Button>
                        </div>
                    </form>
                </CardContent></Card>

                {visits.data.length === 0 ? (
                    <Card className="flex flex-col items-center justify-center p-12 text-center">
                        <Users className="h-8 w-8 text-muted-foreground" />
                        <h3 className="mt-4 text-lg font-semibold">Tidak ada kunjungan</h3>
                    </Card>
                ) : (
                    <Card><div className="overflow-x-auto"><table className="w-full text-left text-sm">
                        <thead className="border-b bg-muted/50 text-xs font-medium uppercase text-muted-foreground">
                            <tr><th className="px-6 py-3.5">Pengunjung</th><th className="hidden px-6 py-3.5 md:table-cell">Sumber</th><th className="hidden px-6 py-3.5 md:table-cell">Pegawai</th><th className="hidden px-6 py-3.5 md:table-cell">Institusi</th><th className="px-6 py-3.5">Status</th><th className="px-6 py-3.5 text-right">Aksi</th></tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {visits.data.map((v) => (
                                <tr key={v.id} className="hover:bg-muted/40">
                                    <td className="px-6 py-4"><Link href={`/visits/${v.id}`} className="font-medium hover:underline">{v.visitor?.name}</Link></td>
                                    <td className="hidden px-6 py-4 text-muted-foreground md:table-cell">{sourceLabel[v.visit_source]}</td>
                                    <td className="hidden px-6 py-4 text-muted-foreground md:table-cell">{v.staff?.name}</td>
                                    <td className="hidden px-6 py-4 text-muted-foreground md:table-cell max-w-[150px] truncate">{v.institution_name || '-'}</td>
                                    <td className="px-6 py-4">{statusBadge(v.visit_status)}</td>
                                    <td className="px-6 py-4 text-right">
                                        <DropdownMenu><DropdownMenuTrigger asChild><Button variant="ghost" size="icon" className="h-8 w-8"><MoreHorizontal className="h-4 w-4" /></Button></DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem asChild><Link href={`/visits/${v.id}`} className="gap-2"><Eye className="h-4 w-4" />Lihat Detail</Link></DropdownMenuItem>
                                                {can.create && <DropdownMenuItem asChild><Link href={`/visits/${v.id}/edit`} className="gap-2"><Pencil className="h-4 w-4" />Ubah</Link></DropdownMenuItem>}
                                                {can.create && <DropdownMenuItem onClick={() => handleDelete(v)} className="gap-2 text-destructive"><Trash2 className="h-4 w-4" />Hapus</DropdownMenuItem>}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table></div>
                    <div className="border-t px-6"><Pagination links={visits.links} from={visits.from} to={visits.to} total={visits.total} /></div></Card>
                )}
            </div>
            <ConfirmationDialog open={deleteModalOpen} onOpenChange={setDeleteModalOpen} title="Hapus Kunjungan" description={`Hapus kunjungan "${selected?.visitor?.name}"?`} confirmText="Hapus" variant="destructive" loading={isDeleting} onConfirm={handleConfirmDelete} />
        </AppLayout>
    );
}
