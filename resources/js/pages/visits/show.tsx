import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Calendar, CheckCircle2, Clock, FileText, Hash, MessageSquare, Pencil, Star, Trash2, Upload, User, Users, XCircle } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, Visit } from '@/types';

function FeedbackForm({ visitId }: { visitId: string }) {
    const { data, setData, post, processing, errors } = useForm({
        rating: 0,
        comment: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(`/visits/${visitId}/feedback`, {
            onSuccess: () => toast.success('Feedback berhasil dikirim. Terima kasih!'),
            onError: () => toast.error('Gagal mengirim feedback.'),
        });
    };

    return (
        <form onSubmit={handleSubmit} className="space-y-4">
            <div>
                <Label className="text-sm">Rating <span className="text-destructive">*</span></Label>
                <div className="flex gap-1 mt-1">
                    {[1, 2, 3, 4, 5].map((star) => (
                        <button key={star} type="button" onClick={() => setData('rating', star)} className="focus:outline-none">
                            <Star className={`h-8 w-8 transition-colors ${star <= data.rating ? 'fill-amber-400 text-amber-400' : 'text-muted hover:text-amber-300'}`} />
                        </button>
                    ))}
                </div>
                {errors.rating && <p className="text-xs text-destructive mt-1">{errors.rating}</p>}
            </div>
            <div>
                <Label htmlFor="comment" className="text-sm">Komentar <span className="text-xs text-muted-foreground">(Opsional)</span></Label>
                <textarea id="comment" rows={3} className="flex w-full rounded-md border px-3 py-2 text-sm mt-1" placeholder="Tulis komentar..." value={data.comment} onChange={(e) => setData('comment', e.target.value)} />
            </div>
            <Button type="submit" disabled={processing || data.rating === 0} className="gap-2">
                {processing && <Spinner />}Kirim Feedback
            </Button>
        </form>
    );
}

type Props = {
    visit: Visit;
    transitions: {
        can_verify: boolean; can_check_in: boolean; can_waiting: boolean;
        can_start_service: boolean; can_complete: boolean;
    };
    can: { update: boolean; delete: boolean };
};

const statusLabel: Record<string, string> = {
    Created: 'Dibuat', Verified: 'Terverifikasi', 'Checked-in': 'Check-in',
    Waiting: 'Menunggu', 'In Service': 'Dalam Layanan', Completed: 'Selesai',
};

export default function VisitShow({ visit, transitions, can }: Props) {
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);
    const letterForm = useForm({ letter: null as File | null });

    const workflow = (action: string) => {
        router.post(`/visits/${visit.id}/${action}`, {}, {
            onSuccess: () => toast.success('Status berhasil diperbarui.'),
            onError: () => toast.error('Transisi tidak diizinkan.'),
        });
    };

    const handleUploadLetter = (e: React.FormEvent) => {
        e.preventDefault();
        letterForm.post(`/visits/${visit.id}/letter`, {
            onSuccess: () => { letterForm.reset(); toast.success('Surat tugas diunggah.'); },
            onError: () => toast.error('Gagal mengunggah.'),
        });
    };
    const handleDeleteLetter = () => {
        router.delete(`/visits/${visit.id}/letter`, {
            onSuccess: () => toast.success('Surat tugas dihapus.'), onError: () => toast.error('Gagal.'),
        });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Dashboard', href: '/dashboard' }, { title: 'Kunjungan', href: '/visits' }, { title: visit.visitor?.name ?? 'Detail', href: `/visits/${visit.id}` }]}>
            <Head title={`Kunjungan - ${visit.visitor?.name}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex items-center gap-4"><Button variant="outline" size="icon" asChild><Link href="/visits"><ArrowLeft className="h-4 w-4" /></Link></Button><div><h1 className="text-2xl font-bold">Kunjungan</h1><p className="text-sm text-muted-foreground">{visit.visitor?.name} — {statusLabel[visit.visit_status] || visit.visit_status}</p></div></div>
                    <div className="flex items-center gap-2">{can.update && <Button variant="outline" asChild className="gap-2"><Link href={`/visits/${visit.id}/edit`}><Pencil className="h-4 w-4" />Ubah</Link></Button>}{can.delete && <Button variant="destructive" onClick={() => setDeleteModalOpen(true)} className="gap-2"><Trash2 className="h-4 w-4" />Hapus</Button>}</div>
                </div>
                <div className="grid gap-6 md:grid-cols-3">
                    <Card className="md:col-span-2"><CardHeader><CardTitle className="text-lg font-semibold">Detail Kunjungan</CardTitle></CardHeader>
                        <CardContent className="space-y-6">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1"><span className="text-xs font-medium uppercase text-muted-foreground">Sumber</span><Badge variant="secondary">{visit.visit_source}</Badge></div>
                                <div className="space-y-1"><span className="text-xs font-medium uppercase text-muted-foreground">Status</span><Badge>{statusLabel[visit.visit_status]}</Badge></div>
                            </div>
                            {visit.institution_name && <div className="border-t pt-4"><span className="text-xs font-medium uppercase text-muted-foreground">Institusi</span><p>{visit.institution_name}</p></div>}
                            {visit.visitor_position && <div className="border-t pt-4"><span className="text-xs font-medium uppercase text-muted-foreground">Jabatan Pengunjung</span><p>{visit.visitor_position}</p></div>}
                            {visit.notes && <div className="border-t pt-4"><span className="text-xs font-medium uppercase text-muted-foreground">Catatan</span><p className="text-sm">{visit.notes}</p></div>}

                            {/* Workflow buttons */}
                            {can.update && (transitions.can_verify || transitions.can_check_in || transitions.can_waiting || transitions.can_start_service || transitions.can_complete) && (
                                <div className="space-y-2 border-t pt-4">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">Aksi</span>
                                    <div className="flex flex-wrap gap-2">
                                        {transitions.can_verify && <Button size="sm" onClick={() => workflow('verify')} className="gap-1"><CheckCircle2 className="h-4 w-4" />Verifikasi</Button>}
                                        {transitions.can_check_in && <Button size="sm" onClick={() => workflow('check-in')} className="gap-1 bg-emerald-600 hover:bg-emerald-700"><CheckCircle2 className="h-4 w-4" />Check-in</Button>}
                                        {transitions.can_waiting && <Button size="sm" variant="secondary" onClick={() => workflow('waiting')} className="gap-1"><Clock className="h-4 w-4" />Mulai Menunggu</Button>}
                                        {transitions.can_start_service && <Button size="sm" onClick={() => workflow('start-service')} className="gap-1 bg-blue-600 hover:bg-blue-700"><CheckCircle2 className="h-4 w-4" />Mulai Pelayanan</Button>}
                                        {transitions.can_complete && <Button size="sm" variant="destructive" onClick={() => workflow('complete')} className="gap-1"><CheckCircle2 className="h-4 w-4" />Selesaikan Kunjungan</Button>}
                                    </div>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                    <Card><CardHeader><CardTitle className="text-base font-semibold">Terkait</CardTitle></CardHeader>
                        <CardContent className="space-y-4 text-sm">
                            {visit.visitor && <div className="flex items-start gap-3"><User className="mt-0.5 h-4 w-4 shrink-0" /><div><Link href={`/visitors/${visit.visitor.id}`} className="font-medium hover:underline">{visit.visitor.name}</Link><p className="text-xs text-muted-foreground">{visit.visitor.phone}</p></div></div>}
                            {visit.staff && <div className="flex items-start gap-3 border-t pt-3"><Users className="mt-0.5 h-4 w-4 shrink-0" /><div><Link href={`/staff/${visit.staff.id}`} className="font-medium hover:underline">{visit.staff.name}</Link></div></div>}
                            {visit.service && <div className="flex items-start gap-3 border-t pt-3"><Hash className="mt-0.5 h-4 w-4 shrink-0" /><div><p className="font-medium">{visit.service.name}</p></div></div>}
                            {visit.appointment && <div className="flex items-start gap-3 border-t pt-3"><Calendar className="mt-0.5 h-4 w-4 shrink-0" /><div><Link href={`/appointments/${visit.appointment.id}`} className="font-medium hover:underline">Janji Temu</Link></div></div>}
                        </CardContent>
                    </Card>
                </div>

                {/* Feedback Section */}
                {visit.visit_status === 'Completed' && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg font-semibold flex items-center gap-2"><MessageSquare className="h-5 w-5 text-primary" />Feedback</CardTitle>
                            <CardDescription>Umpan balik dari pengunjung.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            {(visit as any).feedback ? (
                                <div className="space-y-3">
                                    <div className="flex items-center gap-2">
                                        <span className="text-sm text-muted-foreground">Rating:</span>
                                        <div className="flex gap-0.5">{Array.from({ length: 5 }, (_, i) => <Star key={i} className={`h-5 w-5 ${i < ((visit as any).feedback.rating) ? 'fill-amber-400 text-amber-400' : 'text-muted'}`} />)}</div>
                                        <span className="text-sm font-medium">{((visit as any).feedback.rating)}/5</span>
                                    </div>
                                    {((visit as any).feedback.comment) && (
                                        <div><span className="text-sm text-muted-foreground">Komentar: </span><span className="text-sm">{((visit as any).feedback.comment)}</span></div>
                                    )}
                                    <p className="text-xs text-muted-foreground">Dikirim: {new Date(((visit as any).feedback.submitted_at)).toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' })}</p>
                                </div>
                            ) : (
                                <FeedbackForm visitId={visit.id} />
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* Riwayat Status */}
                <Card><CardHeader><CardTitle className="text-lg font-semibold">Riwayat Status</CardTitle><CardDescription>Log perubahan status kunjungan.</CardDescription></CardHeader>
                    <CardContent>
                        {visit.logs && visit.logs.length > 0 ? (
                            <div className="space-y-3">{visit.logs.map((log) => (
                                <div key={log.id} className="flex gap-3 border-b pb-3 last:border-0">
                                    <div className="w-32 shrink-0 text-xs text-muted-foreground">{new Date(log.created_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}</div>
                                    <div className="flex-1"><div className="flex items-center gap-2"><span className="text-xs px-1.5 py-0.5 rounded bg-muted">{log.previous_status ? (statusLabel[log.previous_status] || log.previous_status) : '—'}</span><span className="text-xs">→</span><span className="text-xs px-1.5 py-0.5 rounded bg-muted">{statusLabel[log.new_status] || log.new_status}</span></div>{log.remarks && <p className="text-xs text-muted-foreground mt-1">{log.remarks}</p>}</div>
                                    <div className="w-24 shrink-0 text-xs text-muted-foreground text-right">{log.actor?.name ?? 'Sistem'}</div>
                                </div>
                            ))}</div>
                        ) : <p className="text-sm text-muted-foreground">Belum ada riwayat.</p>}
                    </CardContent>
                </Card>
            </div>
            <ConfirmationDialog open={deleteModalOpen} onOpenChange={setDeleteModalOpen} title="Hapus Kunjungan" description={`Hapus kunjungan "${visit.visitor?.name}"?`} confirmText="Hapus" variant="destructive" loading={isDeleting} onConfirm={() => { setIsDeleting(true); router.delete(`/visits/${visit.id}`, { onSuccess: () => toast.success('Kunjungan dihapus.'), onFinish: () => setIsDeleting(false) }); }} />
        </AppLayout>
    );
}
