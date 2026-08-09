import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarPlus } from 'lucide-react';
import { useMemo } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/app-layout';
import { filterStaffByService } from '@/lib/appointment-status';
import type { BreadcrumbItem, Service, Staff as StaffType, Visitor } from '@/types';

type Props = { visitors: Visitor[]; staff: StaffType[]; services: Service[] };

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' }, { title: 'Kunjungan', href: '/visits' }, { title: 'Tambah', href: '/visits/create' },
];

export default function VisitCreate({ visitors, staff, services }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        visitor_id: '', appointment_id: '', staff_id: '', service_id: '',
        visit_source: 'Walk-in', institution_name: '', visitor_position: '', institution_type: '', notes: '',
    });

    const filteredStaff = useMemo(
        () => filterStaffByService(staff, data.service_id),
        [staff, data.service_id],
    );

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/visits', { onSuccess: () => toast.success('Kunjungan berhasil dibuat.'), onError: () => toast.error('Periksa kembali formulir.') });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Tambah Kunjungan" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-center gap-4">
                    <Button variant="outline" size="icon" asChild><Link href="/visits"><ArrowLeft className="h-4 w-4" /></Link></Button>
                    <div><h1 className="text-2xl font-bold">Tambah Kunjungan</h1><p className="text-sm text-muted-foreground">Buat kunjungan walk-in atau dari janji temu.</p></div>
                </div>
                <div className="max-w-2xl"><Card><CardHeader><CardTitle className="flex items-center gap-2 text-lg font-semibold"><CalendarPlus className="h-5 w-5 text-primary" />Informasi Kunjungan</CardTitle></CardHeader>
                <CardContent><form onSubmit={handleSubmit} className="space-y-6">
                    <div className="space-y-2"><Label htmlFor="visit_source">Sumber <span className="text-destructive">*</span></Label>
                        <Select value={data.visit_source} onValueChange={(v) => setData('visit_source', v)}>
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent><SelectItem value="Walk-in">Walk-in</SelectItem><SelectItem value="Appointment">Janji Temu</SelectItem></SelectContent>
                        </Select><InputError message={errors.visit_source} />
                    </div>
                    {data.visit_source === 'Appointment' && (
                        <div className="space-y-2"><Label htmlFor="appointment_id">Janji Temu</Label>
                            <Input id="appointment_id" placeholder="ID Janji Temu (opsional)" value={data.appointment_id} onChange={(e) => setData('appointment_id', e.target.value)} />
                            <InputError message={errors.appointment_id} />
                        </div>
                    )}
                    <div className="space-y-2"><Label htmlFor="visitor_id">Pengunjung <span className="text-destructive">*</span></Label>
                        <Select value={data.visitor_id} onValueChange={(v) => setData('visitor_id', v)}>
                            <SelectTrigger><SelectValue placeholder="Pilih pengunjung..." /></SelectTrigger>
                            <SelectContent>{visitors.map((v) => <SelectItem key={v.id} value={v.id}>{v.name}</SelectItem>)}</SelectContent>
                        </Select><InputError message={errors.visitor_id} />
                    </div>
                    <div className="space-y-2"><Label htmlFor="service_id">Layanan <span className="text-destructive">*</span></Label>
                        <Select value={data.service_id} onValueChange={(v) => { setData('service_id', v); setData('staff_id', ''); }}>
                            <SelectTrigger><SelectValue placeholder="Pilih layanan..." /></SelectTrigger>
                            <SelectContent>{services.map((s) => <SelectItem key={s.id} value={s.id}>{s.name}</SelectItem>)}</SelectContent>
                        </Select><InputError message={errors.service_id} />
                    </div>
                    <div className="space-y-2"><Label htmlFor="staff_id">Pegawai <span className="text-destructive">*</span></Label>
                        <Select value={data.staff_id} onValueChange={(v) => setData('staff_id', v)} disabled={!data.service_id}>
                            <SelectTrigger><SelectValue placeholder="Pilih pegawai..." /></SelectTrigger>
                            <SelectContent>
                                {!data.service_id ? (
                                    <div className="px-2 py-4 text-sm text-muted-foreground text-center">Pilih layanan terlebih dahulu.</div>
                                ) : filteredStaff.length === 0 ? (
                                    <div className="px-2 py-4 text-sm text-muted-foreground text-center">Belum ada pegawai yang tersedia untuk layanan ini.</div>
                                ) : (
                                    filteredStaff.map((s) => <SelectItem key={s.id} value={s.id}>{s.name}</SelectItem>)
                                )}
                            </SelectContent>
                        </Select><InputError message={errors.staff_id} />
                    </div>
                    <div className="grid grid-cols-2 gap-4">
                        <div className="space-y-2"><Label htmlFor="institution_name">Institusi</Label><Input id="institution_name" value={data.institution_name} onChange={(e) => setData('institution_name', e.target.value)} /></div>
                        <div className="space-y-2"><Label htmlFor="visitor_position">Jabatan</Label><Input id="visitor_position" value={data.visitor_position} onChange={(e) => setData('visitor_position', e.target.value)} /></div>
                    </div>
                    <div className="flex justify-end gap-3 pt-4 border-t">
                        <Button type="button" variant="outline" asChild><Link href="/visits">Batal</Link></Button>
                        <Button type="submit" disabled={processing}>{processing && <Spinner />}Simpan</Button>
                    </div>
                </form></CardContent></Card></div>
            </div>
        </AppLayout>
    );
}
