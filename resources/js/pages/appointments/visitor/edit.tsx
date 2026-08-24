import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarPlus } from 'lucide-react';
import { useMemo } from 'react';
import { Spinner } from '@/components/ui/spinner';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import { filterStaffByService } from '@/lib/appointment-status';
import type { Appointment, Service, Staff as StaffType } from '@/types';

type Props = {
    appointment: Appointment;
    staff: StaffType[];
    services: Service[];
    can: { update: boolean };
};

const labelClass = 'text-xs font-semibold text-[#404751]/70 pl-1';
const inputClass =
    'w-full bg-[#f0f2f5] neo-sunken rounded-xl border px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-[#067ac1]/20 transition-all';
const errorClass = 'border-red-300 focus:ring-red-500/20';

export default function VisitorAppointmentEdit({ appointment, staff, services, can }: Props) {
    const { data, setData, put, processing, errors, clearErrors } = useForm({
        staff_id: appointment.staff_id,
        service_id: appointment.service_id,
        scheduled_at: appointment.scheduled_at.slice(0, 16),
        purpose: appointment.purpose || '',
        description: appointment.description || '',
    });

    const filteredStaff = useMemo(
        () => filterStaffByService(staff, data.service_id),
        [staff, data.service_id],
    );

    const handleServiceChange = (val: string) => {
        clearErrors();
        const validStaff = filterStaffByService(staff, val);
        if (data.staff_id && !validStaff.some((s) => s.id === data.staff_id)) {
            setData('staff_id', '');
        }
        setData('service_id', val);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        put(`/appointments/${appointment.id}`, { preserveScroll: true });
    };

    // The backend is the authority. can.update (Pending + owner) decides whether
    // this mutation is presented at all; rendering nothing for other statuses.
    if (!can.update) {
        return null;
    }

    return (
        <VisitorDashboardLayout>
            <Head title="Ubah Janji Temu" />

            <div className="w-full min-w-0 max-w-3xl mx-auto flex flex-col p-3 sm:p-6 md:p-8">
                <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-5 sm:p-6 md:p-8 border border-white/40 flex-1">
                    {/* Back + header */}
                    <div className="flex items-start mb-6 relative">
                        <div className="shrink-0 -ml-2 -mt-1 relative z-10">
                            <Link
                                href={`/appointments/${appointment.id}`}
                                className="inline-flex w-10 h-10 items-center justify-center rounded-full bg-[#f0f2f5] text-[#404751] hover:text-[#067ac1] neo-raised hover:shadow-neo-subtle active:neo-recessed transition-all focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30"
                                aria-label="Kembali ke Detail Janji Temu"
                            >
                                <ArrowLeft className="w-4 h-4" />
                            </Link>
                        </div>
                        <div className="flex-1 space-y-1 pt-1 -ml-8 pr-2 text-center">
                            <h2 className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight">
                                Ubah Janji Temu
                            </h2>
                            <p className="text-sm text-[#404751] px-4">
                                Perbarui jadwal atau informasi janji temu Anda sebelum diverifikasi.
                            </p>
                        </div>
                    </div>

                    <form onSubmit={handleSubmit} className="flex flex-col gap-5">
                        {/* Layanan */}
                        <div className="grid gap-2">
                            <label htmlFor="service_id" className={labelClass}>
                                Layanan <span className="text-red-400">*</span>
                            </label>
                            <select
                                id="service_id"
                                value={data.service_id}
                                onChange={(e) => handleServiceChange(e.target.value)}
                                disabled={processing}
                                aria-invalid={errors.service_id ? 'true' : 'false'}
                                className={`${inputClass} ${errors.service_id ? errorClass : 'border-white/40'}`}
                            >
                                <option value="">Pilih layanan...</option>
                                {services.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </select>
                            {errors.service_id && (
                                <p className="text-sm font-medium text-red-500 mt-1">{errors.service_id}</p>
                            )}
                        </div>

                        {/* Pegawai */}
                        <div className="grid gap-2">
                            <label htmlFor="staff_id" className={labelClass}>
                                Pegawai yang Dituju <span className="text-red-400">*</span>
                            </label>
                            <select
                                id="staff_id"
                                value={data.staff_id}
                                onChange={(e) => {
                                    setData('staff_id', e.target.value);
                                    clearErrors();
                                }}
                                disabled={!data.service_id || processing}
                                aria-invalid={errors.staff_id ? 'true' : 'false'}
                                className={`${inputClass} ${errors.staff_id ? errorClass : 'border-white/40'} disabled:opacity-50 disabled:cursor-not-allowed`}
                            >
                                <option value="">
                                    {!data.service_id
                                        ? 'Silakan pilih layanan terlebih dahulu.'
                                        : filteredStaff.length === 0
                                        ? 'Belum ada pegawai yang tersedia untuk layanan ini.'
                                        : 'Pilih pegawai...'}
                                </option>
                                {filteredStaff.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </select>
                            {errors.staff_id && (
                                <p className="text-sm font-medium text-red-500 mt-1">{errors.staff_id}</p>
                            )}
                        </div>

                        {/* Jadwal */}
                        <div className="grid gap-2">
                            <label htmlFor="scheduled_at" className={labelClass}>
                                Jadwal Pertemuan <span className="text-red-400">*</span>
                            </label>
                            <input
                                id="scheduled_at"
                                type="datetime-local"
                                value={data.scheduled_at}
                                onChange={(e) => {
                                    setData('scheduled_at', e.target.value);
                                    clearErrors();
                                }}
                                disabled={processing}
                                aria-invalid={errors.scheduled_at ? 'true' : 'false'}
                                className={`${inputClass} ${errors.scheduled_at ? errorClass : 'border-white/40'}`}
                            />
                            {errors.scheduled_at && (
                                <p className="text-sm font-medium text-red-500 mt-1">{errors.scheduled_at}</p>
                            )}
                        </div>

                        {/* Tujuan */}
                        <div className="grid gap-2">
                            <label htmlFor="purpose" className={labelClass}>
                                Tujuan / Keperluan <span className="text-xs text-[#404751]/40">(Opsional)</span>
                            </label>
                            <input
                                id="purpose"
                                type="text"
                                placeholder="Misal: Konsultasi akademik"
                                value={data.purpose}
                                onChange={(e) => setData('purpose', e.target.value)}
                                disabled={processing}
                                className={`${inputClass} border-white/40`}
                            />
                        </div>

                        {/* Keterangan */}
                        <div className="grid gap-2">
                            <label htmlFor="description" className={labelClass}>
                                Keterangan <span className="text-xs text-[#404751]/40">(Opsional)</span>
                            </label>
                            <textarea
                                id="description"
                                rows={3}
                                placeholder="Detail keperluan..."
                                value={data.description}
                                onChange={(e) => setData('description', e.target.value)}
                                disabled={processing}
                                className={`${inputClass} border-white/40 resize-none`}
                            />
                        </div>

                        {/* Actions */}
                        <div className="mt-4 flex flex-col gap-3 sm:flex-row">
                            <Link
                                href={`/appointments/${appointment.id}`}
                                className="flex-1 flex items-center justify-center h-[52px] px-6 bg-[#f0f2f5] text-[#404751] neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200"
                            >
                                Batal
                            </Link>
                            <button
                                type="submit"
                                disabled={processing}
                                className="flex-1 flex items-center justify-center gap-2 h-[52px] px-6 bg-[#067ac1] text-white neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                {processing && <Spinner className="w-4 h-4" />}
                                {processing ? 'MENYIMPAN...' : 'SIMPAN PERUBAHAN'}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </VisitorDashboardLayout>
    );
}

VisitorAppointmentEdit.layout = null;
