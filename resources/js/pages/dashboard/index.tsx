import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowRight,
    CalendarDays,
    CheckCheck,
    CheckCircle,
    Clock,
    ClipboardCheck,
    Clock3,
    Eye,
    MessageSquare,
    Play,
    Plus,
    Users,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import MeetingCalendar from '@/components/dashboard/meeting-calendar';
import { DateTimePicker } from '@/components/ui/date-time-picker';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { appointmentStatusConfig } from '@/lib/appointment-status';
import { cn } from '@/lib/utils';
import { visitStatusConfig } from '@/lib/visit-status';
import {
    approve as approveAppointment,
    reject as rejectAppointment,
    reschedule as rescheduleAppointment,
    show as showAppointment,
} from '@/routes/appointments';
import { index as appointmentsIndex } from '@/routes/appointments';
import {
    index as feedbackIndex,
    show as showFeedback,
} from '@/routes/feedback';
import { show as showVisit, verify as verifyVisit } from '@/routes/visits';
import { create as createVisit, index as visitsIndex } from '@/routes/visits';
import type { Appointment, Auth, Feedback, Visit } from '@/types';

type Props = {
    summary: {
        total_visits: number;
        total_appointments: number;
        walk_in?: number;
        walk_in_today: number;
        waiting: number;
        in_service: number;
        completed: number;
        rejected: number;
        no_show: number;
    };
    latestAppointments: Appointment[];
    latestVisits: Visit[];
    latestFeedback: Feedback[];
    can: {
        create_visit: boolean;
    };
    staff_profile_linked: boolean;
    today_attendance: {
        status: 'present' | 'absent' | 'unrecorded';
        recorded_at: string | null;
        services: string[];
    } | null;
    layout_variant: 'admin' | 'staff' | 'front_office';
    activeDate: string;
    queue: {
        total: number;
        items: Array<{
            id: string;
            type: 'visit' | 'appointment';
            identifier: string;
            visitor_name: string;
            service_name: string;
            staff_name: string | null;
            status: string;
            operational_at: string | null;
        }>;
    };
};

type DashboardPageProps = Props & {
    auth: Auth;
};

type KpiCardProps = {
    accent: 'blue' | 'amber' | 'green' | 'red';
    icon: React.ComponentType<{ className?: string }>;
    label: string;
    value: number;
};

const kpiCards: KpiCardProps[] = [
    { label: 'Kunjungan Langsung', value: 0, icon: Users, accent: 'blue' },
    { label: 'Janji Temu', value: 0, icon: CalendarDays, accent: 'blue' },
    { label: 'Menunggu', value: 0, icon: Clock3, accent: 'amber' },
    { label: 'Selesai', value: 0, icon: CheckCheck, accent: 'green' },
    { label: 'Ditolak', value: 0, icon: XCircle, accent: 'red' },
];

const accentConfig = {
    blue: { dot: 'bg-primary', icon: 'text-primary' },
    amber: { dot: 'bg-amber-500', icon: 'text-amber-500' },
    green: { dot: 'bg-green-500', icon: 'text-green-500' },
    red: { dot: 'bg-red-500', icon: 'text-red-500' },
};

