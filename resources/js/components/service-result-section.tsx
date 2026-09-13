import { useForm } from '@inertiajs/react';
import { ClipboardCheck } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';

type Props = {
    record: {
        meeting_result: string | null;
        follow_up: string | null;
        follow_up_status: string | null;
        result_recorded_at: string | null;
        result_recorder?: { name: string } | null;
    };
    canRecord: boolean;
    url: string;
};

const empty = 'Belum dicatat';

export function ServiceResultSection({ record, canRecord, url }: Props) {
    const form = useForm({
        meeting_result: record.meeting_result ?? '',
        follow_up: record.follow_up ?? '',
        follow_up_status: record.follow_up_status ?? 'Tidak Ada',
    });

    const submit = (event: React.FormEvent) => {
        event.preventDefault();
        form.put(url, {
            preserveScroll: true,
            onSuccess: () => toast.success('Hasil pelayanan berhasil dicatat.'),
            onError: () => toast.error('Periksa kembali hasil pelayanan.'),
        });
    };

    return (
        <section className="neo-subtle rounded-xl border border-border bg-card p-5">
            <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                <ClipboardCheck className="h-4 w-4 text-primary" />
                Hasil Pelayanan
            </h2>
            {canRecord ? (
                <form onSubmit={submit} className="space-y-4">
                    <div>
                        <Label htmlFor="meeting_result">Hasil Pertemuan</Label>
                        <Textarea id="meeting_result" rows={4} value={form.data.meeting_result} onChange={(event) => form.setData('meeting_result', event.target.value)} className="mt-1" />
                        {form.errors.meeting_result && <p className="mt-1 text-xs text-destructive">{form.errors.meeting_result}</p>}
                    </div>
                    <div>
                        <Label htmlFor="follow_up">Tindak Lanjut</Label>
                        <Textarea id="follow_up" rows={3} value={form.data.follow_up} onChange={(event) => form.setData('follow_up', event.target.value)} className="mt-1" />
                    </div>
                    <div>
                        <Label>Status Tindak Lanjut</Label>
                        <Select value={form.data.follow_up_status} onValueChange={(value) => form.setData('follow_up_status', value)}>
                            <SelectTrigger className="mt-1 w-full"><SelectValue /></SelectTrigger>
                            <SelectContent>
                                {['Tidak Ada', 'Perlu Tindak Lanjut', 'Dalam Proses', 'Selesai'].map((status) => <SelectItem key={status} value={status}>{status}</SelectItem>)}
                            </SelectContent>
                        </Select>
                    </div>
                    <Button type="submit" disabled={form.processing}>Simpan Hasil Pelayanan</Button>
                </form>
            ) : (
                <div className="grid gap-4 sm:grid-cols-2">
                    <Result label="Hasil Pertemuan" value={record.meeting_result} />
                    <Result label="Tindak Lanjut" value={record.follow_up} />
                    <Result label="Status Tindak Lanjut" value={record.follow_up_status} />
                    <Result label="Dicatat Oleh" value={record.result_recorder?.name} />
                    <Result label="Waktu Pencatatan" value={record.result_recorded_at ? `${new Date(record.result_recorded_at).toLocaleString('id-ID', { dateStyle: 'long', timeStyle: 'short', timeZone: 'Asia/Jakarta' })} WIB` : null} />
                </div>
            )}
        </section>
    );
}

function Result({ label, value }: { label: string; value?: string | null }) {
    return <div className="space-y-1"><p className="text-xs font-medium text-muted-foreground">{label}</p><p className="whitespace-pre-wrap text-sm text-foreground">{value || empty}</p></div>;
}
