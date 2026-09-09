import { Head, router } from '@inertiajs/react';
import type {
    UserCheck} from 'lucide-react';
import {
    Check,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Clock3,
    History,
    Search,
    Users,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { toast } from 'sonner';
import { DatePicker } from '@/components/ui/date-time-picker';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';

type AttendanceStatus = 'present' | 'absent';
type AttendanceFilter = 'all' | AttendanceStatus | 'unrecorded';
type Person = { id: number; name: string };
type Position = { id: string; name: string };
type Service = { id: string; code: string; name: string };
type StaffAttendanceLog = {
    previous_status: AttendanceStatus | null;
    new_status: AttendanceStatus;
    changed_by: Person;
    created_at: string;
};
type StaffAttendance = {
    id: string | null;
    status: AttendanceStatus | null;
    recorded_at: string | null;
    recorded_by: Person | null;
    updated_by: Person | null;
    logs: StaffAttendanceLog[];
};
type Staff = {
    id: string;
    name: string;
    position: Position | null;
    services: Service[];
    attendance: StaffAttendance;
};
type Props = {
    date: string;
    staff: Staff[];
    layout_variant: 'admin' | 'front_office';
};

const staffPerPage = 6;
const statusLabel = (status: AttendanceStatus | null) =>
    status === 'present'
        ? 'Hadir'
        : status === 'absent'
          ? 'Tidak Hadir'
          : 'Belum Diabsen';
const dateValue = (date: string) => new Date(`${date}T00:00:00+07:00`);
const toDateString = (date: Date) =>
    new Intl.DateTimeFormat('en-CA', {
        timeZone: 'Asia/Jakarta',
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(date);
const readableDate = (date: string) =>
    new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        weekday: 'long',
        day: '2-digit',
        month: 'long',
        year: 'numeric',
    }).format(dateValue(date));
const readableTime = (date: string) =>
    new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(date));

