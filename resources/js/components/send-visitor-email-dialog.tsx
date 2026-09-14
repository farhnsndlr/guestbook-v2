import { useForm } from '@inertiajs/react';
import { Mail } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

type Props = {
    visitorId: string;
    visitorName: string;
    email?: string | null;
    initialSubject?: string;
    context?: { type: 'visit' | 'appointment'; id: string };
};

export function SendVisitorEmailDialog({ visitorId, visitorName, email, initialSubject = 'Tindak Lanjut Layanan Ditdaya', context }: Props) {
    const [open, setOpen] = useState(false);
    const validEmail = email && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email);
    const form = useForm<{ subject: string; message: string; context_type?: 'visit' | 'appointment'; context_id?: string; email?: string }>({ subject: initialSubject, message: '', context_type: context?.type, context_id: context?.id });
    const reason = 'Email pengunjung belum tersedia atau tidak valid';

    const submit = (event: React.FormEvent) => {
        event.preventDefault();

        if (form.processing) {
            return;
        }

        form.post(`/pegawai/pengunjung/${visitorId}/email`, {
            preserveScroll: true,
            onSuccess: () => {
                setOpen(false);
                form.reset('message');
                toast.success('Permintaan pengiriman email selesai diproses.');
            },
        });
    };

    return (
        <div className="min-w-0">
            <Dialog open={open} onOpenChange={(next) => !form.processing && setOpen(next)}>
                <DialogTrigger asChild>
                    <Button disabled={!validEmail} title={!validEmail ? reason : undefined} className="neo-raised active:neo-recessed w-full sm:w-auto" variant="ghost">
                        <Mail className="size-4" /> Kirim Email
                    </Button>
                </DialogTrigger>
                <DialogContent className="neo-subtle max-h-[90dvh] max-w-lg overflow-y-auto rounded-2xl bg-card sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Kirim Email</DialogTitle>
                        <DialogDescription>Kirim pesan langsung kepada {visitorName} melalui mailer aplikasi.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submit} className="space-y-4">
                        <div className="min-w-0 space-y-1.5"><label className="text-sm font-medium">Kepada</label><Input value={email ?? ''} readOnly className="neo-recessed min-w-0 break-all" /></div>
                        <div className="space-y-1.5"><label htmlFor="mail-subject" className="text-sm font-medium">Subjek</label><Input id="mail-subject" value={form.data.subject} onChange={(e) => form.setData('subject', e.target.value)} maxLength={200} className="neo-recessed" autoFocus /><InputError message={form.errors.subject} /></div>
                        <div className="space-y-1.5"><label htmlFor="mail-message" className="text-sm font-medium">Pesan</label><Textarea id="mail-message" value={form.data.message} onChange={(e) => form.setData('message', e.target.value)} maxLength={5000} rows={8} className="neo-recessed resize-y" /><InputError message={form.errors.message || form.errors.email} /></div>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setOpen(false)} disabled={form.processing}>Batal</Button><Button type="submit" disabled={form.processing}>{form.processing ? 'Mengirim…' : 'Kirim'}</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
            {!validEmail && <p className="mt-1 max-w-xs text-xs text-muted-foreground">{reason}</p>}
        </div>
    );
}
