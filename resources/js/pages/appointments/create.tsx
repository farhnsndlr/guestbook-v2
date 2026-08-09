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

type Props = {
    visitors: Visitor[];
    staff: StaffType[];
    services: Service[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Janji Temu', href: '/appointments' },
    { title: 'Buat', href: '/appointments/create' },
];

export default function AppointmentCreate({ visitors, staff, services }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        visitor_id: '',
        staff_id: '',
        service_id: '',
        scheduled_at: '',
        purpose: '',
        description: '',
    });

    const filteredStaff = useMemo(
        () => filterStaffByService(staff, data.service_id),
        [staff, data.service_id],
    );

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/appointments', {
            onSuccess: () => toast.success('Janji temu berhasil dibuat.'),
            onError: () => toast.error('Periksa kembali formulir yang diisi.'),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Buat Janji Temu" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-center gap-4">
                    <Button variant="outline" size="icon" asChild>
                        <Link href="/appointments"><ArrowLeft className="h-4 w-4" /><span className="sr-only">Kembali</span></Link>
                    </Button>
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Buat Janji Temu</h1>
                        <p className="text-sm text-muted-foreground">Jadwalkan pertemuan antara pengunjung dan pegawai.</p>
                    </div>
                </div>
                <div className="max-w-2xl">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg font-semibold"><CalendarPlus className="h-5 w-5 text-primary" />Informasi Janji Temu</CardTitle>
                            <CardDescription>Pilih pengunjung, pegawai, layanan, dan jadwal pertemuan.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleSubmit} className="space-y-6">
                                <div className="space-y-2">
                                    <Label htmlFor="visitor_id">Pengunjung <span className="text-destructive">*</span></Label>
                                    <Select value={data.visitor_id} onValueChange={(val) => setData('visitor_id', val)}>
                                        <SelectTrigger id="visitor_id"><SelectValue placeholder="Pilih pengunjung..." /></SelectTrigger>
                                        <SelectContent>
                                            {visitors.map((v) => <SelectItem key={v.id} value={v.id}>{v.name} ({v.phone})</SelectItem>)}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.visitor_id} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="service_id">Layanan <span className="text-destructive">*</span></Label>
                                    <Select value={data.service_id} onValueChange={(val) => { setData('service_id', val); setData('staff_id', ''); }}>
                                        <SelectTrigger id="service_id"><SelectValue placeholder="Pilih layanan..." /></SelectTrigger>
                                        <SelectContent>
                                            {services.map((s) => <SelectItem key={s.id} value={s.id}>{s.name} ({s.code})</SelectItem>)}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.service_id} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="staff_id">Pegawai <span className="text-destructive">*</span></Label>
                                    <Select value={data.staff_id} onValueChange={(val) => setData('staff_id', val)} disabled={!data.service_id}>
                                        <SelectTrigger id="staff_id"><SelectValue placeholder="Pilih pegawai..." /></SelectTrigger>
                                        <SelectContent>
                                            {!data.service_id ? (
                                                <div className="px-2 py-4 text-sm text-muted-foreground text-center">Pilih layanan terlebih dahulu.</div>
                                            ) : filteredStaff.length === 0 ? (
                                                <div className="px-2 py-4 text-sm text-muted-foreground text-center">Belum ada pegawai yang tersedia untuk layanan ini.</div>
                                            ) : (
                                                filteredStaff.map((s) => <SelectItem key={s.id} value={s.id}>{s.name}</SelectItem>)
                                            )}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.staff_id} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="scheduled_at">Jadwal <span className="text-destructive">*</span></Label>
                                    <Input id="scheduled_at" type="datetime-local" value={data.scheduled_at} onChange={(e) => setData('scheduled_at', e.target.value)} required />
                                    <InputError message={errors.scheduled_at} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="purpose">Keperluan <span className="text-xs text-muted-foreground">(Opsional)</span></Label>
                                    <Input id="purpose" type="text" placeholder="Keperluan singkat pertemuan" value={data.purpose} onChange={(e) => setData('purpose', e.target.value)} />
                                    <InputError message={errors.purpose} />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="description">Deskripsi <span className="text-xs text-muted-foreground">(Opsional)</span></Label>
                                    <textarea id="description" rows={3} className="flex min-h-[80px] w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs placeholder:text-muted-foreground focus-visible:border-ring focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-ring/50" placeholder="Deskripsi detail keperluan..." value={data.description} onChange={(e) => setData('description', e.target.value)} />
                                    <InputError message={errors.description} />
                                </div>

                                <div className="flex items-center justify-end gap-3 pt-4 border-t">
                                    <Button type="button" variant="outline" asChild><Link href="/appointments">Batal</Link></Button>
                                    <Button type="submit" disabled={processing}>{processing && <Spinner />}Simpan</Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
