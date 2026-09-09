import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, CalendarPlus } from 'lucide-react';
import { useMemo } from 'react';
import { DateTimePicker } from '@/components/ui/date-time-picker';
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

const labelClass = 'text-xs font-semibold text-muted-foreground/70 pl-1';
const inputClass =
    'w-full bg-card neo-sunken rounded-xl border px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-ring transition-all';
const errorClass = 'border-destructive/50 focus:ring-destructive/20';

export default function VisitorAppointmentEdit({
    appointment,
    staff,
    services,
    can,
}: Props) {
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

            <div className="mx-auto flex w-full max-w-3xl min-w-0 flex-col p-3 sm:p-6 md:p-8">
                <div className="neo-raised flex-1 rounded-2xl border border-border bg-card p-5 sm:rounded-3xl sm:p-6 md:p-8">
                    {/* Back + header */}
                    <div className="relative mb-6 flex items-start">
                        <div className="relative z-10 -mt-1 -ml-2 shrink-0">
                            <Link
                                href={`/appointments/${appointment.id}`}
                                className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex h-10 w-10 items-center justify-center rounded-full bg-card text-muted-foreground transition-all hover:text-primary focus:ring-2 focus:ring-ring focus:outline-none"
                                aria-label="Kembali ke Detail Janji Temu"
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                        </div>
                        <div className="-ml-8 flex-1 space-y-1 pt-1 pr-2 text-center">
                            <h2 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Ubah Janji Temu
                            </h2>
                            <p className="px-4 text-sm text-muted-foreground">
                                Perbarui jadwal atau informasi janji temu Anda
                                sebelum diverifikasi.
                            </p>
                        </div>
                    </div>

                    <form
                        onSubmit={handleSubmit}
                        className="flex flex-col gap-5"
                    >
                        {/* Layanan */}
                        <div className="grid gap-2">
                            <label htmlFor="service_id" className={labelClass}>
                                Layanan{' '}
                                <span className="text-destructive">*</span>
                            </label>
                            <select
                                id="service_id"
                                value={data.service_id}
                                onChange={(e) =>
                                    handleServiceChange(e.target.value)
                                }
                                disabled={processing}
                                aria-invalid={
                                    errors.service_id ? 'true' : 'false'
                                }
                                className={`${inputClass} ${errors.service_id ? errorClass : 'border-border'}`}
                            >
                                <option value="">Pilih layanan...</option>
                                {services.map((s) => (
                                    <option key={s.id} value={s.id}>
                                        {s.name}
                                    </option>
                                ))}
                            </select>
                            {errors.service_id && (
                                <p className="mt-1 text-sm font-medium text-destructive">
                                    {errors.service_id}
                                </p>
                            )}
                        </div>

                        {/* Pegawai */}
                        <div className="grid gap-2">
                            <label htmlFor="staff_id" className={labelClass}>
                                Pegawai yang Dituju{' '}
                                <span className="text-destructive">*</span>
                            </label>
                            <select
                                id="staff_id"
                                value={data.staff_id}
                                onChange={(e) => {
                                    setData('staff_id', e.target.value);
                                    clearErrors();
                                }}
                                disabled={!data.service_id || processing}
                                aria-invalid={
                                    errors.staff_id ? 'true' : 'false'
                                }
                                className={`${inputClass} ${errors.staff_id ? errorClass : 'border-border'} disabled:cursor-not-allowed disabled:opacity-50`}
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
                                <p className="mt-1 text-sm font-medium text-destructive">
                                    {errors.staff_id}
                                </p>
                            )}
                        </div>

                        {/* Jadwal Pertemuan */}
                        <div className="grid gap-2">
                            <DateTimePicker
                                value={data.scheduled_at}
                                onChange={(val) => {
                                    setData('scheduled_at', val);
                                    clearErrors();
                                }}
                                disabled={processing}
                                error={errors.scheduled_at}
                            />
                        </div>

                        {/* Tujuan */}
                        <div className="grid gap-2">
                            <label htmlFor="purpose" className={labelClass}>
                                Tujuan / Keperluan{' '}
                                <span className="text-xs text-muted-foreground/60">
                                    (Opsional)
                                </span>
                            </label>
                            <input
                                id="purpose"
                                type="text"
                                placeholder="Misal: Konsultasi akademik"
                                value={data.purpose}
                                onChange={(e) =>
                                    setData('purpose', e.target.value)
                                }
                                disabled={processing}
                                className={`${inputClass} border-border`}
                            />
                        </div>

                        {/* Keterangan */}
                        <div className="grid gap-2">
                            <label htmlFor="description" className={labelClass}>
                                Keterangan{' '}
                                <span className="text-xs text-muted-foreground/60">
                                    (Opsional)
                                </span>
                            </label>
                            <textarea
                                id="description"
                                rows={3}
                                placeholder="Detail keperluan..."
                                value={data.description}
                                onChange={(e) =>
                                    setData('description', e.target.value)
                                }
                                disabled={processing}
                                className={`${inputClass} resize-none border-border`}
                            />
                        </div>

                        {/* Actions */}
                        <div className="mt-4 flex flex-col gap-3 sm:flex-row">
                            <Link
                                href={`/appointments/${appointment.id}`}
                                className="neo-raised hover:shadow-neo-subtle active:neo-recessed flex h-[52px] flex-1 items-center justify-center rounded-xl bg-card px-6 text-sm font-semibold tracking-[0.05em] text-muted-foreground transition-all duration-200 hover:text-foreground"
                            >
                                Batal
                            </Link>
                            <button
                                type="submit"
                                disabled={processing}
                                className="neo-raised hover:shadow-neo-subtle active:neo-recessed flex h-[52px] flex-1 items-center justify-center gap-2 rounded-xl bg-primary px-6 text-sm font-semibold tracking-[0.05em] text-primary-foreground transition-all duration-200 hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {processing && <Spinner className="h-4 w-4" />}
                                {processing
                                    ? 'MENYIMPAN...'
                                    : 'SIMPAN PERUBAHAN'}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </VisitorDashboardLayout>
    );
}

VisitorAppointmentEdit.layout = null;
