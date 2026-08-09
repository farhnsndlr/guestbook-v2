import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Calendar } from 'lucide-react';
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
import type { BreadcrumbItem, Service, Staff as StaffType, Visit } from '@/types';

type Props = { visit: Visit; staff: StaffType[]; services: Service[] };

export default function VisitEdit({ visit, staff, services }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' }, { title: 'Kunjungan', href: '/visits' },
        { title: visit.visitor?.name ?? 'Detail', href: `/visits/${visit.id}` }, { title: 'Ubah', href: `/visits/${visit.id}/edit` },
    ];

    const { data, setData, put, processing, errors } = useForm({
        staff_id: visit.staff_id, service_id: visit.service_id,
        institution_name: visit.institution_name || '', visitor_position: visit.visitor_position || '',
        institution_type: visit.institution_type || '', notes: visit.notes || '',
    });

    const filteredStaff = useMemo(
        () => filterStaffByService(staff, data.service_id),
        [staff, data.service_id],
    );

    const handleServiceChange = (val: string) => {
        const validStaff = filterStaffByService(staff, val);
        if (data.staff_id && !validStaff.some((s) => s.id === data.staff_id)) {
            setData('staff_id', '');
        }
        setData('service_id', val);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Ubah Kunjungan - ${visit.visitor?.name}`} />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-center gap-4"><Button variant="outline" size="icon" asChild><Link href="/visits"><ArrowLeft className="h-4 w-4" /></Link></Button><div><h1 className="text-2xl font-bold">Ubah Kunjungan</h1></div></div>
                <div className="max-w-2xl"><Card><CardHeader><CardTitle className="flex items-center gap-2"><Calendar className="h-5 w-5 text-primary" />Informasi Kunjungan</CardTitle></CardHeader>
                <CardContent><form onSubmit={(e) => { e.preventDefault(); put(`/visits/${visit.id}`, { onSuccess: () => toast.success('Kunjungan diperbarui.'), onError: () => toast.error('Periksa formulir.') }); }} className="space-y-6">
                    <div className="space-y-2"><Label htmlFor="service_id">Layanan <span className="text-destructive">*</span></Label>
                        <Select value={data.service_id} onValueChange={handleServiceChange}>
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent>{services.map((s) => <SelectItem key={s.id} value={s.id}>{s.name}</SelectItem>)}</SelectContent>
                        </Select><InputError message={errors.service_id} />
                    </div>
                    <div className="space-y-2"><Label htmlFor="staff_id">Pegawai <span className="text-destructive">*</span></Label>
                        <Select value={data.staff_id} onValueChange={(v) => setData('staff_id', v)} disabled={!data.service_id}>
                            <SelectTrigger><SelectValue /></SelectTrigger>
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
                    <div className="space-y-2"><Label htmlFor="notes">Catatan</Label><textarea id="notes" rows={2} className="flex w-full rounded-md border px-3 py-2" value={data.notes} onChange={(e) => setData('notes', e.target.value)} /></div>
                    <div className="flex justify-end gap-3 pt-4 border-t"><Button type="button" variant="outline" asChild><Link href="/visits">Batal</Link></Button><Button type="submit" disabled={processing}>{processing && <Spinner />}Simpan</Button></div>
                </form></CardContent></Card></div>
            </div>
        </AppLayout>
    );
}
