import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ClipboardList, User } from 'lucide-react';
import { useMemo } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { filterStaffByService } from '@/lib/appointment-status';
import type { Service, Staff as StaffType, Visitor } from '@/types';

type Props = { visitors: Visitor[]; staff: StaffType[]; services: Service[]; layout_variant: 'admin' | 'staff' };

export default function VisitCreate({ visitors, staff, services, layout_variant }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        visitor_id: '',
        appointment_id: '',
        staff_id: '',
        service_id: '',
        visit_source: 'Walk-in',
        institution_name: '',
        visitor_position: '',
        institution_type: '',
        notes: '',
    });

    const filteredStaff = useMemo(
        () => filterStaffByService(staff, data.service_id),
        [staff, data.service_id],
    );

    const selectedVisitor = visitors.find((v) => v.id === data.visitor_id);

    const handleServiceChange = (val: string) => {
        const validStaff = filterStaffByService(staff, val);
        if (data.staff_id && !validStaff.some((s) => s.id === data.staff_id)) {
            setData('staff_id', '');
        }
        setData('service_id', val);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/visits', {
            onSuccess: () => toast.success('Kunjungan berhasil dibuat.'),
            onError: () => toast.error('Periksa kembali formulir yang diisi.'),
        });
    };

    const inputClass = 'h-11 w-full rounded-xl border border-white/40 bg-[#f0f2f5] text-sm text-[#0d1c2e] placeholder:text-[#404751]/40';
    const labelClass = 'text-sm font-semibold text-[#404751]';
    const textareaClass = 'w-full rounded-xl border border-white/40 bg-[#f0f2f5] text-sm text-[#0d1c2e] placeholder:text-[#404751]/40 resize-y';

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Tambah Kunjungan" />

            <main className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                {/* Header */}
                <section className="rounded-xl border border-white/40 bg-[#f0f2f5] px-4 py-4 neo-raised">
                    <div className="flex items-center gap-3">
                        <Link
                            href="/visits"
                            aria-label="Kembali ke Kunjungan"
                            className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-white/40 bg-[#f0f2f5] text-[#404751] neo-raised active:neo-recessed hover:text-[#067ac1]"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-[#0d1c2e]">Tambah Kunjungan</h1>
                            <p className="mt-0.5 text-sm text-[#404751]">Buat data kunjungan baru untuk pengunjung.</p>
                        </div>
                    </div>
                </section>

                {/* Form */}
                <form onSubmit={handleSubmit} className="flex flex-col gap-4">
                    {/* Informasi Pengunjung */}
                    <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-[#0d1c2e]">
                            <User className="h-4 w-4 text-[#067ac1]" />
                            Informasi Pengunjung
                        </h2>
                        <div className="space-y-1.5">
                            <Label htmlFor="visitor_id" className={labelClass}>
                                Pengunjung <span className="text-red-500">*</span>
                            </Label>
                            <Select value={data.visitor_id} onValueChange={(val) => setData('visitor_id', val)}>
                                <SelectTrigger id="visitor_id" className={inputClass}>
                                    <SelectValue placeholder="Pilih pengunjung..." />
                                </SelectTrigger>
                                <SelectContent>
                                    {visitors.map((v) => (
                                        <SelectItem key={v.id} value={v.id}>{v.name} ({v.phone})</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={errors.visitor_id} />
                        </div>

                        {selectedVisitor && (
                            <div className="mt-4 flex flex-wrap gap-x-6 gap-y-1 rounded-lg border border-white/40 bg-[#f0f2f5] px-4 py-3 neo-sunken">
                                <p className="text-sm text-[#0d1c2e]"><span className="font-medium text-[#404751]">Nama: </span>{selectedVisitor.name}</p>
                                <p className="text-sm text-[#0d1c2e]"><span className="font-medium text-[#404751]">Instansi: </span>{selectedVisitor.institution_name || '—'}</p>
                                <p className="text-sm text-[#0d1c2e]"><span className="font-medium text-[#404751]">Telepon: </span>{selectedVisitor.phone || '—'}</p>
                            </div>
                        )}
                    </section>

                    {/* Detail Kunjungan */}
                    <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-[#0d1c2e]">
                            <ClipboardList className="h-4 w-4 text-[#067ac1]" />
                            Detail Kunjungan
                        </h2>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="visit_source" className={labelClass}>
                                    Sumber Kunjungan <span className="text-red-500">*</span>
                                </Label>
                                <Select value={data.visit_source} onValueChange={(v) => { setData('visit_source', v); if (v !== 'Appointment') setData('appointment_id', ''); }}>
                                    <SelectTrigger id="visit_source" className={inputClass}>
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="Walk-in">Walk-in</SelectItem>
                                        <SelectItem value="Appointment">Janji Temu</SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.visit_source} />
                            </div>

                            {data.visit_source === 'Appointment' && (
                                <div className="space-y-1.5">
                                    <Label htmlFor="appointment_id" className={labelClass}>
                                        ID Janji Temu <span className="text-xs font-normal text-[#404751]/70">(Opsional)</span>
                                    </Label>
                                    <Input
                                        id="appointment_id"
                                        type="text"
                                        placeholder="ID Janji Temu"
                                        value={data.appointment_id}
                                        onChange={(e) => setData('appointment_id', e.target.value)}
                                        className={inputClass}
                                    />
                                    <InputError message={errors.appointment_id} />
                                </div>
                            )}

                            <div className="space-y-1.5">
                                <Label htmlFor="service_id" className={labelClass}>
                                    Layanan <span className="text-red-500">*</span>
                                </Label>
                                <Select value={data.service_id} onValueChange={handleServiceChange}>
                                    <SelectTrigger id="service_id" className={inputClass}>
                                        <SelectValue placeholder="Pilih layanan..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {services.map((s) => (
                                            <SelectItem key={s.id} value={s.id}>{s.name} ({s.code})</SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.service_id} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="staff_id" className={labelClass}>
                                    Pegawai <span className="text-red-500">*</span>
                                </Label>
                                <Select value={data.staff_id} onValueChange={(val) => setData('staff_id', val)} disabled={!data.service_id}>
                                    <SelectTrigger id="staff_id" className={inputClass}>
                                        <SelectValue placeholder={!data.service_id ? 'Pilih layanan terlebih dahulu.' : 'Pilih pegawai...'} />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {!data.service_id ? (
                                            <div className="px-2 py-4 text-sm text-[#404751] text-center">Pilih layanan terlebih dahulu.</div>
                                        ) : filteredStaff.length === 0 ? (
                                            <div className="px-2 py-4 text-sm text-[#404751] text-center">Belum ada pegawai yang tersedia untuk layanan ini.</div>
                                        ) : (
                                            filteredStaff.map((s) => (
                                                <SelectItem key={s.id} value={s.id}>{s.name}</SelectItem>
                                            ))
                                        )}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.staff_id} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="visitor_position" className={labelClass}>
                                    Jabatan Pengunjung <span className="text-xs font-normal text-[#404751]/70">(Opsional)</span>
                                </Label>
                                <Input
                                    id="visitor_position"
                                    type="text"
                                    placeholder="Jabatan di instansi"
                                    value={data.visitor_position}
                                    onChange={(e) => setData('visitor_position', e.target.value)}
                                    className={inputClass}
                                />
                                <InputError message={errors.visitor_position} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="institution_name" className={labelClass}>
                                    Instansi <span className="text-xs font-normal text-[#404751]/70">(Opsional)</span>
                                </Label>
                                <Input
                                    id="institution_name"
                                    type="text"
                                    placeholder="Nama instansi"
                                    value={data.institution_name}
                                    onChange={(e) => setData('institution_name', e.target.value)}
                                    className={inputClass}
                                />
                                <InputError message={errors.institution_name} />
                            </div>

                            <div className="space-y-1.5 sm:col-span-2">
                                <Label htmlFor="institution_type" className={labelClass}>
                                    Jenis Instansi <span className="text-xs font-normal text-[#404751]/70">(Opsional)</span>
                                </Label>
                                <Input
                                    id="institution_type"
                                    type="text"
                                    placeholder="Jenis instansi"
                                    value={data.institution_type}
                                    onChange={(e) => setData('institution_type', e.target.value)}
                                    className={inputClass}
                                />
                                <InputError message={errors.institution_type} />
                            </div>
                        </div>
                    </section>

                    {/* Catatan */}
                    <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-[#0d1c2e]">
                            <ClipboardList className="h-4 w-4 text-[#067ac1]" />
                            Catatan
                        </h2>
                        <div className="space-y-1.5">
                            <Label htmlFor="notes" className={labelClass}>
                                Catatan <span className="text-xs font-normal text-[#404751]/70">(Opsional)</span>
                            </Label>
                            <Textarea
                                id="notes"
                                placeholder="Catatan kunjungan..."
                                value={data.notes}
                                onChange={(e) => setData('notes', e.target.value)}
                                rows={3}
                                className={textareaClass}
                            />
                            <InputError message={errors.notes} />
                        </div>
                    </section>

                    {/* Actions */}
                    <section className="flex flex-col-reverse items-stretch gap-3 sm:flex-row sm:items-center sm:justify-end">
                        <Link
                            href="/visits"
                            className="inline-flex h-11 items-center justify-center rounded-xl border border-white/40 bg-[#f0f2f5] px-5 text-sm font-medium text-[#404751] neo-raised active:neo-recessed"
                        >
                            Batal
                        </Link>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="h-11 rounded-xl bg-[#067ac1] px-5 text-sm font-medium text-white neo-raised hover:bg-[#067ac1]/90 active:neo-recessed disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            {processing ? <Spinner className="mr-2 h-4 w-4" /> : <ClipboardList className="mr-2 h-4 w-4" />}
                            {processing ? 'Menyimpan...' : 'Tambah Kunjungan'}
                        </Button>
                    </section>
                </form>
            </main>
        </AdminDashboardLayout>
    );
}