export default function StaffAttendanceIndex({
    date,
    staff,
    layout_variant,
}: Props) {
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState<AttendanceFilter>('all');
    const [serviceFilter, setServiceFilter] = useState('all');
    const [currentPage, setCurrentPage] = useState(1);
    const [processingStaffId, setProcessingStaffId] = useState<string | null>(
        null,
    );
    const [historyStaff, setHistoryStaff] = useState<Staff | null>(null);

    const counts = useMemo(
        () => ({
            present: staff.filter(
                (item) => item.attendance.status === 'present',
            ).length,
            absent: staff.filter((item) => item.attendance.status === 'absent')
                .length,
            unrecorded: staff.filter((item) => item.attendance.status === null)
                .length,
        }),
        [staff],
    );

    const services = useMemo(
        () =>
            Array.from(
                new Map(
                    staff
                        .flatMap((item) => item.services)
                        .map((service) => [service.id, service]),
                ).values(),
            ).sort((left, right) =>
                left.name.localeCompare(right.name, 'id-ID'),
            ),
        [staff],
    );

    const visibleStaff = useMemo(
        () =>
            staff
                .filter((item) => {
                    const matchesSearch = item.name
                        .toLocaleLowerCase('id-ID')
                        .includes(search.trim().toLocaleLowerCase('id-ID'));
                    const matchesService =
                        serviceFilter === 'all' ||
                        item.services.some(
                            (service) => service.id === serviceFilter,
                        );
                    const matchesStatus =
                        filter === 'all' ||
                        (filter === 'unrecorded'
                            ? item.attendance.status === null
                            : item.attendance.status === filter);

                    return matchesSearch && matchesService && matchesStatus;
                })
                .sort((left, right) => {
                    const leftService =
                        [...left.services].sort((a, b) =>
                            a.name.localeCompare(b.name, 'id-ID'),
                        )[0]?.name ?? '';
                    const rightService =
                        [...right.services].sort((a, b) =>
                            a.name.localeCompare(b.name, 'id-ID'),
                        )[0]?.name ?? '';

                    return (
                        leftService.localeCompare(rightService, 'id-ID') ||
                        left.name.localeCompare(right.name, 'id-ID')
                    );
                }),
        [filter, search, serviceFilter, staff],
    );

    const totalPages = Math.ceil(visibleStaff.length / staffPerPage);
    const displayedStaff = visibleStaff.slice(
        (currentPage - 1) * staffPerPage,
        currentPage * staffPerPage,
    );

    useEffect(() => {
        setCurrentPage(1);
    }, [date, filter, search, serviceFilter]);

    useEffect(() => {
        setCurrentPage((page) => Math.min(page, Math.max(totalPages, 1)));
    }, [totalPages]);

    const resetFilters = () => {
        setSearch('');
        setServiceFilter('all');
        setFilter('all');
    };

    const visitDate = (nextDate: string) =>
        router.get(
            '/staff-attendances',
            { date: nextDate },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const shiftDate = (days: number) => {
        const next = dateValue(date);
        next.setDate(next.getDate() + days);
        visitDate(toDateString(next));
    };
    const today = toDateString(new Date());

    const setAttendance = (item: Staff, status: AttendanceStatus) => {
        if (item.attendance.status === status || processingStaffId) {
return;
}

        setProcessingStaffId(item.id);
        const options = {
            preserveScroll: true,
            onSuccess: () =>
                toast.success(`Kehadiran ${item.name} berhasil diperbarui.`),
            onError: () => toast.error('Gagal memperbarui kehadiran pegawai.'),
            onFinish: () => setProcessingStaffId(null),
        };

        if (item.attendance.id) {
router.patch(
                `/staff-attendances/${item.attendance.id}`,
                { status },
                options,
            );
} else {
router.post(
                '/staff-attendances',
                { staff_id: item.id, attendance_date: date, status },
                options,
            );
}
    };

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Kehadiran Pegawai" />
            <div className="mx-auto flex w-full max-w-6xl min-w-0 flex-1 flex-col gap-5 p-3 sm:p-4 md:p-6">
                <header className="rounded-xl border border-border bg-card px-4 py-5 shadow-sm sm:px-6">
                    <p className="text-xs font-semibold tracking-[0.08em] text-primary uppercase">
                        Manajemen Pegawai
                    </p>
                    <h1 className="mt-1 text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                        Kehadiran Pegawai
                    </h1>
                    <p className="mt-2 text-sm leading-6 text-muted-foreground">
                        Kelola kehadiran pegawai untuk mendukung pelayanan dan
                        konsultasi pengunjung.
                    </p>
                </header>

                <section
                    aria-label="Navigasi tanggal"
                    className="flex flex-col gap-3 rounded-xl border border-border bg-card p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between"
                >
                    <div className="flex min-w-0 items-center justify-between gap-2 sm:justify-start">
                        <button
                            aria-label="Hari sebelumnya"
                            onClick={() => shiftDate(-1)}
                            className="rounded-lg border border-border p-2.5 hover:bg-secondary"
                        >
                            <ChevronLeft className="size-4" />
                        </button>
                        <p className="min-w-0 text-center text-sm font-bold text-foreground capitalize sm:min-w-72 sm:text-base">
                            {readableDate(date)}
                        </p>
                        <button
                            aria-label="Hari berikutnya"
                            onClick={() => shiftDate(1)}
                            className="rounded-lg border border-border p-2.5 hover:bg-secondary"
                        >
                            <ChevronRight className="size-4" />
                        </button>
                    </div>
                    <div className="flex items-center gap-2">
                        <DatePicker
                            id="attendance-date"
                            value={date}
                            onChange={visitDate}
                            minDate={null}
                            allowedDays={[0, 1, 2, 3, 4, 5, 6]}
                            label=""
                            required={false}
                            clearable={false}
                            responsiveFormat
                            popoverAlign="right"
                            className="min-w-0 flex-1 sm:w-64 sm:flex-none"
                            inputClassName="h-11 bg-background/90 shadow-[2px_2px_6px_rgba(15,23,42,0.08),-2px_-2px_6px_rgba(255,255,255,0.75)]"
                        />
                        <button
                            disabled={date === today}
                            onClick={() => visitDate(today)}
                            className="h-10 rounded-lg bg-primary px-4 text-sm font-semibold text-primary-foreground disabled:opacity-50"
                        >
                            Hari Ini
                        </button>
                    </div>
                </section>

                <section
                    aria-label="Ringkasan kehadiran pegawai"
                    className="grid grid-cols-3 gap-2 sm:gap-4"
                >
                    {[
                        ['present', 'Hadir', counts.present],
                        ['absent', 'Tidak Hadir', counts.absent],
                        ['unrecorded', 'Belum Diabsen', counts.unrecorded],
                    ].map(([key, label, count]) => (
                        <button
                            key={key}
                            onClick={() => setFilter(key as AttendanceFilter)}
                            className={`rounded-xl border bg-card p-3 text-left shadow-sm sm:p-4 ${filter === key ? 'border-primary ring-1 ring-primary/20' : 'border-border'}`}
                        >
                            <strong className="block text-xl text-foreground sm:text-2xl">
                                {count}
                            </strong>
                            <span className="text-xs text-muted-foreground sm:text-sm">
                                {label}
                            </span>
                        </button>
                    ))}
                </section>

                <section className="flex flex-col gap-4 rounded-xl border border-border/70 bg-card p-4 shadow-sm">
                    <div className="grid grid-cols-1 gap-3 md:grid-cols-[minmax(0,1fr)_minmax(14rem,0.45fr)]">
                        <label className="group relative min-w-0">
                            <Search className="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground/80 transition-colors group-focus-within:text-primary" />
                            <input
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Cari nama pegawai..."
                                className="h-11 w-full rounded-xl border border-border/80 bg-background/90 pr-4 pl-10 text-sm shadow-[2px_2px_6px_rgba(15,23,42,0.08),-2px_-2px_6px_rgba(255,255,255,0.75),inset_0_1px_0_rgba(255,255,255,0.55)] transition-[background-color,border-color,box-shadow] duration-150 outline-none hover:border-primary/30 hover:bg-background hover:shadow-[3px_3px_8px_rgba(15,23,42,0.1),-2px_-2px_7px_rgba(255,255,255,0.8)] focus:border-primary/50 focus:shadow-[3px_3px_9px_rgba(15,23,42,0.1),-2px_-2px_7px_rgba(255,255,255,0.8),0_0_0_3px_rgba(6,122,193,0.06)] focus:ring-2 focus:ring-primary/15"
                            />
                        </label>
                        <div className="relative min-w-0">
                            <select
                                aria-label="Filter layanan"
                                value={serviceFilter}
                                onChange={(event) =>
                                    setServiceFilter(event.target.value)
                                }
                                className="h-11 w-full cursor-pointer appearance-none rounded-xl border border-border/80 bg-background/90 px-4 pr-10 text-sm text-foreground shadow-[2px_2px_6px_rgba(15,23,42,0.08),-2px_-2px_6px_rgba(255,255,255,0.75),inset_0_1px_0_rgba(255,255,255,0.55)] transition-[background-color,border-color,box-shadow] duration-150 outline-none hover:border-primary/30 hover:bg-background hover:shadow-[3px_3px_8px_rgba(15,23,42,0.1),-2px_-2px_7px_rgba(255,255,255,0.8)] focus:border-primary/50 focus:shadow-[3px_3px_9px_rgba(15,23,42,0.1),-2px_-2px_7px_rgba(255,255,255,0.8),0_0_0_3px_rgba(6,122,193,0.06)] focus:ring-2 focus:ring-primary/15"
                            >
                                <option value="all">Semua Layanan</option>
                                {services.map((service) => (
                                    <option key={service.id} value={service.id}>
                                        {service.name}
                                    </option>
                                ))}
                            </select>
                            <ChevronDown
                                aria-hidden="true"
                                className="pointer-events-none absolute top-1/2 right-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                            />
                        </div>
                    </div>
                    <div className="flex max-w-full gap-2 overflow-x-auto pb-1">
                        {(
                            [
                                ['all', 'Semua'],
                                ['present', 'Hadir'],
                                ['absent', 'Tidak Hadir'],
                                ['unrecorded', 'Belum Diabsen'],
                            ] as const
                        ).map(([value, label]) => (
                            <button
                                key={value}
                                onClick={() => setFilter(value)}
                                className={`shrink-0 cursor-pointer rounded-lg border px-3 py-2 text-sm font-semibold transition-[color,background-color,border-color,box-shadow,transform] duration-150 focus-visible:ring-2 focus-visible:ring-primary/25 focus-visible:outline-none active:translate-y-0 ${filter === value ? 'border-primary bg-primary text-primary-foreground shadow-[0_3px_8px_rgba(6,122,193,0.2)]' : 'border-border/70 bg-background/80 text-muted-foreground shadow-[1px_2px_4px_rgba(15,23,42,0.07),-1px_-1px_3px_rgba(255,255,255,0.7)] hover:-translate-y-px hover:border-primary/25 hover:bg-background hover:text-foreground hover:shadow-[2px_3px_7px_rgba(15,23,42,0.1),-1px_-1px_4px_rgba(255,255,255,0.8)]'}`}
                            >
                                {label}
                            </button>
                        ))}
                    </div>
                </section>

                {staff.length === 0 ? (
                    <Empty
                        icon={Users}
                        title="Belum ada pegawai aktif"
                        text="Belum ada pegawai aktif untuk diabsen."
                    />
                ) : visibleStaff.length === 0 ? (
                    <Empty
                        icon={Search}
                        title="Pegawai tidak ditemukan"
                        text="Belum ada pegawai yang sesuai dengan layanan, pencarian, atau status kehadiran yang dipilih."
                        onReset={resetFilters}
                    />
                ) : (
                    <>
                        <section className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                            {displayedStaff.map((item) => {
                                const loading = processingStaffId === item.id;

                                return (
                                    <article
                                        key={item.id}
                                        className="flex min-w-0 flex-col gap-4 rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5"
                                    >
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <h2 className="truncate font-bold text-foreground">
                                                    {item.name}
                                                </h2>
                                                <p className="mt-0.5 text-sm text-muted-foreground">
                                                    {item.position?.name ??
                                                        'Posisi belum ditentukan'}
                                                </p>
                                            </div>
                                            <span
                                                className={`shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold ${item.attendance.status === 'present' ? 'bg-emerald-100 text-emerald-700' : item.attendance.status === 'absent' ? 'bg-rose-100 text-rose-700' : 'bg-secondary text-muted-foreground'}`}
                                            >
                                                {statusLabel(
                                                    item.attendance.status,
                                                )}
                                            </span>
                                        </div>
                                        {item.services.length > 0 && (
                                            <div>
                                                <p className="mb-1.5 text-xs font-medium text-muted-foreground">
                                                    Layanan:
                                                </p>
                                                <div className="flex flex-wrap gap-1.5">
                                                    {item.services.map(
                                                        (service) => (
                                                            <span
                                                                key={service.id}
                                                                className="rounded-md bg-primary/5 px-2 py-1 text-xs text-primary"
                                                            >
                                                                {service.name}
                                                            </span>
                                                        ),
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                        {item.attendance.recorded_by && (
                                            <div className="text-xs leading-5 text-muted-foreground">
                                                <p>
                                                    Dicatat oleh:{' '}
                                                    {
                                                        item.attendance
                                                            .recorded_by.name
                                                    }
                                                </p>
                                                {item.attendance.updated_by && (
                                                    <p>
                                                        Terakhir diperbarui
                                                        oleh:{' '}
                                                        {
                                                            item.attendance
                                                                .updated_by.name
                                                        }
                                                    </p>
                                                )}
                                            </div>
                                        )}
                                        <div className="mt-auto flex flex-wrap items-center gap-2">
                                            <button
                                                disabled={
                                                    loading ||
                                                    item.attendance.status ===
                                                        'present'
                                                }
                                                onClick={() =>
                                                    setAttendance(
                                                        item,
                                                        'present',
                                                    )
                                                }
                                                aria-pressed={
                                                    item.attendance.status ===
                                                    'present'
                                                }
                                                className={`flex min-h-11 min-w-32 flex-1 cursor-pointer items-center justify-center gap-2 rounded-lg border px-3 text-sm font-semibold shadow-sm transition-[color,background-color,border-color,box-shadow,transform] duration-150 focus-visible:ring-2 focus-visible:ring-emerald-500/40 focus-visible:ring-offset-2 focus-visible:outline-none active:translate-y-0 disabled:transform-none disabled:cursor-not-allowed disabled:shadow-none ${item.attendance.status === 'present' ? 'border-emerald-600 bg-emerald-600 text-white shadow-emerald-600/25' : 'border-emerald-300 bg-emerald-50 text-emerald-700 hover:-translate-y-px hover:border-emerald-600 hover:bg-emerald-600 hover:text-white hover:shadow-md hover:shadow-emerald-600/20'} ${loading ? 'opacity-70' : ''}`}
                                            >
                                                {loading ? (
                                                    <Spinner />
                                                ) : (
                                                    <Check className="size-4" />
                                                )}{' '}
                                                <span>Hadir</span>
                                            </button>
                                            <button
                                                disabled={
                                                    loading ||
                                                    item.attendance.status ===
                                                        'absent'
                                                }
                                                onClick={() =>
                                                    setAttendance(
                                                        item,
                                                        'absent',
                                                    )
                                                }
                                                aria-pressed={
                                                    item.attendance.status ===
                                                    'absent'
                                                }
                                                className={`flex min-h-11 min-w-32 flex-1 cursor-pointer items-center justify-center gap-2 rounded-lg border px-3 text-sm font-semibold shadow-sm transition-[color,background-color,border-color,box-shadow,transform] duration-150 focus-visible:ring-2 focus-visible:ring-rose-500/40 focus-visible:ring-offset-2 focus-visible:outline-none active:translate-y-0 disabled:transform-none disabled:cursor-not-allowed disabled:shadow-none ${item.attendance.status === 'absent' ? 'border-rose-600 bg-rose-600 text-white shadow-rose-600/25' : 'border-rose-300 bg-rose-50 text-rose-700 hover:-translate-y-px hover:border-rose-600 hover:bg-rose-600 hover:text-white hover:shadow-md hover:shadow-rose-600/20'} ${loading ? 'opacity-70' : ''}`}
                                            >
                                                {loading ? (
                                                    <Spinner />
                                                ) : (
                                                    <X className="size-4" />
                                                )}{' '}
                                                <span>Tidak Hadir</span>
                                            </button>
                                            {item.attendance.id && (
                                                <button
                                                    onClick={() =>
                                                        setHistoryStaff(item)
                                                    }
                                                    className="inline-flex min-h-10 items-center gap-1.5 rounded-lg border border-border px-3 text-sm font-semibold text-muted-foreground hover:bg-secondary"
                                                >
                                                    <History className="size-4" />{' '}
                                                    Riwayat
                                                </button>
                                            )}
                                        </div>
                                    </article>
                                );
                            })}
                        </section>
                        {totalPages > 1 && (
                            <nav
                                aria-label="Navigasi halaman pegawai"
                                className="flex items-center justify-center gap-2"
                            >
                                <button
                                    type="button"
                                    aria-label="Halaman sebelumnya"
                                    disabled={currentPage === 1}
                                    onClick={() =>
                                        setCurrentPage((page) => page - 1)
                                    }
                                    className="flex size-11 cursor-pointer items-center justify-center rounded-lg border border-border/70 bg-card text-foreground shadow-sm transition hover:-translate-y-px hover:border-primary/30 hover:shadow-md disabled:transform-none disabled:cursor-not-allowed disabled:opacity-40 disabled:shadow-none"
                                >
                                    <ChevronLeft className="size-4" />
                                </button>
                                {Array.from(
                                    { length: totalPages },
                                    (_, index) => index + 1,
                                ).map((page) => (
                                    <button
                                        type="button"
                                        key={page}
                                        aria-label={`Halaman ${page}`}
                                        aria-current={
                                            currentPage === page
                                                ? 'page'
                                                : undefined
                                        }
                                        onClick={() => setCurrentPage(page)}
                                        className={`flex size-11 cursor-pointer items-center justify-center rounded-lg border text-sm font-semibold transition hover:-translate-y-px focus-visible:ring-2 focus-visible:ring-primary/25 focus-visible:outline-none ${currentPage === page ? 'border-primary bg-primary text-primary-foreground shadow-[0_3px_8px_rgba(6,122,193,0.2)]' : 'border-border/70 bg-card text-muted-foreground shadow-sm hover:border-primary/30 hover:text-foreground hover:shadow-md'}`}
                                    >
                                        {page}
                                    </button>
                                ))}
                                <button
                                    type="button"
                                    aria-label="Halaman berikutnya"
                                    disabled={currentPage === totalPages}
                                    onClick={() =>
                                        setCurrentPage((page) => page + 1)
                                    }
                                    className="flex size-11 cursor-pointer items-center justify-center rounded-lg border border-border/70 bg-card text-foreground shadow-sm transition hover:-translate-y-px hover:border-primary/30 hover:shadow-md disabled:transform-none disabled:cursor-not-allowed disabled:opacity-40 disabled:shadow-none"
                                >
                                    <ChevronRight className="size-4" />
                                </button>
                            </nav>
                        )}
                    </>
                )}
            </div>

            <Dialog
                open={historyStaff !== null}
                onOpenChange={(open) => !open && setHistoryStaff(null)}
            >
                <DialogContent className="max-h-[85vh] max-w-lg overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>Riwayat Kehadiran</DialogTitle>
                        <DialogDescription>
                            {historyStaff?.name}
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3">
                        {historyStaff?.attendance.logs.map((log, index) => (
                            <div
                                key={`${log.created_at}-${index}`}
                                className="rounded-lg border border-border bg-secondary/40 p-3"
                            >
                                <div className="flex items-start gap-3">
                                    <Clock3 className="mt-0.5 size-4 shrink-0 text-primary" />
                                    <div className="text-sm">
                                        <p className="text-foreground">
                                            {log.previous_status === null ? (
                                                <>
                                                    <strong>
                                                        {log.changed_by.name}
                                                    </strong>{' '}
                                                    mencatat pegawai sebagai{' '}
                                                    <strong>
                                                        {statusLabel(
                                                            log.new_status,
                                                        )}
                                                    </strong>
                                                    .
                                                </>
                                            ) : (
                                                <>
                                                    <strong>
                                                        {log.changed_by.name}
                                                    </strong>{' '}
                                                    mengubah status dari{' '}
                                                    <strong>
                                                        {statusLabel(
                                                            log.previous_status,
                                                        )}
                                                    </strong>{' '}
                                                    menjadi{' '}
                                                    <strong>
                                                        {statusLabel(
                                                            log.new_status,
                                                        )}
                                                    </strong>
                                                    .
                                                </>
                                            )}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {readableTime(log.created_at)}
                                        </p>
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                </DialogContent>
            </Dialog>
        </AdminDashboardLayout>
    );
}

function Empty({
    icon: Icon,
    title,
    text,
    onReset,
}: {
    icon: typeof UserCheck;
    title: string;
    text: string;
    onReset?: () => void;
}) {
    return (
        <div className="flex flex-col items-center rounded-xl border border-dashed border-border bg-card px-4 py-12 text-center">
            <Icon className="size-9 text-muted-foreground/60" />
            <h2 className="mt-3 font-bold text-foreground">{title}</h2>
            <p className="mt-1 max-w-md text-sm text-muted-foreground">
                {text}
            </p>
            {onReset && (
                <button
                    type="button"
                    onClick={onReset}
                    className="mt-4 rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-primary-foreground"
                >
                    Reset Filter
                </button>
            )}
        </div>
    );
}
