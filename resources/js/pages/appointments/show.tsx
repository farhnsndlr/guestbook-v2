import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Calendar, CheckCircle2, Clock, Hash, Pencil, Trash2, User, Users, XCircle } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { Appointment, BreadcrumbItem } from '@/types';

type Props = {
    appointment: Appointment;
    can: { update: boolean; delete: boolean };
};

const statusBadge = (status: string) => {
    switch (status) {
        case 'Pending': return <Badge variant="secondary" className="gap-1"><Clock className="h-3 w-3" />Menunggu</Badge>;
        case 'Approved': return <Badge variant="default" className="gap-1 bg-emerald-600 text-white"><CheckCircle2 className="h-3 w-3" />Disetujui</Badge>;
        case 'Rejected': return <Badge variant="destructive" className="gap-1"><XCircle className="h-3 w-3" />Ditolak</Badge>;
        case 'Rescheduled': return <Badge variant="secondary" className="gap-1 text-amber-600"><Clock className="h-3 w-3" />Dijadwal Ulang</Badge>;
        case 'Cancelled': return <Badge variant="secondary" className="gap-1 text-muted-foreground"><XCircle className="h-3 w-3" />Dibatalkan</Badge>;
        case 'No Show': return <Badge variant="outline" className="gap-1 text-red-600"><XCircle className="h-3 w-3" />No Show</Badge>;
        default: return <Badge>{status}</Badge>;
    }
};

export default function AppointmentShow({ appointment, can }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Janji Temu', href: '/appointments' },
        { title: appointment.visitor?.name ?? 'Detail', href: `/appointments/${appointment.id}` },
    ];

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/appointments/${appointment.id}`, {
            onSuccess: () => toast.success('Janji temu berhasil dihapus.'),
            onError: () => { toast.error('Gagal menghapus janji temu.'); setIsDeleting(false); },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Janji Temu - ${appointment.visitor?.name}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex items-center gap-4">
                        <Button variant="outline" size="icon" asChild><Link href="/appointments"><ArrowLeft className="h-4 w-4" /><span className="sr-only">Kembali</span></Link></Button>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight">Janji Temu</h1>
                            <p className="text-sm text-muted-foreground">{appointment.visitor?.name}</p>
                        </div>
                    </div>
                    <div className="flex items-center gap-2">
                        {can.update && <Button variant="outline" asChild className="gap-2"><Link href={`/appointments/${appointment.id}/edit`}><Pencil className="h-4 w-4" />Ubah</Link></Button>}
                        {can.delete && <Button variant="destructive" onClick={() => setDeleteModalOpen(true)} className="gap-2"><Trash2 className="h-4 w-4" />Hapus</Button>}
                    </div>
                </div>

                <div className="grid gap-6 md:grid-cols-3">
                    <Card className="md:col-span-2">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg font-semibold"><Calendar className="h-5 w-5 text-primary" />Detail Janji Temu</CardTitle>
                            <CardDescription>Informasi pertemuan dan status terkini.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1"><span className="text-xs font-medium uppercase text-muted-foreground">Status</span><div>{statusBadge(appointment.status)}</div></div>
                                <div className="space-y-1"><span className="text-xs font-medium uppercase text-muted-foreground">Jadwal</span><p className="text-base font-semibold">{new Date(appointment.scheduled_at).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' })}</p></div>
                            </div>

                            {appointment.purpose && <div className="space-y-1 border-t pt-4"><span className="text-xs font-medium uppercase text-muted-foreground">Keperluan</span><p className="text-sm text-foreground">{appointment.purpose}</p></div>}
                            {appointment.description && <div className="space-y-1 border-t pt-4"><span className="text-xs font-medium uppercase text-muted-foreground">Deskripsi</span><p className="text-sm text-foreground">{appointment.description}</p></div>}
                            {appointment.rejection_reason && <div className="space-y-1 border-t pt-4"><span className="text-xs font-medium uppercase text-muted-foreground text-destructive">Alasan Penolakan</span><p className="text-sm text-destructive">{appointment.rejection_reason}</p></div>}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader><CardTitle className="text-base font-semibold">Terkait</CardTitle></CardHeader>
                        <CardContent className="space-y-4 text-sm">
                            {appointment.visitor && (
                                <div className="flex items-start gap-3">
                                    <User className="mt-0.5 h-4 w-4 text-muted-foreground shrink-0" />
                                    <div className="space-y-0.5"><p className="text-xs font-medium text-muted-foreground">Pengunjung</p>
                                        <Link href={`/visitors/${appointment.visitor.id}`} className="text-sm font-medium text-foreground hover:underline">{appointment.visitor.name}</Link>
                                        <p className="text-xs text-muted-foreground">{appointment.visitor.phone}</p>
                                    </div>
                                </div>
                            )}
                            {appointment.staff && (
                                <div className="flex items-start gap-3 border-t pt-3">
                                    <Users className="mt-0.5 h-4 w-4 text-muted-foreground shrink-0" />
                                    <div className="space-y-0.5"><p className="text-xs font-medium text-muted-foreground">Pegawai</p>
                                        <Link href={`/staff/${appointment.staff.id}`} className="text-sm font-medium text-foreground hover:underline">{appointment.staff.name}</Link>
                                    </div>
                                </div>
                            )}
                            {appointment.service && (
                                <div className="flex items-start gap-3 border-t pt-3">
                                    <Hash className="mt-0.5 h-4 w-4 text-muted-foreground shrink-0" />
                                    <div className="space-y-0.5"><p className="text-xs font-medium text-muted-foreground">Layanan</p><p className="text-sm font-medium text-foreground">{appointment.service.name} ({appointment.service.code})</p></div>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
            <ConfirmationDialog open={deleteModalOpen} onOpenChange={setDeleteModalOpen} title="Hapus Janji Temu" description={`Apakah Anda yakin ingin menghapus janji temu dengan "${appointment.visitor?.name}"?`} confirmText="Hapus" variant="destructive" loading={isDeleting} onConfirm={handleConfirmDelete} />
        </AppLayout>
    );
}
