import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Calendar, CheckCircle2, Clock, FileText, Hash, Pencil, Trash2, Upload, User, Users, XCircle } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/app-layout';
import type { Appointment, BreadcrumbItem } from '@/types';

type LogEntry = {
    id: string;
    previous_status: string;
    new_status: string;
    remarks: string | null;
    created_at: string;
    actor?: { id: string | number; name: string } | null;
};

type Props = {
    appointment: Appointment & { logs?: LogEntry[] };
    transitions: {
        can_approve: boolean;
        can_reject: boolean;
        can_cancel: boolean;
        can_reschedule: boolean;
        can_no_show: boolean;
    };
    can: { update: boolean; delete: boolean };
};

const statusLabel: Record<string, string> = {
    Pending: 'Menunggu', Approved: 'Disetujui', Rejected: 'Ditolak',
    Rescheduled: 'Dijadwal Ulang', Cancelled: 'Dibatalkan', 'No Show': 'No Show',
};

const statusBadge = (status: string) => {
    switch (status) {
        case 'Pending': return <Badge variant="secondary" className="gap-1"><Clock className="h-3 w-3" />{statusLabel[status]}</Badge>;
        case 'Approved': return <Badge variant="default" className="gap-1 bg-emerald-600 text-white"><CheckCircle2 className="h-3 w-3" />{statusLabel[status]}</Badge>;
        case 'Rejected': return <Badge variant="destructive" className="gap-1"><XCircle className="h-3 w-3" />{statusLabel[status]}</Badge>;
        case 'Rescheduled': return <Badge variant="secondary" className="gap-1 text-amber-600"><Clock className="h-3 w-3" />{statusLabel[status]}</Badge>;
        case 'Cancelled': return <Badge variant="secondary" className="gap-1 text-muted-foreground"><XCircle className="h-3 w-3" />{statusLabel[status]}</Badge>;
        case 'No Show': return <Badge variant="outline" className="gap-1 text-red-600"><XCircle className="h-3 w-3" />{statusLabel[status]}</Badge>;
        default: return <Badge>{status}</Badge>;
    }
};