function formatFullDate(date: Date): string {
    return date.toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

function formatShortDate(iso: string | null | undefined): string {
    if (!iso) {
        return '-';
    }

    const value = new Date(iso);

    if (Number.isNaN(value.getTime())) {
        return iso;
    }

    return value.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function KpiCard({ accent, icon: Icon, label, value }: KpiCardProps) {
    const colors = accentConfig[accent];

    return (
        <div className="neo-raised hover:shadow-neo-subtle rounded-xl border border-border bg-card p-3 transition-[box-shadow,transform] duration-150 ease-out">
            <div className="flex items-center justify-between gap-2">
                <div className="min-w-0 flex-1">
                    <p className="truncate text-xs font-medium text-muted-foreground">
                        {label}
                    </p>
                    <p className="mt-0.5 text-xl font-semibold text-foreground tabular-nums">
                        {value}
                    </p>
                </div>
                <div
                    className={cn(
                        'neo-sunken flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-card',
                        colors.icon,
                    )}
                >
                    <Icon className="h-5 w-5" />
                </div>
            </div>
        </div>
    );
}

function StatusDot({ variant }: { variant: string }) {
    const dotColors: Record<string, string> = {
        default: 'bg-blue-500',
        destructive: 'bg-red-500',
        secondary: 'bg-gray-400',
        warning: 'bg-amber-500',
        success: 'bg-green-500',
        info: 'bg-blue-500',
    };

    return (
        <span
            className={cn(
                'mr-1.5 inline-block h-1.5 w-1.5 shrink-0 rounded-full',
                dotColors[variant] ?? 'bg-gray-400',
            )}
        />
    );
}

function StatusBadge({ status }: { status: string }) {
    const config = appointmentStatusConfig(status);

    return (
        <span className="inline-flex items-center rounded-full border border-border bg-card px-2 py-0.5 text-xs font-medium">
            <StatusDot variant={config.variant} />
            <span className={config.textColor}>{config.label}</span>
        </span>
    );
}

function VisitStatusBadge({ status }: { status: string }) {
    const config = visitStatusConfig(status);

    return (
        <span className="inline-flex items-center rounded-full border border-border bg-card px-2 py-0.5 text-xs font-medium">
            <StatusDot variant={config.variant} />
            <span className={config.textColor}>{config.label}</span>
        </span>
    );
}

function SectionCard({
    action,
    children,
    className,
    icon: Icon,
    title,
    unreadCount,
}: {
    action?: React.ReactNode;
    children: React.ReactNode;
    className?: string;
    icon?: React.ComponentType<{ className?: string }>;
    title: string;
    unreadCount?: number;
}) {
    return (
        <section
            className={cn(
                'neo-subtle rounded-xl border border-border bg-card p-4',
                className,
            )}
        >
            <div className="mb-3 flex items-center justify-between">
                <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                    {Icon ? <Icon className="h-4 w-4 text-primary" /> : null}
                    {title}
                    {unreadCount && unreadCount > 0 ? (
                        <span
                            className="rounded-full bg-red-500 px-2 py-0.5 text-xs font-semibold text-white tabular-nums"
                            aria-label={`${unreadCount} notifikasi belum dibaca`}
                        >
                            {unreadCount}
                        </span>
                    ) : null}
                </h2>
                {action}
            </div>
            {children}
        </section>
    );
}

function EmptyState({
    icon: Icon,
    title,
}: {
    icon: React.ComponentType<{ className?: string }>;
    title: string;
}) {
    return (
        <div className="neo-sunken flex min-h-24 flex-col items-center justify-center rounded-xl border border-border bg-card py-6 text-center">
            <Icon className="mb-1.5 h-4 w-4 text-muted-foreground/40" />
            <p className="text-xs text-muted-foreground">{title}</p>
        </div>
    );
}

const quickBtnBase =
    'inline-flex h-8 items-center justify-center gap-1 rounded-lg px-3 text-xs font-semibold transition-all active:neo-recessed disabled:cursor-not-allowed disabled:opacity-50';
const quickBtnPrimary = `${quickBtnBase} bg-primary text-primary-foreground neo-raised hover:bg-primary/90`;
const quickBtnNeutral = `${quickBtnBase} border border-border bg-card text-foreground neo-raised hover:text-primary`;
const quickBtnSoftRed = `${quickBtnBase} border border-red-100 bg-red-50 text-red-600 neo-raised hover:bg-red-100`;

function AppointmentCard({ apt }: { apt: Appointment }) {
    const [processing, setProcessing] = useState<string | null>(null);
    const [confirmOpen, setConfirmOpen] = useState<
        'approve' | 'reject' | 'complete' | null
    >(null);
    const [rescheduleOpen, setRescheduleOpen] = useState(false);
    const [scheduledAt, setScheduledAt] = useState(() =>
        apt.scheduled_at.slice(0, 16),
    );

    const runAction = (action: 'approve' | 'reject' | 'start' | 'complete') => {
        if (processing) {
            return;
        }

        setProcessing(action);
        setConfirmOpen(null);

        if (action === 'start') {
            router.post(
                `/appointments/${apt.id}/start`,
                {},
                {
                    preserveScroll: true,
                    onSuccess: () =>
                        toast.success('Pertemuan janji temu telah dimulai.'),
                    onError: () =>
                        toast.error('Gagal memulai pertemuan janji temu.'),
                    onFinish: () => setProcessing(null),
                },
            );

            return;
        }

        if (action === 'complete') {
            router.post(
                `/appointments/${apt.id}/complete`,
                {},
                {
                    preserveScroll: true,
                    onSuccess: () =>
                        toast.success(
                            'Pertemuan janji temu telah selesai. Feedback telah diaktifkan untuk pengunjung.',
                        ),
                    onError: () =>
                        toast.error(
                            'Gagal menyelesaikan pertemuan janji temu.',
                        ),
                    onFinish: () => setProcessing(null),
                },
            );

            return;
        }

        const post =
            action === 'approve' ? approveAppointment : rejectAppointment;
        router.post(
            post({ appointment: apt.id }).url,
            action === 'reject' ? { reason: 'Ditolak dari dashboard.' } : {},
            {
                preserveScroll: true,
                onSuccess: () =>
                    toast.success(
                        action === 'approve'
                            ? 'Janji temu disetujui.'
                            : 'Janji temu ditolak.',
                    ),
                onError: () => toast.error('Gagal memproses janji temu.'),
                onFinish: () => setProcessing(null),
            },
        );
    };

    const runReschedule = () => {
        if (processing) {
            return;
        }

        setProcessing('reschedule');
        router.post(
            rescheduleAppointment({ appointment: apt.id }).url,
            { scheduled_at: scheduledAt },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setRescheduleOpen(false);
                    toast.success('Janji temu dijadwal ulang.');
                },
                onError: () => toast.error('Gagal menjadwal ulang janji temu.'),
                onFinish: () => setProcessing(null),
            },
        );
    };

    const caps = apt.capabilities;
    const isApproved = apt.status === 'Approved';
    const isInProgress = apt.status === 'In Progress';
    const isWaitingSchedule = isApproved && !caps?.can_start;

    return (
        <div className="neo-subtle rounded-xl border border-border bg-card p-3">
            <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-1.5">
                        <p className="truncate text-sm font-semibold text-foreground">
                            {apt.visitor?.name ?? '-'}
                        </p>
                        {apt.visitor?.institution_name && (
                            <span className="truncate rounded bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground">
                                {apt.visitor.institution_name}
                            </span>
                        )}
                    </div>
                    <p className="mt-0.5 truncate text-xs text-muted-foreground">
                        {apt.service?.name ?? '-'}
                    </p>
                    <div className="mt-1 flex items-center gap-1.5 text-xs text-muted-foreground">
                        <Clock3 className="h-3.5 w-3.5 shrink-0 text-primary/70" />
                        <span>
                            Jadwal:{' '}
                            <strong className="font-semibold text-foreground">
                                {formatShortDate(apt.scheduled_at)} WIB
                            </strong>
                        </span>
                    </div>
                </div>

                <div className="flex flex-wrap items-center gap-1 sm:flex-col sm:items-end">
                    {isInProgress ? (
                        <span className="inline-flex items-center rounded-full border border-blue-200 bg-blue-50 px-2 py-0.5 text-xs font-semibold text-blue-700">
                            <span className="mr-1.5 inline-block h-1.5 w-1.5 animate-pulse rounded-full bg-blue-500" />
                            Sedang Berlangsung
                        </span>
                    ) : isWaitingSchedule ? (
                        <span className="inline-flex items-center rounded-full border border-amber-200 bg-amber-50 px-2 py-0.5 text-xs font-semibold text-amber-700">
                            <span className="mr-1.5 inline-block h-1.5 w-1.5 rounded-full bg-amber-500" />
                            Menunggu Jadwal
                        </span>
                    ) : (
                        <StatusBadge status={apt.status} />
                    )}
                </div>
            </div>

            {/* Action buttons based on lifecycle */}
            <div className="mt-2.5 flex flex-wrap items-center justify-between gap-2 border-t border-border pt-2">
                <div className="flex flex-wrap items-center gap-1.5">
                    {caps?.can_approve ? (
                        <button
                            type="button"
                            onClick={() => setConfirmOpen('approve')}
                            disabled={processing !== null}
                            className={quickBtnPrimary}
                        >
                            Setujui
                        </button>
                    ) : null}

                    {caps?.can_start ? (
                        <button
                            type="button"
                            onClick={() => runAction('start')}
                            disabled={processing !== null}
                            className={cn(
                                quickBtnPrimary,
                                'bg-emerald-600 hover:bg-emerald-700',
                            )}
                        >
                            <Play className="mr-1 h-3 w-3 fill-current" />
                            Mulai Pertemuan
                        </button>
                    ) : null}

                    {caps?.can_complete ? (
                        <button
                            type="button"
                            onClick={() => setConfirmOpen('complete')}
                            disabled={processing !== null}
                            className={cn(
                                quickBtnPrimary,
                                'bg-emerald-600 hover:bg-emerald-700',
                            )}
                        >
                            <CheckCircle className="mr-1 h-3 w-3" />
                            Selesaikan Pertemuan
                        </button>
                    ) : null}

                    {caps?.can_reschedule ? (
                        <button
                            type="button"
                            onClick={() => setRescheduleOpen(true)}
                            disabled={processing !== null}
                            className={quickBtnNeutral}
                        >
                            Jadwalkan Ulang
                        </button>
                    ) : null}

                    {caps?.can_reject ? (
                        <button
                            type="button"
                            onClick={() => setConfirmOpen('reject')}
                            disabled={processing !== null}
                            className={quickBtnSoftRed}
                        >
                            Tolak
                        </button>
                    ) : null}

                    {isWaitingSchedule && (
                        <span className="text-[11px] text-muted-foreground italic">
                            Pertemuan dapat dimulai saat jadwal tiba
                        </span>
                    )}
                </div>

                <Link
                    href={showAppointment({ appointment: apt.id }).url}
                    className={cn(
                        quickBtnNeutral,
                        'h-8 px-2.5 text-xs text-muted-foreground hover:text-foreground',
                    )}
                >
                    Detail
                </Link>
            </div>

            <ConfirmationDialog
                open={confirmOpen === 'approve'}
                onOpenChange={(open) => !open && setConfirmOpen(null)}
                title="Setujui Janji Temu?"
                description={`Apakah Anda yakin ingin menyetujui janji temu dari ${apt.visitor?.name ?? 'pengunjung'}?\n\nLayanan: ${apt.service?.name ?? '-'}\nJadwal: ${formatShortDate(apt.scheduled_at)}`}
                confirmText={
                    processing === 'approve' ? 'Menyetujui...' : 'Setujui'
                }
                loading={processing === 'approve'}
                onConfirm={() => runAction('approve')}
            />

            <ConfirmationDialog
                open={confirmOpen === 'reject'}
                onOpenChange={(open) => !open && setConfirmOpen(null)}
                title="Tolak Janji Temu?"
                description={`Apakah Anda yakin ingin menolak janji temu dari ${apt.visitor?.name ?? 'pengunjung'}?\n\nLayanan: ${apt.service?.name ?? '-'}\nJadwal: ${formatShortDate(apt.scheduled_at)}`}
                confirmText={processing === 'reject' ? 'Menolak...' : 'Tolak'}
                variant="destructive"
                loading={processing === 'reject'}
                onConfirm={() => runAction('reject')}
            />

            <ConfirmationDialog
                open={confirmOpen === 'complete'}
                onOpenChange={(open) => !open && setConfirmOpen(null)}
                title="Akhiri Pertemuan?"
                description="Apakah Anda yakin ingin mengakhiri pertemuan ini? Pengunjung akan menerima email untuk memberikan feedback setelah pertemuan selesai."
                confirmText={
                    processing === 'complete'
                        ? 'Menyelesaikan...'
                        : 'Ya, Akhiri Pertemuan'
                }
                loading={processing === 'complete'}
                onConfirm={() => runAction('complete')}
            />

            <ConfirmationDialog
                open={rescheduleOpen}
                onOpenChange={setRescheduleOpen}
                title="Jadwalkan Ulang Janji Temu"
                description={`Pilih jadwal baru untuk ${apt.visitor?.name ?? 'pengunjung'} (${apt.service?.name ?? '-'}).`}
                confirmText={
                    processing === 'reschedule' ? 'Menyimpan...' : 'Simpan'
                }
                loading={processing === 'reschedule'}
                onConfirm={runReschedule}
            >
                <div className="space-y-3">
                    <div>
                        <DateTimePicker
                            value={scheduledAt}
                            onChange={(val) => setScheduledAt(val)}
                        />
                    </div>
                </div>
            </ConfirmationDialog>
        </div>
    );
}

