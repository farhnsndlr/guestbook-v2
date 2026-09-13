import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    BriefcaseBusiness,
    CalendarDays,
    Check,
    Circle,
    Clock,
    Search,
    UserRound,
    X,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import { AttendanceStatCard } from '@/components/attendance-stat-card';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { PaginatedData } from '@/types';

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
        logs?: {
            previous_status: AttendanceStatus | null;
            new_status: AttendanceStatus;
            changed_by: string;
            created_at: string;
        }[];
    };
};

type Service = {
    id: string;
    name: string;
};

type Summary = {
    staff_count: number;
    present_count: number;
    absent_count: number;
    unrecorded_count: number;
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
    summary: Summary;
    staff: PaginatedData<Staff>;
    filters: Filters;
    return_to: string;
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

const fieldClass =
    'neo-recessed h-10 w-full rounded-lg border-0 bg-background text-sm focus-visible:ring-primary/20';

export default function StaffAttendanceShow({
    service,
    summary,
    staff,
    filters,
    return_to,
    layout_variant,
}: Props) {
    const [processingStaffId, setProcessingStaffId] = useState<string | null>(
        null,
    );
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? 'all');
    const [loading, setLoading] = useState(false);

    const period =
        filters.mode === 'range'
            ? `${filters.start_date} – ${filters.end_date}`
            : dateLabel(filters.date);

    const queryData = (overrides: Record<string, string | undefined> = {}) => ({
        mode: filters.mode,
        date: filters.date,
        start_date: filters.start_date ?? undefined,
        end_date: filters.end_date ?? undefined,
        search: search || undefined,
        status: status === 'all' ? undefined : status,
        return_to,
        ...overrides,
    });

    const apply = (event?: FormEvent) => {
        event?.preventDefault();
        router.get(
            `/staff-attendances/services/${service.id}`,
            queryData({ staff_page: '1' }),
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    };

    const setAttendance = (person: Staff, nextStatus: AttendanceStatus) => {
        if (
            processingStaffId ||
            person.attendance.status === nextStatus ||
            filters.mode === 'range'
        ) {
            return;
        }

        setProcessingStaffId(person.id);
        const options = {
            preserveScroll: true,
            data: { return_to },
            onSuccess: () =>
                toast.success(`Kehadiran ${person.name} berhasil diperbarui.`),
            onError: () => toast.error('Gagal memperbarui kehadiran pegawai.'),
            onFinish: () => setProcessingStaffId(null),
        };

        if (person.attendance.id) {
            router.patch(
                `/staff-attendances/${person.attendance.id}`,
                { status: nextStatus },
                options,
            );
        } else {
            router.post(
                '/staff-attendances',
                {
                    staff_id: person.id,
                    attendance_date: filters.date,
                    status: nextStatus,
                },
                options,
            );
        }
    };

    const staffRows = staff?.data ?? [];

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title={`Kehadiran - ${service.name}`} />
            <main className="mx-auto flex w-full max-w-5xl min-w-0 flex-col gap-4 p-3 sm:gap-5 sm:p-5 md:p-6">
                <header className="p-1 sm:p-2">
                    <Link
                        href={return_to}
                        preserveScroll
                        className="inline-flex items-center gap-2 text-sm font-semibold text-primary underline-offset-4 hover:underline"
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

                <section className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <AttendanceStatCard
                        value={summary?.staff_count ?? 0}
                        label="Total Pegawai"
                        tone="blue"
                    />
                    <AttendanceStatCard
                        value={summary?.present_count ?? 0}
                        label="Hadir"
                        tone="green"
                    />
                    <AttendanceStatCard
                        value={summary?.absent_count ?? 0}
                        label="Tidak Hadir"
                        tone="red"
                    />
                    <AttendanceStatCard
                        value={summary?.unrecorded_count ?? 0}
                        label="Belum Diabsen"
                        tone="amber"
                    />
                </section>

                <section
                    className={`neo-sunken min-w-0 overflow-hidden rounded-xl bg-background transition-opacity ${loading ? 'opacity-60' : ''}`}
                    aria-busy={loading}
                >
                    <div className="border-b border-border px-4 py-4 sm:px-5">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 className="font-semibold">
                                    Daftar Pegawai
                                </h2>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    {staff?.total ?? 0} pegawai ditemukan
                                </p>
                            </div>
                        </div>
                        <form
                            onSubmit={apply}
                            className="mt-4 flex flex-col gap-3 sm:flex-row"
                        >
                            <label className="relative min-w-0 flex-1">
                                <Search className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    aria-label="Cari nama pegawai"
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Cari nama pegawai..."
                                    className={`${fieldClass} pl-10`}
                                />
                            </label>
                            <div className="w-full sm:w-48">
                                <Select
                                    value={status}
                                    onValueChange={(val) => setStatus(val)}
                                >
                                    <SelectTrigger
                                        aria-label="Status Kehadiran"
                                        className={fieldClass}
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            Semua Status
                                        </SelectItem>
                                        <SelectItem value="present">
                                            Hadir
                                        </SelectItem>
                                        <SelectItem value="absent">
                                            Tidak Hadir
                                        </SelectItem>
                                        <SelectItem value="unrecorded">
                                            Belum Diabsen
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <Button type="submit" className="neo-raised h-10">
                                Cari
                            </Button>
                        </form>
                    </div>

                    {staffRows.length === 0 ? (
                        <div className="px-6 py-14 text-center">
                            <UserRound className="mx-auto size-9 text-muted-foreground/50" />
                            <h3 className="mt-3 font-semibold">
                                Belum Ada Pegawai
                            </h3>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Tidak ada pegawai pada layanan ini sesuai
                                filter.
                            </p>
                        </div>
                    ) : (
                        <div className="divide-y divide-border/60 p-3 sm:p-4">
                            {staffRows.map((person) => (
                                <StaffRow
                                    key={person.id}
                                    staff={person}
                                    serviceName={service.name}
                                    editable={filters.mode === 'daily'}
                                    processing={processingStaffId !== null}
                                    setAttendance={setAttendance}
                                />
                            ))}
                        </div>
                    )}

                    {staff && (
                        <Pagination
                            {...staff}
                            className="border-t border-border p-4"
                        />
                    )}
                </section>
            </main>
        </AdminDashboardLayout>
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
            ? 'text-emerald-700 dark:text-emerald-300'
            : staff.attendance.status === 'absent'
              ? 'text-rose-700 dark:text-rose-300'
              : 'text-amber-700 dark:text-amber-300';
    const StatusIcon =
        staff.attendance.status === 'present'
            ? Check
            : staff.attendance.status === 'absent'
              ? X
              : Circle;

    return (
        <article className="neo-subtle my-2 rounded-xl border border-border bg-card p-4 sm:p-5">
            <div className="flex flex-col gap-4">
                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                    <div className="min-w-0">
                        <h3 className="font-semibold break-words text-foreground">
                            {staff.name}
                        </h3>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Informasi Pegawai
                        </p>
                    </div>
                    <span
                        className={`inline-flex items-center gap-1.5 self-start text-xs font-semibold sm:text-sm ${statusStyle}`}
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
                        <dd className="mt-1 font-medium text-foreground">
                            {staff.position ?? 'Belum tersedia'}
                        </dd>
                    </div>
                    <div>
                        <dt className="flex items-center gap-1.5 text-xs text-muted-foreground">
                            <UserRound className="size-3.5" />
                            Layanan
                        </dt>
                        <dd className="mt-1 font-medium text-foreground">
                            {serviceName}
                        </dd>
                    </div>
                    <div>
                        <dt className="flex items-center gap-1.5 text-xs text-muted-foreground">
                            <CalendarDays className="size-3.5" />
                            Status
                        </dt>
                        <dd className="mt-1 font-medium text-foreground">
                            {statusLabel(staff.attendance.status)}
                        </dd>
                    </div>
                    <div>
                        <dt className="flex items-center gap-1.5 text-xs text-muted-foreground">
                            <Clock className="size-3.5" />
                            Waktu Absen
                        </dt>
                        <dd className="mt-1 font-medium text-foreground">
                            {staff.attendance.recorded_at
                                ? `${timeLabel(staff.attendance.recorded_at)} WIB`
                                : 'Belum tersedia'}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-xs text-muted-foreground">
                            Dicatat oleh
                        </dt>
                        <dd className="mt-1 font-medium text-foreground">
                            {staff.attendance.recorded_by ?? 'Belum tersedia'}
                        </dd>
                    </div>
                </dl>
                {editable && (
                    <div className="flex flex-col gap-2 border-t border-border pt-4 sm:flex-row sm:justify-end">
                        <button
                            type="button"
                            disabled={
                                processing ||
                                staff.attendance.status === 'present'
                            }
                            onClick={() => setAttendance(staff, 'present')}
                            className={`neo-raised inline-flex h-10 items-center justify-center rounded-lg border px-3 text-xs font-semibold transition-colors disabled:opacity-50 ${staff.attendance.status === 'present' ? 'border-emerald-600 bg-emerald-600 text-white dark:border-emerald-500 dark:bg-emerald-500' : 'border-border bg-card text-foreground hover:bg-muted/40'}`}
                        >
                            <Check className="mr-1 inline size-3.5" />
                            Hadir
                        </button>
                        <button
                            type="button"
                            disabled={
                                processing ||
                                staff.attendance.status === 'absent'
                            }
                            onClick={() => setAttendance(staff, 'absent')}
                            className={`neo-raised inline-flex h-10 items-center justify-center rounded-lg border px-3 text-xs font-semibold transition-colors disabled:opacity-50 ${staff.attendance.status === 'absent' ? 'border-rose-600 bg-rose-600 text-white dark:border-rose-500 dark:bg-rose-500' : 'border-border bg-card text-foreground hover:bg-muted/40'}`}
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
