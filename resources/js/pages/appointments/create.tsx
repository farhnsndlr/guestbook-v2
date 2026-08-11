import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarDays, CalendarPlus, User } from 'lucide-react';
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

type Props = {
    visitors: Visitor[];
    staff: StaffType[];
    services: Service[];
    layout_variant: 'admin' | 'staff';
};

export default function AppointmentCreate({ visitors, staff, services, layout_variant }: Props) {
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

    const selectedVisitor = visitors.find((v) => v.id === data.visitor_id);

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post('/appointments', {
            onSuccess: () => toast.success('Janji temu berhasil dibuat.'),
            onError: () => toast.error('Periksa kembali formulir yang diisi.'),
        });
    };

    const inputClass = 'h-11 w-full rounded-xl border border-white/40 bg-[#f0f2f5] text-sm text-[#0d1c2e] placeholder:text-[#404751]/40';
    const labelClass = 'text-sm font-semibold text-[#404751]';
    const textareaClass = 'w-full rounded-xl border border-white/40 bg-[#f0f2f5] text-sm text-[#0d1c2e] placeholder:text-[#404751]/40 resize-y';

    return (
        <AdminDashboardLayout>
            <Head title="Tambah Janji Temu" />

            <main className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                {/* Header */}
                <section className="rounded-xl border border-white/40 bg-[#f0f2f5] px-4 py-4 neo-raised">
                    <div className="flex items-center gap-3">
                        <Link
                            href="/appointments"
                            aria-label="Kembali ke Janji Temu"
                            className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-white/40 bg-[#f0f2f5] text-[#404751] neo-raised active:neo-recessed hover:text-[#067ac1]"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-[#0d1c2e]">Tambah Janji Temu</h1>
                            <p className="mt-0.5 text-sm text-[#404751]">Buat janji temu baru untuk pengunjung.</p>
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
                                        <SelectItem key={v.id} value={v.id}>
                                            {v.name} ({v.phone})
                                        </SelectItem>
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

                    {/* Detail Janji Temu */}
                    <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-[#0d1c2e]">
                            <CalendarDays className="h-4 w-4 text-[#067ac1]" />
                            Detail Janji Temu
                        </h2>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="service_id" className={labelClass}>
                                    Layanan <span className="text-red-500">*</span>
                                </Label>
                                <Select value={data.service_id} onValueChange={(val) => { setData('service_id', val); setData('staff_id', ''); }}>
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
                        </div>
                    </section>

                    {/* Jadwal & Keterangan */}
                    <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-[#0d1c2e]">
                            <CalendarPlus className="h-4 w-4 text-[#067ac1]" />
                            Jadwal &amp; Keterangan
                        </h2>
                        <div className="space-y-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="scheduled_at" className={labelClass}>
                                    Jadwal <span className="text-red-500">*</span>
                                </Label>
                                <Input
                                    id="scheduled_at"
                                    type="datetime-local"
                                    value={data.scheduled_at}
                                    onChange={(e) => setData('scheduled_at', e.target.value)}
                                    className={inputClass}
                                />
                                <InputError message={errors.scheduled_at} />
                            </div>
                            <div className="space-y-1.5">
                                <Label htmlFor="purpose" className={labelClass}>
                                    Tujuan <span className="text-xs font-normal text-[#404751]/70">(Opsional)</span>
                                </Label>
                                <Input
                                    id="purpose"
                                    type="text"
                                    placeholder="Tujuan singkat janji temu"
                                    value={data.purpose}
                                    onChange={(e) => setData('purpose', e.target.value)}
                                    className={inputClass}
                                />
                                <InputError message={errors.purpose} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="description" className={labelClass}>
                                    Keterangan <span className="text-xs font-normal text-[#404751]/70">(Opsional)</span>
                                </Label>
                                <Textarea
                                    id="description"
                                    placeholder="Keterangan detail keperluan..."
                                    value={data.description}
                                    onChange={(e) => setData('description', e.target.value)}
                                    rows={3}
                                    className={textareaClass}
                                />
                                <InputError message={errors.description} />
                            </div>
                        </div>
                    </section>

                    {/* Actions */}
                    <section className="flex flex-col-reverse items-stretch gap-3 sm:flex-row sm:items-center sm:justify-end">
                        <Link
                            href="/appointments"
                            className="inline-flex h-11 items-center justify-center rounded-xl border border-white/40 bg-[#f0f2f5] px-5 text-sm font-medium text-[#404751] neo-raised active:neo-recessed"
                        >
                            Batal
                        </Link>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="h-11 rounded-xl bg-[#067ac1] px-5 text-sm font-medium text-white neo-raised hover:bg-[#067ac1]/90 active:neo-recessed disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            {processing ? <Spinner className="mr-2 h-4 w-4" /> : <CalendarPlus className="mr-2 h-4 w-4" />}
                            {processing ? 'Menyimpan...' : 'Tambah Janji Temu'}
                        </Button>
                    </section>
                </form>
            </main>
        </AdminDashboardLayout>
    );
}