function VisitCard({ visit }: { visit: Visit }) {
    const [processing, setProcessing] = useState(false);
    const [confirmOpen, setConfirmOpen] = useState(false);

    const caps = visit.capabilities;

    const runAction = () => {
        if (processing) {
            return;
        }

        setProcessing(true);
        setConfirmOpen(false);
        router.post(
            verifyVisit({ visit: visit.id }).url,
            {},
            {
                preserveScroll: true,
                onSuccess: () => toast.success('Kunjungan diverifikasi.'),
                onError: () => toast.error('Gagal memverifikasi kunjungan.'),
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <div className="rounded-xl border border-border bg-card px-3 py-2.5">
            <div className="flex items-start justify-between gap-2">
                <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-medium text-foreground">
                        {visit.visitor?.name ?? '-'}
                    </p>
                    <p className="truncate text-xs text-muted-foreground">
                        {visit.service?.name ?? '-'}
                    </p>
                </div>
                <div className="flex flex-col items-end gap-1">
                    <VisitStatusBadge status={visit.visit_status} />
                    <span className="text-xs text-muted-foreground/70">
                        {formatShortDate(visit.arrived_at ?? visit.created_at)}
                    </span>
                </div>
            </div>
            {caps?.can_verify ? (
                <div className="mt-2 flex flex-wrap items-center gap-2 border-t border-border pt-2">
                    <button
                        type="button"
                        onClick={() => setConfirmOpen(true)}
                        disabled={processing}
                        className={quickBtnPrimary}
                    >
                        Verifikasi
                    </button>
                </div>
            ) : null}

            <ConfirmationDialog
                open={confirmOpen}
                onOpenChange={setConfirmOpen}
                title="Verifikasi Kunjungan?"
                description={`Apakah Anda yakin ingin memverifikasi kunjungan dari ${visit.visitor?.name ?? 'pengunjung'}?\n\nLayanan: ${visit.service?.name ?? '-'}`}
                confirmText={processing ? 'Memverifikasi...' : 'Verifikasi'}
                loading={processing}
                onConfirm={runAction}
            />
        </div>
    );
}

const RECENT_ITEMS_PER_PAGE = 1;

function formatVisitDate(date: string): string {
    return new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date(`${date}T00:00:00+07:00`));
}

function DashboardCardPagination({
    currentPage,
    label,
    onPageChange,
    totalPages,
}: {
    currentPage: number;
    label: string;
    onPageChange: (page: number) => void;
    totalPages: number;
}) {
    if (totalPages <= 1) {
        return null;
    }

    const visiblePageCount = Math.min(totalPages, 3);
    const firstVisiblePage = Math.min(
        Math.max(currentPage - 1, 1),
        totalPages - visiblePageCount + 1,
    );
    const visiblePages = Array.from(
        { length: visiblePageCount },
        (_, index) => firstVisiblePage + index,
    );

    return (
        <nav
            className="mt-auto flex shrink-0 items-center justify-center gap-1 border-t border-border/70 pt-3"
            aria-label={label}
        >
            <button
                type="button"
                onClick={() => onPageChange(currentPage - 1)}
                disabled={currentPage === 1}
                className="hover:shadow-neo-subtle active:neo-recessed flex h-7 w-7 items-center justify-center rounded-lg border border-border bg-card text-sm font-semibold text-muted-foreground transition-[color,box-shadow,opacity] duration-150 hover:text-primary disabled:cursor-not-allowed disabled:opacity-35 disabled:shadow-none"
                aria-label="Halaman sebelumnya"
            >
                ‹
            </button>

            {visiblePages.map((page) => (
                <button
                    key={page}
                    type="button"
                    onClick={() => onPageChange(page)}
                    aria-current={page === currentPage ? 'page' : undefined}
                    className={cn(
                        'active:neo-recessed flex h-7 min-w-7 items-center justify-center rounded-lg border px-1.5 text-xs font-semibold tabular-nums transition-[color,background-color,box-shadow] duration-150',
                        page === currentPage
                            ? 'neo-sunken border-primary/20 bg-primary/10 text-primary'
                            : 'hover:shadow-neo-subtle border-border bg-card text-muted-foreground hover:text-primary',
                    )}
                >
                    {page}
                </button>
            ))}

            <button
                type="button"
                onClick={() => onPageChange(currentPage + 1)}
                disabled={currentPage === totalPages}
                className="hover:shadow-neo-subtle active:neo-recessed flex h-7 w-7 items-center justify-center rounded-lg border border-border bg-card text-sm font-semibold text-muted-foreground transition-[color,box-shadow,opacity] duration-150 hover:text-primary disabled:cursor-not-allowed disabled:opacity-35 disabled:shadow-none"
                aria-label="Halaman berikutnya"
            >
                ›
            </button>
        </nav>
    );
}

function RecentDashboardCards({
    appointments,
    visits,
    selectedDate,
}: {
    appointments: Appointment[];
    visits: Visit[];
    selectedDate: string;
}) {
    const [appointmentPage, setAppointmentPage] = useState(1);
    const [visitPage, setVisitPage] = useState(1);

    const appointmentPageCount = Math.max(
        1,
        Math.ceil(appointments.length / RECENT_ITEMS_PER_PAGE),
    );
    const visitPageCount = Math.max(
        1,
        Math.ceil(visits.length / RECENT_ITEMS_PER_PAGE),
    );
    const activeAppointmentPage = Math.min(
        appointmentPage,
        appointmentPageCount,
    );
    const activeVisitPage = Math.min(visitPage, visitPageCount);
    const visibleAppointments = appointments.slice(
        (activeAppointmentPage - 1) * RECENT_ITEMS_PER_PAGE,
        activeAppointmentPage * RECENT_ITEMS_PER_PAGE,
    );
    const visibleVisits = visits.slice(
        (activeVisitPage - 1) * RECENT_ITEMS_PER_PAGE,
        activeVisitPage * RECENT_ITEMS_PER_PAGE,
    );

    return (
        <div className="grid min-w-0 gap-4 lg:grid-cols-2">
            <SectionCard
                className="min-w-0"
                title="Janji Temu"
                action={
                    <Link
                        href={appointmentsIndex().url}
                        className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                    >
                        Lihat
                        <ArrowRight className="h-3 w-3" />
                    </Link>
                }
            >
                <p className="mb-3 text-xs font-medium text-muted-foreground">
                    {formatVisitDate(selectedDate)}
                </p>
                {appointments.length === 0 ? (
                    <EmptyState
                        title="Belum ada Janji Temu pada tanggal ini"
                        icon={CalendarDays}
                    />
                ) : (
                    <div className="flex min-h-0 flex-1 flex-col">
                        <div className="space-y-2 overflow-hidden">
                            {visibleAppointments.map((appointment) => (
                                <AppointmentCard
                                    key={appointment.id}
                                    apt={appointment}
                                />
                            ))}
                        </div>
                        <DashboardCardPagination
                            currentPage={activeAppointmentPage}
                            totalPages={appointmentPageCount}
                            onPageChange={setAppointmentPage}
                            label="Halaman janji temu terbaru"
                        />
                    </div>
                )}
            </SectionCard>

            <SectionCard
                className="min-w-0"
                title="Kunjungan Langsung"
                action={
                    <Link
                        href={visitsIndex().url}
                        className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                    >
                        Lihat
                        <ArrowRight className="h-3 w-3" />
                    </Link>
                }
            >
                <p className="mb-3 text-xs font-medium text-muted-foreground">
                    {formatVisitDate(selectedDate)}
                </p>
                {visits.length === 0 ? (
                    <EmptyState
                        title="Belum ada Kunjungan Langsung pada tanggal ini"
                        icon={ClipboardCheck}
                    />
                ) : (
                    <div className="flex min-h-0 flex-1 flex-col">
                        <div className="space-y-2 overflow-hidden">
                            {visibleVisits.map((visit) => (
                                <VisitCard key={visit.id} visit={visit} />
                            ))}
                        </div>
                        <DashboardCardPagination
                            currentPage={activeVisitPage}
                            totalPages={visitPageCount}
                            onPageChange={setVisitPage}
                            label="Halaman kunjungan terbaru"
                        />
                    </div>
                )}
            </SectionCard>
        </div>
    );
}

export default function Dashboard({
    summary,
    latestAppointments,
    latestVisits,
    latestFeedback,
    can,
    staff_profile_linked,
    today_attendance,
    layout_variant,
    activeDate,
    queue,
}: Props) {
    const { auth } = usePage<DashboardPageProps>().props;
    const [isDashboardLoading, setIsDashboardLoading] = useState(false);
    const [isCheckingIn, setIsCheckingIn] = useState(false);

    const primaryMetrics = [
        { ...kpiCards[0], value: summary.total_visits },
        { ...kpiCards[1], value: summary.total_appointments },
        { ...kpiCards[3], value: summary.completed },
        { ...kpiCards[2], value: summary.waiting },
    ];

    const today = formatFullDate(new Date(`${activeDate}T00:00:00`));
    const changeActiveDate = (date: string) => {
        router.get(
            '/dashboard',
            { date },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setIsDashboardLoading(true),
                onFinish: () => setIsDashboardLoading(false),
                only: [
                    'summary',
                    'latestAppointments',
                    'latestVisits',
                    'latestFeedback',
                    'activeDate',
                    'queue',
                ],
            },
        );
    };

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Dashboard" />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header */}
                <section className="neo-subtle rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="min-w-0">
                            <h1 className="truncate text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Selamat Datang, {auth.user.name}
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                {today}
                            </p>
                        </div>

                        {can.create_visit ? (
                            <Link
                                href={createVisit().url}
                                className="neo-raised active:neo-recessed inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-xs font-semibold text-primary-foreground hover:bg-primary/90 sm:text-sm"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Tambah Kunjungan Langsung
                            </Link>
                        ) : null}
                    </div>
                </section>

                {!staff_profile_linked ? (
                    <section className="neo-sunken flex flex-col items-center justify-center rounded-xl border border-border bg-card px-4 py-12 text-center sm:px-6 sm:py-16">
                        <div className="neo-raised mb-4 flex h-14 w-14 items-center justify-center rounded-full border border-border bg-card text-amber-500">
                            <AlertCircle className="h-6 w-6" />
                        </div>
                        <h3 className="text-sm font-semibold text-foreground">
                            Profil Pegawai Belum Terhubung
                        </h3>
                        <p className="mt-1 max-w-sm text-xs leading-relaxed text-muted-foreground">
                            Akun Anda belum terhubung dengan data pegawai.
                            Hubungi administrator untuk menghubungkan akun Anda
                            dengan profil pegawai.
                        </p>
                    </section>
                ) : (
                    <>
                        {layout_variant === 'staff' && today_attendance ? (
                            <section className="rounded-xl border border-border bg-card p-4 shadow-sm sm:p-5">
                                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                                    <div className="min-w-0">
                                        <h2 className="text-sm font-semibold text-foreground">
                                            Absensi Hari Ini
                                        </h2>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Kehadiran Anda
                                        </p>
                                        <div
                                            className={cn(
                                                'mt-3 inline-flex items-center gap-2 text-sm font-semibold',
                                                today_attendance.status ===
                                                    'present'
                                                    ? 'text-emerald-700'
                                                    : today_attendance.status ===
                                                        'absent'
                                                      ? 'text-rose-700'
                                                      : 'text-amber-700',
                                            )}
                                        >
                                            {today_attendance.status ===
                                            'present' ? (
                                                <CheckCircle className="size-4" />
                                            ) : today_attendance.status ===
                                              'absent' ? (
                                                <XCircle className="size-4" />
                                            ) : (
                                                <Clock className="size-4" />
                                            )}
                                            {today_attendance.status ===
                                            'present'
                                                ? 'Hadir'
                                                : today_attendance.status ===
                                                    'absent'
                                                  ? 'Tidak Hadir'
                                                  : 'Belum Diabsen'}
                                        </div>
                                        {today_attendance.recorded_at ? (
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                Absen pada{' '}
                                                {new Intl.DateTimeFormat(
                                                    'id-ID',
                                                    {
                                                        timeZone:
                                                            'Asia/Jakarta',
                                                        hour: '2-digit',
                                                        minute: '2-digit',
                                                    },
                                                )
                                                    .format(
                                                        new Date(
                                                            today_attendance.recorded_at,
                                                        ),
                                                    )
                                                    .replace('.', ':')}{' '}
                                                WIB
                                            </p>
                                        ) : null}
                                        {today_attendance.services.length >
                                        0 ? (
                                            <p className="mt-2 text-xs text-muted-foreground">
                                                Layanan:{' '}
                                                {today_attendance.services.join(
                                                    ', ',
                                                )}
                                            </p>
                                        ) : null}
                                    </div>
                                    <button
                                        type="button"
                                        disabled={
                                            isCheckingIn ||
                                            today_attendance.status !==
                                                'unrecorded'
                                        }
                                        onClick={() =>
                                            router.post(
                                                '/staff-attendances/self-check-in',
                                                {},
                                                {
                                                    preserveScroll: true,
                                                    only: ['today_attendance'],
                                                    onStart: () =>
                                                        setIsCheckingIn(true),
                                                    onError: () =>
                                                        toast.error(
                                                            'Absensi gagal dicatat. Silakan coba kembali.',
                                                        ),
                                                    onFinish: () =>
                                                        setIsCheckingIn(false),
                                                },
                                            )
                                        }
                                        className="inline-flex h-11 w-full shrink-0 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary/90 disabled:pointer-events-none disabled:opacity-60 sm:w-auto"
                                    >
                                        <ClipboardCheck className="size-4" />
                                        {today_attendance.status ===
                                        'unrecorded'
                                            ? isCheckingIn
                                                ? 'Mencatat...'
                                                : 'Absen Sekarang'
                                            : 'Sudah Absen'}
                                    </button>
                                </div>
                            </section>
                        ) : null}

                        {/* Ringkasan hari ini */}
                        <section className="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4">
                            {primaryMetrics.map((metric) => (
                                <KpiCard key={metric.label} {...metric} />
                            ))}
                        </section>

                        <section className="neo-raised min-w-0 rounded-xl border border-border bg-card">
                            <div className="sticky top-0 z-10 flex items-center justify-between gap-3 rounded-t-xl border-b border-border bg-card px-3 py-3 sm:px-4">
                                <h2 className="text-sm font-semibold text-foreground">
                                    Antrean Aktivitas
                                </h2>
                                <div className="flex items-center gap-3">
                                    <span className="shrink-0 text-xs font-medium text-muted-foreground">
                                        {queue.total} Aktivitas
                                    </span>
                                    <Link
                                        href={`/riwayat?period=custom&start_date=${activeDate}&end_date=${activeDate}`}
                                        className="text-xs font-semibold text-primary hover:underline"
                                    >
                                        Lihat Semua
                                    </Link>
                                </div>
                            </div>
                            <div className="max-h-[300px] overflow-y-auto p-3 sm:max-h-[340px] sm:p-4">
                                {isDashboardLoading ? (
                                    <div
                                        className="space-y-2"
                                        aria-label="Memuat antrean aktivitas"
                                    >
                                        {[1, 2, 3].map((item) => (
                                            <div
                                                key={item}
                                                className="h-28 animate-pulse rounded-xl bg-muted"
                                            />
                                        ))}
                                    </div>
                                ) : queue.items.length === 0 ? (
                                    <div className="neo-sunken rounded-xl p-4 text-center">
                                        <p className="text-sm font-semibold">
                                            Belum Ada Aktivitas
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Belum terdapat Kunjungan Langsung
                                            atau Janji Temu pada tanggal ini.
                                        </p>
                                    </div>
                                ) : (
                                    <div className="space-y-2">
                                        {queue.items.map((item) => {
                                            const status =
                                                item.type === 'appointment'
                                                    ? appointmentStatusConfig(
                                                          item.status,
                                                      )
                                                    : visitStatusConfig(
                                                          item.status,
                                                      );
                                            const isActive = [
                                                'In Service',
                                                'In Progress',
                                            ].includes(item.status);
                                            const isCompleted =
                                                item.status === 'Completed';
                                            const StatusIcon = isCompleted
                                                ? CheckCircle
                                                : isActive
                                                  ? Play
                                                  : Clock;

                                            return (
                                                <article
                                                    key={`${item.type}-${item.id}`}
                                                    className={cn(
                                                        'min-w-0 rounded-xl border p-3 transition-colors',
                                                        isActive &&
                                                            'border-blue-400 bg-blue-50/60 ring-1 ring-blue-200 dark:bg-blue-950/20',
                                                        isCompleted &&
                                                            'border-border bg-muted/30 opacity-75',
                                                        !isActive &&
                                                            !isCompleted &&
                                                            'border-border bg-card',
                                                    )}
                                                >
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <div className="flex flex-wrap items-center gap-2">
                                                            <span className="rounded-lg bg-primary/10 px-2 py-1 text-sm font-bold text-primary tabular-nums">
                                                                {
                                                                    item.identifier
                                                                }
                                                            </span>
                                                            <span className="rounded-full border border-border px-2 py-1 text-[11px] font-semibold">
                                                                {item.type ===
                                                                'appointment'
                                                                    ? 'Janji Temu'
                                                                    : 'Kunjungan Langsung'}
                                                            </span>
                                                        </div>
                                                        <span
                                                            className={cn(
                                                                'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-semibold',
                                                                status.textColor,
                                                            )}
                                                        >
                                                            <StatusIcon
                                                                className="size-3.5"
                                                                aria-hidden="true"
                                                            />
                                                            {status.label}
                                                        </span>
                                                    </div>
                                                    <p className="mt-2 text-sm font-semibold break-words text-foreground">
                                                        {item.visitor_name}
                                                    </p>
                                                    <p className="mt-0.5 text-xs break-words text-muted-foreground">
                                                        {item.service_name}
                                                    </p>
                                                    <p className="mt-0.5 text-xs break-words text-muted-foreground">
                                                        Pegawai:{' '}
                                                        {item.staff_name ??
                                                            'Belum ditentukan'}
                                                    </p>
                                                    {item.type ===
                                                    'appointment' ? (
                                                        <p className="mt-0.5 text-xs text-muted-foreground">
                                                            Waktu:{' '}
                                                            {formatShortDate(
                                                                item.operational_at,
                                                            )}
                                                        </p>
                                                    ) : null}
                                                    <Link
                                                        href={
                                                            item.type ===
                                                            'appointment'
                                                                ? showAppointment(
                                                                      {
                                                                          appointment:
                                                                              item.id,
                                                                      },
                                                                  ).url
                                                                : showVisit({
                                                                      visit: item.id,
                                                                  }).url
                                                        }
                                                        className="neo-raised active:neo-recessed mt-2 inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-semibold text-primary sm:w-auto"
                                                    >
                                                        <Eye
                                                            className="size-4"
                                                            aria-hidden="true"
                                                        />
                                                        Lihat Detail
                                                    </Link>
                                                </article>
                                            );
                                        })}
                                    </div>
                                )}
                            </div>
                        </section>

                        <MeetingCalendar
                            activeDate={activeDate}
                            onDateChange={changeActiveDate}
                        />

                        <RecentDashboardCards
                            appointments={latestAppointments}
                            visits={latestVisits}
                            selectedDate={activeDate}
                        />

                        {layout_variant === 'staff' ? (
                            <SectionCard
                                title="Feedback Terbaru"
                                action={
                                    <Link
                                        href={feedbackIndex().url}
                                        className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                                    >
                                        Lihat
                                        <ArrowRight className="size-3" />
                                    </Link>
                                }
                            >
                                {latestFeedback.length === 0 ? (
                                    <EmptyState
                                        title="Belum Ada Feedback"
                                        icon={MessageSquare}
                                    />
                                ) : (
                                    <div className="space-y-2">
                                        {latestFeedback.map((feedback) => (
                                            <Link
                                                key={feedback.id}
                                                href={
                                                    showFeedback({
                                                        feedback: feedback.id,
                                                    }).url
                                                }
                                                className="flex items-start gap-3 rounded-xl border border-border bg-card px-3 py-2.5 transition-colors hover:bg-primary/[0.02]"
                                            >
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-sm font-medium">
                                                        {feedback.visit?.visitor
                                                            ?.name ?? '-'}
                                                    </p>
                                                    <p className="line-clamp-1 text-xs text-muted-foreground">
                                                        {feedback.comment ||
                                                            'Tanpa komentar'}
                                                    </p>
                                                </div>
                                                <span className="text-xs text-muted-foreground">
                                                    {feedback.rating}/5
                                                </span>
                                            </Link>
                                        ))}
                                    </div>
                                )}
                            </SectionCard>
                        ) : null}
                    </>
                )}
            </div>
        </AdminDashboardLayout>
    );
}
