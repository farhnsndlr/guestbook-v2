import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Calendar, CheckCircle2, Clock, Download, FileText, Hash, MessageSquare, Pencil, Star, Trash2, Upload, User, Users, XCircle } from 'lucide-react';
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

import { visitStatusLabel, visitStatusVariant } from '@/lib/visit-status';

type Props = {
    visit: Visit;
    transitions: {
        can_verify: boolean; can_check_in: boolean; can_waiting: boolean;
        can_start_service: boolean; can_complete: boolean;
    };
    can: { update: boolean; delete: boolean };
};

export default function VisitShow({ visit, transitions, can }: Props) {
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    // Workflow dialogs
    const [verifyOpen, setVerifyOpen] = useState(false);
    const [checkInOpen, setCheckInOpen] = useState(false);
    const [waitingOpen, setWaitingOpen] = useState(false);
    const [startOpen, setStartOpen] = useState(false);
    const [completeOpen, setCompleteOpen] = useState(false);

    const { data: wfData, setData: setWfData, post: wfPost, processing: wfProcessing, reset: resetWf } = useForm({ remarks: '' });

    const letterForm = useForm({ letter: null as File | null });

    const workflow = (action: string, successMsg: string, setter: (open: boolean) => void) => {
        wfPost(`/visits/${visit.id}/${action}`, {
            preserveScroll: true,
            onSuccess: () => { setter(false); resetWf(); toast.success(successMsg); },
            onError: () => toast.error('Transisi tidak diizinkan.'),
        });
    };

    const handleUploadLetter = (e: React.FormEvent) => {
        e.preventDefault();
        letterForm.post(`/visits/${visit.id}/letter`, {
            preserveScroll: true,
            onSuccess: () => { letterForm.reset(); toast.success('Surat tugas diunggah.'); },
            onError: () => toast.error('Gagal mengunggah.'),
        });
    };
    const handleDeleteLetter = () => {
        router.delete(`/visits/${visit.id}/letter`, {
            preserveScroll: true,
            onSuccess: () => toast.success('Surat tugas dihapus.'), onError: () => toast.error('Gagal.'),
        });
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Dashboard', href: '/dashboard' }, { title: 'Kunjungan', href: '/visits' }, { title: visit.visitor?.name ?? 'Detail', href: `/visits/${visit.id}` }]}>
            <Head title={`Kunjungan - ${visit.visitor?.name}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex items-center gap-4"><Button variant="outline" size="icon" asChild><Link href="/visits"><ArrowLeft className="h-4 w-4" /></Link></Button><div><h1 className="text-2xl font-bold">Kunjungan</h1><p className="text-sm text-muted-foreground">{visit.visitor?.name} — {visitStatusLabel(visit.visit_status)}</p></div></div>
                    <div className="flex items-center gap-2">{can.update && <Button variant="outline" asChild className="gap-2"><Link href={`/visits/${visit.id}/edit`}><Pencil className="h-4 w-4" />Ubah</Link></Button>}{can.delete && <Button variant="destructive" onClick={() => setDeleteModalOpen(true)} className="gap-2"><Trash2 className="h-4 w-4" />Hapus</Button>}</div>
                </div>
                <div className="grid gap-6 md:grid-cols-3">
                    <Card className="md:col-span-2"><CardHeader><CardTitle className="text-lg font-semibold">Detail Kunjungan</CardTitle></CardHeader>
                        <CardContent className="space-y-6">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1"><span className="text-xs font-medium uppercase text-muted-foreground">Sumber</span><Badge variant="secondary">{visit.visit_source}</Badge></div>
                                <div className="space-y-1"><span className="text-xs font-medium uppercase text-muted-foreground">Status</span><Badge variant={visitStatusVariant(visit.visit_status)}>{visitStatusLabel(visit.visit_status)}</Badge></div>
                            </div>
                            {visit.institution_name && <div className="border-t pt-4"><span className="text-xs font-medium uppercase text-muted-foreground">Institusi</span><p>{visit.institution_name}</p></div>}
                            {visit.visitor_position && <div className="border-t pt-4"><span className="text-xs font-medium uppercase text-muted-foreground">Jabatan Pengunjung</span><p>{visit.visitor_position}</p></div>}
                            {visit.notes && <div className="border-t pt-4"><span className="text-xs font-medium uppercase text-muted-foreground">Catatan</span><p className="text-sm">{visit.notes}</p></div>}

                            {/* Workflow buttons */}
                            {can.update && (transitions.can_verify || transitions.can_check_in || transitions.can_waiting || transitions.can_start_service || transitions.can_complete) && (
                                <div className="space-y-2 border-t pt-4">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">Aksi</span>
                                    <div className="flex flex-wrap gap-2">
                                        {transitions.can_verify && <Button size="sm" onClick={() => setVerifyOpen(true)} className="gap-1"><CheckCircle2 className="h-4 w-4" />Verifikasi</Button>}
                                        {transitions.can_check_in && <Button size="sm" onClick={() => setCheckInOpen(true)} className="gap-1 bg-emerald-600 hover:bg-emerald-700"><CheckCircle2 className="h-4 w-4" />Check-in</Button>}
                                        {transitions.can_waiting && <Button size="sm" variant="secondary" onClick={() => setWaitingOpen(true)} className="gap-1"><Clock className="h-4 w-4" />Mulai Menunggu</Button>}
                                        {transitions.can_start_service && <Button size="sm" onClick={() => setStartOpen(true)} className="gap-1 bg-blue-600 hover:bg-blue-700"><CheckCircle2 className="h-4 w-4" />Mulai Pelayanan</Button>}
                                        {transitions.can_complete && <Button size="sm" variant="destructive" onClick={() => setCompleteOpen(true)} className="gap-1"><CheckCircle2 className="h-4 w-4" />Selesaikan Kunjungan</Button>}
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
                                    <div className="flex-1"><div className="flex items-center gap-2"><span className="text-xs px-1.5 py-0.5 rounded bg-muted">{log.previous_status ? visitStatusLabel(log.previous_status) : '—'}</span><span className="text-xs">→</span><span className="text-xs px-1.5 py-0.5 rounded bg-muted">{visitStatusLabel(log.new_status)}</span></div>{log.remarks && <p className="text-xs text-muted-foreground mt-1">{log.remarks}</p>}</div>
                                    <div className="w-24 shrink-0 text-xs text-muted-foreground text-right">{log.actor?.name ?? 'Sistem'}</div>
                                </div>
                            ))}</div>
                        ) : <p className="text-sm text-muted-foreground">Belum ada riwayat.</p>}
                    </CardContent>
                </Card>
            </div>
            {/* Surat Tugas UI implementation */}
            <Card className="mt-6">
                <CardHeader>
                    <CardTitle className="text-lg font-semibold flex items-center gap-2">
                        <FileText className="h-5 w-5 text-primary" />
                        Surat Tugas
                    </CardTitle>
                </CardHeader>
                <CardContent>
                    {(visit as any).assignment_letter ? (
                        <div className="flex items-center justify-between border rounded-md px-4 py-3">
                            <div className="flex items-center gap-3">
                                <FileText className="h-8 w-8 text-blue-600" />
                                <div>
                                    <p className="text-sm font-medium">{(visit as any).assignment_letter.file_name}</p>
                                    <p className="text-xs text-muted-foreground">{((visit as any).assignment_letter.file_size / 1024).toFixed(1)} KB</p>
                                </div>
                            </div>
                            <div className="flex items-center gap-2">
                                <Button variant="outline" size="sm" asChild className="gap-1">
                                    <a href={`/visits/${visit.id}/letter`}><Download className="h-4 w-4" /> Unduh</a>
                                </Button>
                                {can.update && (
                                    <Button variant="ghost" size="sm" onClick={handleDeleteLetter} className="text-destructive hover:text-destructive gap-1">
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
                                        <Input type="file" accept=".pdf" onChange={(e) => letterForm.setData('letter', e.target.files?.[0] || null)} />
                                        {letterForm.errors.letter && <p className="text-xs text-destructive mt-1">{letterForm.errors.letter}</p>}
                                    </div>
                                    <Button type="submit" size="sm" disabled={letterForm.processing || !letterForm.data.letter} className="gap-2">
                                        {letterForm.processing && <Spinner />}<Upload className="h-4 w-4" /> Unggah
                                    </Button>
                                </form>
                            )}
                        </div>
                    )}
                </CardContent>
            </Card>

            <ConfirmationDialog open={deleteModalOpen} onOpenChange={setDeleteModalOpen} title="Hapus Kunjungan" description={`Hapus kunjungan "${visit.visitor?.name}"?`} confirmText="Hapus" variant="destructive" loading={isDeleting} onConfirm={() => { setIsDeleting(true); router.delete(`/visits/${visit.id}`, { onSuccess: () => toast.success('Kunjungan dihapus.'), onFinish: () => setIsDeleting(false) }); }} />

            {/* Workflow Confirmation Dialogs */}
            <ConfirmationDialog
                open={verifyOpen}
                onOpenChange={setVerifyOpen}
                title="Verifikasi Kunjungan?"
                description={`Apakah Anda yakin ingin memverifikasi kunjungan ini?\n\nPengunjung: ${visit.visitor?.name}\nLayanan: ${visit.service?.name}`}
                confirmText="Verifikasi"
                loading={wfProcessing}
                onConfirm={() => workflow('verify', 'Kunjungan berhasil diverifikasi.', setVerifyOpen)}
            >
                <div className="grid gap-2">
                    <Label htmlFor="remarks-verify">Catatan</Label>
                    <textarea id="remarks-verify" rows={2} className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring" placeholder="Tambahkan catatan (opsional)" value={wfData.remarks} onChange={(e) => setWfData('remarks', e.target.value)} disabled={wfProcessing} />
                </div>
            </ConfirmationDialog>
            <ConfirmationDialog
                open={checkInOpen}
                onOpenChange={setCheckInOpen}
                title="Check-in Pengunjung?"
                description={`Apakah Anda yakin ingin melakukan check-in untuk pengunjung ini?\n\nPengunjung: ${visit.visitor?.name}\nLayanan: ${visit.service?.name}`}
                confirmText="Check-in"
                loading={wfProcessing}
                onConfirm={() => workflow('check-in', 'Pengunjung berhasil melakukan check-in.', setCheckInOpen)}
            >
                <div className="grid gap-2">
                    <Label htmlFor="remarks-check-in">Catatan</Label>
                    <textarea id="remarks-check-in" rows={2} className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring" placeholder="Tambahkan catatan (opsional)" value={wfData.remarks} onChange={(e) => setWfData('remarks', e.target.value)} disabled={wfProcessing} />
                </div>
            </ConfirmationDialog>
            <ConfirmationDialog
                open={waitingOpen}
                onOpenChange={setWaitingOpen}
                title="Masukkan ke Antrean?"
                description={`Apakah Anda yakin ingin memasukkan pengunjung ini ke antrean?\n\nPengunjung: ${visit.visitor?.name}\nLayanan: ${visit.service?.name}`}
                confirmText="Masukkan ke Antrean"
                loading={wfProcessing}
                onConfirm={() => workflow('waiting', 'Pengunjung berhasil dimasukkan ke antrean.', setWaitingOpen)}
            >
                <div className="grid gap-2">
                    <Label htmlFor="remarks-waiting">Catatan</Label>
                    <textarea id="remarks-waiting" rows={2} className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring" placeholder="Tambahkan catatan (opsional)" value={wfData.remarks} onChange={(e) => setWfData('remarks', e.target.value)} disabled={wfProcessing} />
                </div>
            </ConfirmationDialog>
            <ConfirmationDialog
                open={startOpen}
                onOpenChange={setStartOpen}
                title="Mulai Melayani Pengunjung?"
                description={`Apakah Anda yakin ingin mulai melayani pengunjung ini?\n\nPengunjung: ${visit.visitor?.name}\nLayanan: ${visit.service?.name}`}
                confirmText="Mulai Melayani"
                loading={wfProcessing}
                onConfirm={() => workflow('start-service', 'Pelayanan berhasil dimulai.', setStartOpen)}
            >
                <div className="grid gap-2">
                    <Label htmlFor="remarks-start">Catatan</Label>
                    <textarea id="remarks-start" rows={2} className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring" placeholder="Tambahkan catatan (opsional)" value={wfData.remarks} onChange={(e) => setWfData('remarks', e.target.value)} disabled={wfProcessing} />
                </div>
            </ConfirmationDialog>
            <ConfirmationDialog
                open={completeOpen}
                onOpenChange={setCompleteOpen}
                title="Selesaikan Kunjungan?"
                description={`Apakah Anda yakin ingin menyelesaikan kunjungan ini?\n\nPengunjung: ${visit.visitor?.name}\nLayanan: ${visit.service?.name}`}
                confirmText="Selesaikan Kunjungan"
                variant="default"
                loading={wfProcessing}
                onConfirm={() => workflow('complete', 'Kunjungan berhasil diselesaikan.', setCompleteOpen)}
            >
                <div className="grid gap-2">
                    <Label htmlFor="remarks-complete">Catatan</Label>
                    <textarea id="remarks-complete" rows={2} className="flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-sm placeholder:text-muted-foreground focus-visible:outline-none focus-visible:ring-1 focus-visible:ring-ring" placeholder="Tambahkan catatan (opsional)" value={wfData.remarks} onChange={(e) => setWfData('remarks', e.target.value)} disabled={wfProcessing} />
                </div>
            </ConfirmationDialog>
        </AppLayout>
    );
}
