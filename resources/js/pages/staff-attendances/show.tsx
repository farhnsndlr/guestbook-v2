import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    BriefcaseBusiness,
    CalendarDays,
    Check,
    Circle,
    Clock,
    UserRound,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';

type AttendanceStatus = 'present' | 'absent';
type Staff = {
    id: string;
    name: string;
    position: string | null;
    attendance: {
        id: string | null;
        status: AttendanceStatus | null;
        recorded_at: string | null;
        recorded_by: string | null;
        updated_by: string | null;
    };
};
type Service = {
    id: string;
    name: string;
    staff_count: number;
    present_count: number;
    absent_count: number;
    unrecorded_count: number;
    staff: Staff[];
};
type Filters = {
    mode: 'daily' | 'range';
    date: string;
    start_date: string | null;
    end_date: string | null;
    search: string | null;
    service_id: string | null;
    status: string | null;
};
type Props = {
    service: Service;
    filters: Filters;
    layout_variant: 'admin' | 'front_office';
};

const dateLabel = (date: string) =>
    new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        weekday: 'long',
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    }).format(new Date(`${date}T00:00:00+07:00`));
const timeLabel = (date: string) =>
    new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        hour: '2-digit',
        minute: '2-digit',
    }).format(new Date(date));
const statusLabel = (status: AttendanceStatus | null) =>
    status === 'present'
        ? 'Hadir'
        : status === 'absent'
          ? 'Tidak Hadir'
          : 'Belum Diabsen';

export default function StaffAttendanceShow({
    service,
    filters,
    layout_variant,
}: Props) {
    const [processingStaffId, setProcessingStaffId] = useState<string | null>(
        null,
    );
    const [loading, setLoading] = useState(false);
    const query = new URLSearchParams(
        Object.entries(filters).filter(
            (entry): entry is [string, string] =>
                typeof entry[1] === 'string' && entry[1] !== '',
        ),
    );
    const period =
        filters.mode === 'range'
            ? `${filters.start_date} – ${filters.end_date}`
            : dateLabel(filters.date);
    const setAttendance = (staff: Staff, status: AttendanceStatus) => {
        if (
            processingStaffId ||
            staff.attendance.status === status ||
            filters.mode === 'range'
        )
            return;
        setProcessingStaffId(staff.id);
        const options = {
            preserveScroll: true,
            onSuccess: () =>
                toast.success(`Kehadiran ${staff.name} berhasil diperbarui.`),
            onError: () => toast.error('Gagal memperbarui kehadiran pegawai.'),
            onFinish: () => setProcessingStaffId(null),
        };
        staff.attendance.id
            ? router.patch(
                  `/staff-attendances/${staff.attendance.id}`,
                  { status },
                  options,
              )
            : router.post(
                  '/staff-attendances',
                  { staff_id: staff.id, attendance_date: filters.date, status },
                  options,
              );
    };

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title={`Kehadiran - ${service.name}`} />
            <main className="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-5 p-3 sm:p-5 md:p-6">
                <header className="p-1 sm:p-2">
                    <Link
                        href={`/staff-attendances?${query}`}
                        onStart={() => setLoading(true)}
                        className="inline-flex items-center gap-2 text-sm font-semibold text-primary"
                    >
                        <ArrowLeft className="size-4" />
                        Kehadiran Pegawai
                    </Link>
                    <h1 className="mt-4 text-xl font-bold tracking-tight sm:text-2xl">
                        {service.name}
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Status Kehadiran ·{' '}
                        <span className="capitalize">{period}</span>
                    </p>
                </header>

                {loading ? (
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        {Array.from({ length: 4 }, (_, index) => (
                            <div
                                key={index}
                                className="h-20 animate-pulse rounded-xl bg-muted"
                            />
                        ))}
                    </div>
                ) : (
                    <section className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        <Summary value={service.staff_count} label="Pegawai" />
                        <Summary
                            value={service.present_count}
                            label="Hadir"
                            tone="text-emerald-600"
                        />
                        <Summary
                            value={service.absent_count}
                            label="Tidak Hadir"
                            tone="text-rose-600"
                        />
                        <Summary
                            value={service.unrecorded_count}
                            label="Belum Diabsen"
                            tone="text-amber-700"
                        />
                    </section>
                )}

                <section>
                    <div className="mb-3">
                        <h2 className="font-semibold">Daftar Pegawai</h2>
                        <p className="text-xs text-muted-foreground">
                            Status, waktu absensi, dan pencatat kehadiran.
                        </p>
                    </div>
                    {service.staff.length === 0 ? (
                        <div className="neo-sunken rounded-2xl bg-card p-10 text-center">
                            <UserRound className="mx-auto size-9 text-muted-foreground/50" />
                            <h3 className="mt-3 font-semibold">
                                Belum Ada Pegawai
                            </h3>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Belum ada pegawai pada layanan ini.
                            </p>
                        </div>
                    ) : (
                        <div className="space-y-3">
                            {service.staff.map((staff) => (
                                <StaffRow
                                    key={staff.id}
                                    staff={staff}
                                    serviceName={service.name}
                                    editable={filters.mode === 'daily'}
                                    processing={processingStaffId !== null}
                                    setAttendance={setAttendance}
                                />
                            ))}
                        </div>
                    )}
                </section>
            </main>
        </AdminDashboardLayout>
    );
}

