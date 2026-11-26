import { Head, Link } from '@inertiajs/react';
import {
    Activity,
    ArrowRight,
    CalendarCheck2,
    CalendarDays,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock,
    FileText,
    User,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { CorrespondenceStatusBadge } from '@/components/leadership-correspondence/status-badge';
import { LeadershipServiceStatusCard } from '@/components/leadership-service-status-card';
import type { LeadershipServiceAvailabilityData } from '@/components/leadership-service-status-card';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { appointmentStatusConfig } from '@/lib/appointment-status';
import { cn } from '@/lib/utils';
import { visitStatusConfig } from '@/lib/visit-status';
import type { CorrespondenceStatus } from '@/types/leadership-correspondence';

type Meeting = {
    id: string;
    scheduled_at: string;
    date: string;
    time: string;
    status: string;
    purpose?: string | null;
    visitor_name?: string | null;
    institution?: string | null;
    service_name?: string | null;
    correspondence_id?: string | null;
    correspondence_status?: string | null;
};

type RecentActivity = {
    id: number;
    event: string;
    from_status?: string | null;
    to_status?: string | null;
    actor_name: string;
    visitor_name?: string | null;
    correspondence_id: string;
    created_at: string;
};

type CorrespondenceItem = {
    id: string;
    status: CorrespondenceStatus;
    submitted_at: string;
    visit?: {
        visit_status?: string | null;
        visitor: { name: string; institution_name?: string };
        service: { name: string };
    };
    appointment?: {
        status?: string | null;
        visitor: { name: string; institution_name?: string };
        service: { name: string };
    };
};

type Props = {
    activeDate?: string;
    leadershipServiceAvailability?: LeadershipServiceAvailabilityData | null;
    leadership_service?: LeadershipServiceAvailabilityData | null;
    meetings?: Meeting[];
    recentActivities?: RecentActivity[];
    actionRequired: CorrespondenceItem[];
    latest: CorrespondenceItem[];
    metrics?: Record<string, number>;
    meetingMetrics?: Record<string, number>;
    statusDistribution?: unknown[];
    trendData?: unknown[];
    period?: string;
    layout_variant?: 'admin' | 'staff' | 'front_office' | 'secretary';
};

const WEEKDAYS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

const dayKey = (year: number, month: number, day: number): string =>
    `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;

function formatIndonesianDate(dateStr: string): string {
    const parts = dateStr.split('-');

    if (parts.length !== 3) {
        return dateStr;
    }

    const d = new Date(
        Number(parts[0]),
        Number(parts[1]) - 1,
        Number(parts[2]),
    );

    return d.toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

export default function SecretaryDashboard({
    activeDate,
    leadershipServiceAvailability,
    leadership_service,
    meetings = [],
    recentActivities = [],
    actionRequired = [],
    latest = [],
    layout_variant = 'secretary',
}: Props) {
    const todayStr = useMemo(() => {
        const now = new Date();

        return dayKey(now.getFullYear(), now.getMonth(), now.getDate());
    }, []);

    const [selectedDate, setSelectedDate] = useState<string>(
        activeDate || todayStr,
    );
    const [agendaTab, setAgendaTab] = useState<
        'meetings' | 'action' | 'activities'
    >('meetings');

    // Calendar state
    const initialCursor = useMemo(() => {
        const d = new Date(`${selectedDate}T00:00:00`);

        return new Date(d.getFullYear(), d.getMonth(), 1);
    }, [selectedDate]);

    const [cursor, setCursor] = useState<Date>(initialCursor);

    const year = cursor.getFullYear();
    const month = cursor.getMonth();

    const monthLabel = cursor.toLocaleDateString('id-ID', {
        month: 'long',
        year: 'numeric',
    });

    const leadingDays = (new Date(year, month, 1).getDay() + 6) % 7;
    const daysInMonth = new Date(year, month + 1, 0).getDate();

    const cells = useMemo(
        () => [
            ...Array.from({ length: leadingDays }, () => null),
            ...Array.from({ length: daysInMonth }, (_, i) => ({
                key: dayKey(year, month, i + 1),
                day: i + 1,
            })),
        ],
        [daysInMonth, leadingDays, month, year],
    );

    // Dates that have meetings
    const meetingDatesSet = useMemo(() => {
        const set = new Set<string>();

        for (const m of meetings) {
            if (m.date) {
                set.add(m.date);
            }
        }

        return set;
    }, [meetings]);

    // Filter meetings for selected date
    const selectedDateMeetings = useMemo(() => {
        return meetings.filter((m) => m.date === selectedDate);
    }, [meetings, selectedDate]);

    const prevMonth = () => {
        setCursor(new Date(year, month - 1, 1));
    };

    const nextMonth = () => {
        setCursor(new Date(year, month + 1, 1));
    };

    const goToday = () => {
        const now = new Date();
        setCursor(new Date(now.getFullYear(), now.getMonth(), 1));
        setSelectedDate(todayStr);
    };

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Dashboard Sekretaris" />

            <div className="flex min-w-0 flex-1 flex-col gap-5 p-3 sm:p-5 md:p-6">
                {/* Header Workspace */}
                <header className="neo-subtle rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Workspace Sekretaris Pimpinan
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                {formatIndonesianDate(todayStr)}
                            </p>
                        </div>

                        <div className="flex items-center gap-2">
                            <Link
                                href="/leadership-correspondences"
                                className="neo-raised inline-flex min-h-9 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-foreground hover:text-primary"
                            >
                                <FileText className="h-3.5 w-3.5" />
                                Semua Korespondensi
                            </Link>
                        </div>
                    </div>
                </header>

                {/* C. Card Layanan Korespondensi Pimpinan */}
                <LeadershipServiceStatusCard
                    availability={
                        leadership_service ?? leadershipServiceAvailability
                    }
                />

                {/* Grid 2 Kolom: Kalender & Agenda Harian (Desktop) */}
                <div className="grid grid-cols-1 gap-5 lg:grid-cols-12">
                    {/* A. Kalender Agenda (Pola kalender role lain) - 5 Kolom Desktop */}
                    <div className="lg:col-span-5">
                        <section className="neo-sunken w-full min-w-0 rounded-xl bg-background p-3.5 sm:p-4">
                            <div className="mb-3 flex items-center justify-between gap-2">
                                <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                    <span className="flex size-7 items-center justify-center rounded-lg bg-primary/10 text-primary">
                                        <CalendarCheck2
                                            className="size-4"
                                            aria-hidden="true"
                                        />
                                    </span>
                                    <span>Kalender Agenda</span>
                                </h2>
                                <div className="flex items-center gap-1">
                                    <button
                                        type="button"
                                        onClick={prevMonth}
                                        aria-label="Bulan sebelumnya"
                                        className="flex size-7 items-center justify-center rounded-lg border border-border text-muted-foreground hover:bg-card hover:text-foreground"
                                    >
                                        <ChevronLeft className="size-4" />
                                    </button>
                                    <span className="min-w-24 text-center text-xs font-semibold text-foreground capitalize">
                                        {monthLabel}
                                    </span>
                                    <button
                                        type="button"
                                        onClick={nextMonth}
                                        aria-label="Bulan berikutnya"
                                        className="flex size-7 items-center justify-center rounded-lg border border-border text-muted-foreground hover:bg-card hover:text-foreground"
                                    >
                                        <ChevronRight className="size-4" />
                                    </button>
                                    <button
                                        type="button"
                                        onClick={goToday}
                                        className="ml-1 rounded-lg border border-border px-2 py-1 text-[11px] font-medium text-muted-foreground hover:bg-card hover:text-foreground"
                                    >
                                        Hari Ini
                                    </button>
                                </div>
                            </div>

                            {/* Calendar Grid */}
                            <div className="grid grid-cols-7 gap-1 text-center text-[11px]">
                                {WEEKDAYS.map((w) => (
                                    <span
                                        key={w}
                                        className="py-1 font-semibold text-muted-foreground"
                                    >
                                        {w}
                                    </span>
                                ))}
                                {cells.map((cell, idx) => {
                                    if (!cell) {
                                        return (
                                            <div
                                                key={`empty-${idx}`}
                                                className="h-8"
                                            />
                                        );
                                    }

                                    const isSelected =
                                        cell.key === selectedDate;
                                    const isToday = cell.key === todayStr;
                                    const hasEvents = meetingDatesSet.has(
                                        cell.key,
                                    );

                                    return (
                                        <button
                                            key={cell.key}
                                            type="button"
                                            onClick={() =>
                                                setSelectedDate(cell.key)
                                            }
                                            className={cn(
                                                'relative flex h-8 flex-col items-center justify-center rounded-lg font-medium transition-colors',
                                                isSelected &&
                                                    'bg-primary font-bold text-primary-foreground shadow-sm',
                                                !isSelected &&
                                                    isToday &&
                                                    'border border-primary/40 font-bold text-primary',
                                                !isSelected &&
                                                    !isToday &&
                                                    'text-foreground hover:bg-card',
                                            )}
                                        >
                                            <span>{cell.day}</span>
                                            {hasEvents && (
                                                <span
                                                    className={cn(
                                                        'absolute bottom-1 size-1 rounded-full',
                                                        isSelected
                                                            ? 'bg-primary-foreground'
                                                            : 'bg-primary',
                                                    )}
                                                />
                                            )}
                                        </button>
                                    );
                                })}
                            </div>

                            <div className="mt-3 flex items-center justify-between border-t border-border/60 pt-2.5 text-[11px] text-muted-foreground">
                                <span className="flex items-center gap-1.5">
                                    <span className="size-1.5 rounded-full bg-primary" />
                                    Ada agenda pertemuan
                                </span>
                                <span>Terpilih: {selectedDate}</span>
                            </div>
                        </section>
                    </div>

                    {/* B. Agenda Hari Ini & Tindak Lanjut - 7 Kolom Desktop */}
                    <div className="lg:col-span-7">
                        <section className="neo-subtle flex h-full flex-col rounded-xl border border-border bg-card p-4">
                            {/* Header Tabs */}
                            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border/60 pb-3">
                                <div>
                                    <h2 className="text-sm font-semibold text-foreground">
                                        Agenda:{' '}
                                        {formatIndonesianDate(selectedDate)}
                                    </h2>
                                    <p className="text-[11px] text-muted-foreground">
                                        Jadwal pertemuan dan telaah permohonan
                                    </p>
                                </div>

                                <div className="flex items-center rounded-lg border border-border bg-background p-0.5 text-xs">
                                    <button
                                        type="button"
                                        onClick={() => setAgendaTab('meetings')}
                                        className={cn(
                                            'rounded-md px-2.5 py-1 text-xs font-medium transition-colors',
                                            agendaTab === 'meetings'
                                                ? 'bg-card font-semibold text-foreground shadow-sm'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        Pertemuan ({selectedDateMeetings.length}
                                        )
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setAgendaTab('action')}
                                        className={cn(
                                            'rounded-md px-2.5 py-1 text-xs font-medium transition-colors',
                                            agendaTab === 'action'
                                                ? 'bg-card font-semibold text-foreground shadow-sm'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        Perlu Perhatian ({actionRequired.length}
                                        )
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setAgendaTab('activities')
                                        }
                                        className={cn(
                                            'rounded-md px-2.5 py-1 text-xs font-medium transition-colors',
                                            agendaTab === 'activities'
                                                ? 'bg-card font-semibold text-foreground shadow-sm'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        Aktivitas ({recentActivities.length})
                                    </button>
                                </div>
                            </div>

                            {/* Content based on tab */}
                            <div className="mt-3 max-h-[360px] flex-1 space-y-2.5 overflow-y-auto pr-1">
                                {agendaTab === 'meetings' &&
                                    (selectedDateMeetings.length === 0 ? (
                                        <div className="neo-sunken flex flex-col items-center justify-center rounded-xl border border-border bg-background p-6 text-center">
                                            <CalendarDays className="mb-1 h-6 w-6 text-muted-foreground/40" />
                                            <p className="text-xs font-medium text-foreground">
                                                Tidak Ada Jadwal Pertemuan
                                            </p>
                                            <p className="mt-0.5 text-[11px] text-muted-foreground">
                                                Belum ada agenda pertemuan
                                                pimpinan yang terjadwal pada
                                                tanggal ini.
                                            </p>
                                        </div>
                                    ) : (
                                        selectedDateMeetings.map((item) => (
                                            <article
                                                key={item.id}
                                                className="neo-sunken flex flex-col gap-2 rounded-xl border border-border bg-background p-3 sm:flex-row sm:items-center sm:justify-between"
                                            >
                                                <div className="min-w-0 flex-1 space-y-0.5">
                                                    <div className="flex items-center gap-2">
                                                        <span className="rounded bg-primary/10 px-1.5 py-0.5 text-[11px] font-bold text-primary tabular-nums">
                                                            {item.time || 'WIB'}
                                                        </span>
                                                        <span className="truncate text-xs font-semibold text-foreground">
                                                            {item.visitor_name ||
                                                                'Tamu Pimpinan'}
                                                        </span>
                                                        <span className="rounded-full border border-border px-2 py-0.5 text-[10px] text-muted-foreground">
                                                            {
                                                                appointmentStatusConfig(
                                                                    item.status,
                                                                ).label
                                                            }
                                                        </span>
                                                    </div>
                                                    <p className="truncate text-[11px] text-muted-foreground">
                                                        {item.institution
                                                            ? `${item.institution} • `
                                                            : ''}
                                                        {item.purpose ||
                                                            item.service_name ||
                                                            'Audiensi Pimpinan'}
                                                    </p>
                                                </div>

                                                {item.correspondence_id ? (
                                                    <Link
                                                        href={`/leadership-correspondences/${item.correspondence_id}`}
                                                        className="neo-raised inline-flex min-h-8 shrink-0 items-center justify-center gap-1 rounded-lg border border-border bg-card px-2.5 text-xs font-medium text-primary hover:bg-card/80"
                                                    >
                                                        <span>
                                                            Lihat Berkas
                                                        </span>
                                                        <ArrowRight className="h-3 w-3" />
                                                    </Link>
                                                ) : (
                                                    <Link
                                                        href={`/appointments/${item.id}`}
                                                        className="neo-raised inline-flex min-h-8 shrink-0 items-center justify-center gap-1 rounded-lg border border-border bg-card px-2.5 text-xs font-medium text-primary hover:bg-card/80"
                                                    >
                                                        <span>
                                                            Detail Janji
                                                        </span>
                                                        <ArrowRight className="h-3 w-3" />
                                                    </Link>
                                                )}
                                            </article>
                                        ))
                                    ))}

                                {agendaTab === 'action' &&
                                    (actionRequired.length === 0 ? (
                                        <div className="neo-sunken flex flex-col items-center justify-center rounded-xl border border-border bg-background p-6 text-center">
                                            <CheckCircle2 className="mb-1 h-6 w-6 text-emerald-500/50" />
                                            <p className="text-xs font-medium text-foreground">
                                                Semua Berkas Tertangani
                                            </p>
                                            <p className="mt-0.5 text-[11px] text-muted-foreground">
                                                Tidak ada permohonan yang
                                                memerlukan telaah darurat saat
                                                ini.
                                            </p>
                                        </div>
                                    ) : (
                                        actionRequired.map((item) => {
                                            const subject =
                                                item.appointment ?? item.visit;

                                            return (
                                                <article
                                                    key={item.id}
                                                    className="neo-sunken flex flex-col gap-2 rounded-xl border border-border bg-background p-3 sm:flex-row sm:items-center sm:justify-between"
                                                >
                                                    <div className="min-w-0 flex-1 space-y-0.5">
                                                        <div className="flex items-center gap-2">
                                                            <span className="truncate text-xs font-semibold text-foreground">
                                                                {subject
                                                                    ?.visitor
                                                                    ?.name ||
                                                                    'Pemohon'}
                                                            </span>
                                                            {item.visit
                                                                ?.visit_status ? (
                                                                <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-2 py-0.5 text-[10px] font-medium">
                                                                    <span
                                                                        className={cn(
                                                                            'size-1.5 rounded-full',
                                                                            visitStatusConfig(
                                                                                item
                                                                                    .visit
                                                                                    .visit_status,
                                                                            )
                                                                                .dotColor,
                                                                        )}
                                                                    />
                                                                    <span
                                                                        className={
                                                                            visitStatusConfig(
                                                                                item
                                                                                    .visit
                                                                                    .visit_status,
                                                                            )
                                                                                .textColor
                                                                        }
                                                                    >
                                                                        {
                                                                            visitStatusConfig(
                                                                                item
                                                                                    .visit
                                                                                    .visit_status,
                                                                            )
                                                                                .label
                                                                        }
                                                                    </span>
                                                                </span>
                                                            ) : item.appointment
                                                                  ?.status ? (
                                                                <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-2 py-0.5 text-[10px] font-medium">
                                                                    <span
                                                                        className={cn(
                                                                            'size-1.5 rounded-full',
                                                                            appointmentStatusConfig(
                                                                                item
                                                                                    .appointment
                                                                                    .status,
                                                                            )
                                                                                .dotColor,
                                                                        )}
                                                                    />
                                                                    <span
                                                                        className={
                                                                            appointmentStatusConfig(
                                                                                item
                                                                                    .appointment
                                                                                    .status,
                                                                            )
                                                                                .textColor
                                                                        }
                                                                    >
                                                                        {
                                                                            appointmentStatusConfig(
                                                                                item
                                                                                    .appointment
                                                                                    .status,
                                                                            )
                                                                                .label
                                                                        }
                                                                    </span>
                                                                </span>
                                                            ) : (
                                                                <CorrespondenceStatusBadge
                                                                    status={
                                                                        item.status
                                                                    }
                                                                />
                                                            )}
                                                        </div>
                                                        <p className="truncate text-[11px] text-muted-foreground">
                                                            {subject?.visitor
                                                                ?.institution_name
                                                                ? `${subject.visitor.institution_name} • `
                                                                : ''}
                                                            {subject?.service
                                                                ?.name ||
                                                                'Layanan Pimpinan'}
                                                        </p>
                                                    </div>

                                                    <Link
                                                        href={`/leadership-correspondences/${item.id}`}
                                                        className="neo-raised inline-flex min-h-8 shrink-0 items-center justify-center gap-1 rounded-lg border border-border bg-card px-2.5 text-xs font-medium text-primary hover:bg-card/80"
                                                    >
                                                        <span>Telaah</span>
                                                        <ArrowRight className="h-3 w-3" />
                                                    </Link>
                                                </article>
                                            );
                                        })
                                    ))}

                                {agendaTab === 'activities' &&
                                    (recentActivities.length === 0 ? (
                                        <div className="neo-sunken flex flex-col items-center justify-center rounded-xl border border-border bg-background p-6 text-center">
                                            <Activity className="mb-1 h-6 w-6 text-muted-foreground/40" />
                                            <p className="text-xs font-medium text-foreground">
                                                Belum Ada Aktivitas
                                            </p>
                                            <p className="mt-0.5 text-[11px] text-muted-foreground">
                                                Log aktivitas telaah
                                                korespondensi akan muncul di
                                                sini.
                                            </p>
                                        </div>
                                    ) : (
                                        recentActivities.map((act) => (
                                            <article
                                                key={act.id}
                                                className="neo-sunken flex items-start justify-between gap-3 rounded-xl border border-border bg-background p-3"
                                            >
                                                <div className="min-w-0 flex-1 space-y-0.5">
                                                    <div className="flex items-center gap-1.5 text-xs font-medium text-foreground">
                                                        <span className="font-semibold">
                                                            {act.actor_name}
                                                        </span>
                                                        <span className="text-muted-foreground">
                                                            • {act.event}
                                                        </span>
                                                    </div>
                                                    <p className="truncate text-[11px] text-muted-foreground">
                                                        Berkas:{' '}
                                                        {act.visitor_name}
                                                        {act.to_status
                                                            ? ` (Status: ${act.to_status})`
                                                            : ''}
                                                    </p>
                                                </div>
                                                <span className="shrink-0 text-[10px] text-muted-foreground tabular-nums">
                                                    {act.created_at}
                                                </span>
                                            </article>
                                        ))
                                    ))}
                            </div>
                        </section>
                    </div>
                </div>

                {/* D. Permohonan Terbaru (Daftar compact: pemohon, status, tanggal, link detail) */}
                <section
                    aria-label="Permohonan Terbaru"
                    className="neo-subtle rounded-xl border border-border bg-card p-4 sm:p-5"
                >
                    <div className="mb-3 flex items-center justify-between gap-2 border-b border-border/60 pb-3">
                        <div className="flex items-center gap-2">
                            <Clock className="h-4 w-4 text-primary" />
                            <h2 className="text-sm font-semibold text-foreground">
                                Permohonan Terbaru
                            </h2>
                        </div>

                        <Link
                            href="/leadership-correspondences"
                            className="text-xs font-semibold text-primary hover:underline"
                        >
                            Lihat Semua ({latest.length})
                        </Link>
                    </div>

                    {latest.length === 0 ? (
                        <div className="neo-sunken flex flex-col items-center justify-center rounded-xl border border-border bg-background p-6 text-center">
                            <FileText className="mb-1 h-6 w-6 text-muted-foreground/40" />
                            <p className="text-xs font-medium text-foreground">
                                Belum Ada Permohonan
                            </p>
                            <p className="mt-0.5 text-[11px] text-muted-foreground">
                                Permohonan korespondensi pimpinan yang masuk
                                akan ditampilkan di sini.
                            </p>
                        </div>
                    ) : (
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead>
                                    <tr className="border-b border-border/60 text-muted-foreground">
                                        <th className="py-2 pr-3 font-medium">
                                            Pemohon
                                        </th>
                                        <th className="px-3 py-2 font-medium">
                                            Layanan
                                        </th>
                                        <th className="px-3 py-2 font-medium">
                                            Tanggal
                                        </th>
                                        <th className="px-3 py-2 font-medium">
                                            Status
                                        </th>
                                        <th className="py-2 pl-3 text-right font-medium">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border/40">
                                    {latest.map((item) => {
                                        const subject =
                                            item.appointment ?? item.visit;
                                        const visitorName =
                                            subject?.visitor?.name ??
                                            'Pengunjung';
                                        const institution =
                                            subject?.visitor?.institution_name;
                                        const serviceName =
                                            subject?.service?.name ??
                                            'Korespondensi Pimpinan';
                                        const dateStr = item.submitted_at
                                            ? new Date(
                                                  item.submitted_at,
                                              ).toLocaleDateString('id-ID', {
                                                  day: 'numeric',
                                                  month: 'short',
                                                  year: 'numeric',
                                              })
                                            : '-';

                                        return (
                                            <tr
                                                key={item.id}
                                                className="transition-colors hover:bg-muted/30"
                                            >
                                                <td className="py-2.5 pr-3 font-medium text-foreground">
                                                    <div className="flex items-center gap-2">
                                                        <span className="flex size-6 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                                            <User className="size-3.5" />
                                                        </span>
                                                        <div className="min-w-0">
                                                            <div className="truncate font-semibold">
                                                                {visitorName}
                                                            </div>
                                                            {institution && (
                                                                <div className="truncate text-[11px] text-muted-foreground">
                                                                    {
                                                                        institution
                                                                    }
                                                                </div>
                                                            )}
                                                        </div>
                                                    </div>
                                                </td>
                                                <td className="px-3 py-2.5 text-muted-foreground">
                                                    {serviceName}
                                                </td>
                                                <td className="px-3 py-2.5 whitespace-nowrap text-muted-foreground tabular-nums">
                                                    {dateStr}
                                                </td>
                                                <td className="px-3 py-2.5 whitespace-nowrap">
                                                    {item.visit
                                                        ?.visit_status ? (
                                                        <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-2.5 py-0.5 text-[11px] font-medium">
                                                            <span
                                                                className={cn(
                                                                    'size-1.5 rounded-full',
                                                                    visitStatusConfig(
                                                                        item
                                                                            .visit
                                                                            .visit_status,
                                                                    ).dotColor,
                                                                )}
                                                            />
                                                            <span
                                                                className={
                                                                    visitStatusConfig(
                                                                        item
                                                                            .visit
                                                                            .visit_status,
                                                                    ).textColor
                                                                }
                                                            >
                                                                {
                                                                    visitStatusConfig(
                                                                        item
                                                                            .visit
                                                                            .visit_status,
                                                                    ).label
                                                                }
                                                            </span>
                                                        </span>
                                                    ) : item.appointment
                                                          ?.status ? (
                                                        <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-2.5 py-0.5 text-[11px] font-medium">
                                                            <span
                                                                className={cn(
                                                                    'size-1.5 rounded-full',
                                                                    appointmentStatusConfig(
                                                                        item
                                                                            .appointment
                                                                            .status,
                                                                    ).dotColor,
                                                                )}
                                                            />
                                                            <span
                                                                className={
                                                                    appointmentStatusConfig(
                                                                        item
                                                                            .appointment
                                                                            .status,
                                                                    ).textColor
                                                                }
                                                            >
                                                                {
                                                                    appointmentStatusConfig(
                                                                        item
                                                                            .appointment
                                                                            .status,
                                                                    ).label
                                                                }
                                                            </span>
                                                        </span>
                                                    ) : (
                                                        <CorrespondenceStatusBadge
                                                            status={item.status}
                                                        />
                                                    )}
                                                </td>
                                                <td className="py-2.5 pl-3 text-right whitespace-nowrap">
                                                    <Link
                                                        href={`/leadership-correspondences/${item.id}`}
                                                        className="neo-raised inline-flex min-h-7 items-center justify-center gap-1 rounded-md border border-border bg-card px-2.5 text-[11px] font-semibold text-primary hover:bg-card/80"
                                                    >
                                                        <span>Detail</span>
                                                        <ArrowRight className="h-3 w-3" />
                                                    </Link>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </AdminDashboardLayout>
    );
}