export default function AppointmentShow({ appointment, transitions, can }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Janji Temu', href: '/appointments' },
        { title: appointment.visitor?.name ?? 'Detail', href: `/appointments/${appointment.id}` },
    ];

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);
    const [showRejectForm, setShowRejectForm] = useState(false);
    const [showRescheduleForm, setShowRescheduleForm] = useState(false);

    const rejectForm = useForm({ reason: '' });
    const rescheduleForm = useForm({ scheduled_at: appointment.scheduled_at.slice(0, 16), remarks: '' });
    const letterForm = useForm({ letter: null as File | null });

    const handleApprove = () => {
        router.post(`/appointments/${appointment.id}/approve`, {}, {
            onSuccess: () => toast.success('Janji temu disetujui.'),
            onError: () => toast.error('Gagal menyetujui janji temu.'),
        });
    };

    const handleCancel = () => {
        router.post(`/appointments/${appointment.id}/cancel`, {}, {
            onSuccess: () => toast.success('Janji temu dibatalkan.'),
            onError: () => toast.error('Gagal membatalkan janji temu.'),
        });
    };

    const handleMarkNoShow = () => {
        router.post(`/appointments/${appointment.id}/no-show`, {}, {
            onSuccess: () => toast.success('Janji temu ditandai sebagai No Show.'),
            onError: () => toast.error('Gagal menandai janji temu.'),
        });
    };

    const handleUploadLetter = (e: React.FormEvent) => {
        e.preventDefault();
        letterForm.post(`/appointments/${appointment.id}/letter`, {
            onSuccess: () => { letterForm.reset(); toast.success('Surat tugas berhasil diunggah.'); },
            onError: () => toast.error('Gagal mengunggah surat tugas.'),
        });
    };

    const handleDeleteLetter = () => {
        router.delete(`/appointments/${appointment.id}/letter`, {
            onSuccess: () => toast.success('Surat tugas berhasil dihapus.'),
            onError: () => toast.error('Gagal menghapus surat tugas.'),
        });
    };

    const handleReject = (e: React.FormEvent) => {
        e.preventDefault();
        rejectForm.post(`/appointments/${appointment.id}/reject`, {
            onSuccess: () => { setShowRejectForm(false); rejectForm.reset(); toast.success('Janji temu ditolak.'); },
            onError: () => toast.error('Gagal menolak janji temu.'),
        });
    };

    const handleReschedule = (e: React.FormEvent) => {
        e.preventDefault();
        rescheduleForm.post(`/appointments/${appointment.id}/reschedule`, {
            onSuccess: () => { setShowRescheduleForm(false); rescheduleForm.reset(); toast.success('Janji temu dijadwal ulang.'); },
            onError: () => toast.error('Gagal menjadwal ulang janji temu.'),
        });
    };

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

                            {/* Workflow actions */}
                            {can.update && (transitions.can_approve || transitions.can_reject || transitions.can_cancel || transitions.can_reschedule || transitions.can_no_show) && (
                                <div className="space-y-2 border-t pt-4">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">Aksi</span>
                                    <div className="flex flex-wrap gap-2">
                                        {transitions.can_approve && <Button size="sm" onClick={handleApprove} className="gap-1 bg-emerald-600 hover:bg-emerald-700"><CheckCircle2 className="h-4 w-4" />Setujui</Button>}
                                        {transitions.can_reject && <Button size="sm" variant="destructive" onClick={() => setShowRejectForm(!showRejectForm)} className="gap-1"><XCircle className="h-4 w-4" />Tolak</Button>}
                                        {transitions.can_reschedule && <Button size="sm" variant="outline" onClick={() => setShowRescheduleForm(!showRescheduleForm)} className="gap-1"><Clock className="h-4 w-4" />Jadwal Ulang</Button>}
                                        {transitions.can_cancel && <Button size="sm" variant="secondary" onClick={handleCancel} className="gap-1"><XCircle className="h-4 w-4" />Batalkan</Button>}
                                        {transitions.can_no_show && <Button size="sm" variant="outline" onClick={handleMarkNoShow} className="gap-1 text-red-600"><XCircle className="h-4 w-4" />No Show</Button>}
                                    </div>

                                    {showRejectForm && (
                                        <form onSubmit={handleReject} className="mt-3 space-y-2 p-3 border rounded-md">
                                            <Label htmlFor="reason">Alasan Penolakan <span className="text-destructive">*</span></Label>
                                            <Input id="reason" value={rejectForm.data.reason} onChange={(e) => rejectForm.setData('reason', e.target.value)} placeholder="Alasan penolakan..." required />
                                            <div className="flex gap-2">
                                                <Button type="submit" size="sm" variant="destructive" disabled={rejectForm.processing}>{rejectForm.processing && <Spinner />}Kirim</Button>
                                                <Button type="button" size="sm" variant="ghost" onClick={() => setShowRejectForm(false)}>Batal</Button>
                                            </div>
                                        </form>
                                    )}

                                    {showRescheduleForm && (
                                        <form onSubmit={handleReschedule} className="mt-3 space-y-2 p-3 border rounded-md">
                                            <div>
                                                <Label htmlFor="new_schedule">Jadwal Baru <span className="text-destructive">*</span></Label>
                                                <Input id="new_schedule" type="datetime-local" value={rescheduleForm.data.scheduled_at} onChange={(e) => rescheduleForm.setData('scheduled_at', e.target.value)} required />
                                            </div>
                                            <div>
                                                <Label htmlFor="remarks">Catatan</Label>
                                                <Input id="remarks" value={rescheduleForm.data.remarks} onChange={(e) => rescheduleForm.setData('remarks', e.target.value)} placeholder="Alasan penjadwalan ulang..." />
                                            </div>
                                            <div className="flex gap-2">
                                                <Button type="submit" size="sm" disabled={rescheduleForm.processing}>{rescheduleForm.processing && <Spinner />}Simpan</Button>
                                                <Button type="button" size="sm" variant="ghost" onClick={() => setShowRescheduleForm(false)}>Batal</Button>
                                            </div>
                                        </form>
                                    )}
                                </div>
                            )}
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
                    {/* Surat Tugas */}
                    <Card className="mt-6">
                        <CardHeader>
                            <CardTitle className="text-lg font-semibold flex items-center gap-2">
                                <FileText className="h-5 w-5 text-primary" />
                                Surat Tugas
                            </CardTitle>
                            <CardDescription>Surat tugas yang diunggah untuk janji temu ini.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {(appointment as any).assignment_letter ? (
                                <div className="space-y-3">
                                    <div className="flex items-center justify-between border rounded-md px-4 py-3">
                                        <div className="flex items-center gap-3">
                                            <FileText className="h-8 w-8 text-blue-600" />
                                            <div>
                                                <p className="text-sm font-medium">{(appointment as any).assignment_letter.file_name}</p>
                                                <p className="text-xs text-muted-foreground">
                                                    {((appointment as any).assignment_letter.file_size / 1024).toFixed(1)} KB
                                                </p>
                                            </div>
                                        </div>
                                        {can.update && (
                                            <Button variant="ghost" size="sm" onClick={handleDeleteLetter} className="text-destructive hover:text-destructive">
                                                <Trash2 className="h-4 w-4" /> Hapus
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            ) : (
                                <div>
                                    <p className="text-sm text-muted-foreground mb-4">Belum ada surat tugas yang diunggah.</p>
                                    {can.update && (
                                        <form onSubmit={handleUploadLetter} className="space-y-3">
                                            <div>
                                                <Input
                                                    type="file"
                                                    accept=".pdf"
                                                    onChange={(e) => {
                                                        const file = e.target.files?.[0] || null;
                                                        letterForm.setData('letter', file);
                                                    }}
                                                />
                                                {letterForm.errors.letter && (
                                                    <p className="text-xs text-destructive mt-1">{letterForm.errors.letter}</p>
                                                )}
                                            </div>
                                            <Button type="submit" size="sm" disabled={letterForm.processing || !letterForm.data.letter} className="gap-2">
                                                {letterForm.processing && <Spinner />}
                                                <Upload className="h-4 w-4" /> Unggah
                                            </Button>
                                        </form>
                                    )}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {/* Riwayat Janji Temu */}
                <Card>
                    <CardHeader>
                        <CardTitle className="text-lg font-semibold">Riwayat Janji Temu</CardTitle>
                        <CardDescription>Log perubahan status janji temu.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {appointment.logs && appointment.logs.length > 0 ? (
                            <div className="space-y-3">
                                {appointment.logs.map((log) => (
                                    <div key={log.id} className="flex gap-3 items-start border-b pb-3 last:border-0 last:pb-0">
                                        <div className="w-32 shrink-0 text-xs text-muted-foreground">
                                            {new Date(log.created_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}
                                        </div>
                                        <div className="flex-1">
                                            <div className="flex items-center gap-2">
                                                <span className="text-xs px-1.5 py-0.5 rounded bg-muted">{statusLabel[log.previous_status] || log.previous_status}</span>
                                                <span className="text-xs text-muted-foreground">→</span>
                                                <span className="text-xs px-1.5 py-0.5 rounded bg-muted">{statusLabel[log.new_status] || log.new_status}</span>
                                            </div>
                                            {log.remarks && <p className="text-xs text-muted-foreground mt-1">{log.remarks}</p>}
                                        </div>
                                        <div className="w-24 shrink-0 text-xs text-muted-foreground text-right">
                                            {log.actor?.name ?? 'Sistem'}
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">Belum ada riwayat perubahan status.</p>
                        )}
                    </CardContent>
                </Card>
            </div>
            <ConfirmationDialog open={deleteModalOpen} onOpenChange={setDeleteModalOpen} title="Hapus Janji Temu" description={`Apakah Anda yakin ingin menghapus janji temu dengan "${appointment.visitor?.name}"?`} confirmText="Hapus" variant="destructive" loading={isDeleting} onConfirm={handleConfirmDelete} />
        </AppLayout>
    );
}