function Summary({
    value,
    label,
    tone = '',
}: {
    value: number;
    label: string;
    tone?: string;
}) {
    return (
        <article className="neo-subtle rounded-2xl bg-card p-4">
            <strong className={`block text-xl tabular-nums ${tone}`}>
                {value}
            </strong>
            <span className="text-xs text-muted-foreground">{label}</span>
        </article>
    );
}
function StaffRow({
    staff,
    serviceName,
    editable,
    processing,
    setAttendance,
}: {
    staff: Staff;
    serviceName: string;
    editable: boolean;
    processing: boolean;
    setAttendance: (staff: Staff, status: AttendanceStatus) => void;
}) {
    const statusStyle =
        staff.attendance.status === 'present'
            ? 'text-emerald-700'
            : staff.attendance.status === 'absent'
              ? 'text-rose-700'
              : 'text-amber-700';
    const StatusIcon =
        staff.attendance.status === 'present'
            ? Check
            : staff.attendance.status === 'absent'
              ? X
              : Circle;
    return (
        <article className="neo-subtle rounded-2xl bg-card p-4 sm:p-5">
            <div className="flex flex-col gap-4">
                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                    <div className="min-w-0">
                        <h3 className="font-semibold">{staff.name}</h3>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Informasi Pegawai
                        </p>
                    </div>
                    <span
                        className={`inline-flex items-center gap-1.5 self-start text-sm font-semibold ${statusStyle}`}
                    >
                        <StatusIcon className="size-4" />
                        {statusLabel(staff.attendance.status)}
                    </span>
                </div>
                <dl className="grid gap-3 border-t border-border pt-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <dt className="flex items-center gap-1.5 text-xs text-muted-foreground">
                            <BriefcaseBusiness className="size-3.5" />
                            Jabatan
                        </dt>
                        <dd className="mt-1 font-medium">
                            {staff.position ?? 'Belum tersedia'}
                        </dd>
                    </div>
                    <div>
                        <dt className="flex items-center gap-1.5 text-xs text-muted-foreground">
                            <UserRound className="size-3.5" />
                            Layanan
                        </dt>
                        <dd className="mt-1 font-medium">{serviceName}</dd>
                    </div>
                    <div>
                        <dt className="flex items-center gap-1.5 text-xs text-muted-foreground">
                            <CalendarDays className="size-3.5" />
                            Status
                        </dt>
                        <dd className="mt-1 font-medium">
                            {statusLabel(staff.attendance.status)}
                        </dd>
                    </div>
                    <div>
                        <dt className="flex items-center gap-1.5 text-xs text-muted-foreground">
                            <Clock className="size-3.5" />
                            Waktu Absen
                        </dt>
                        <dd className="mt-1 font-medium">
                            {staff.attendance.recorded_at
                                ? `${timeLabel(staff.attendance.recorded_at)} WIB`
                                : 'Belum tersedia'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-xs text-muted-foreground">
                            Dicatat oleh
                        </dt>
                        <dd className="mt-1 font-medium">
                            {staff.attendance.recorded_by ?? 'Belum tersedia'}
                        </dd>
                    </div>
                </dl>
                {editable && (
                    <div className="flex flex-col gap-2 border-t border-border pt-4 sm:flex-row sm:justify-end">
                        <button
                            disabled={
                                processing ||
                                staff.attendance.status === 'present'
                            }
                            onClick={() => setAttendance(staff, 'present')}
                            className={`h-10 rounded-lg border px-3 text-xs font-semibold disabled:opacity-50 ${staff.attendance.status === 'present' ? 'border-emerald-600 bg-emerald-600 text-white' : ''}`}
                        >
                            <Check className="mr-1 inline size-3.5" />
                            Hadir
                        </button>
                        <button
                            disabled={
                                processing ||
                                staff.attendance.status === 'absent'
                            }
                            onClick={() => setAttendance(staff, 'absent')}
                            className={`h-10 rounded-lg border px-3 text-xs font-semibold disabled:opacity-50 ${staff.attendance.status === 'absent' ? 'border-rose-600 bg-rose-600 text-white' : ''}`}
                        >
                            <X className="mr-1 inline size-3.5" />
                            Tidak Hadir
                        </button>
                    </div>
                )}
            </div>
        </article>
    );
}
