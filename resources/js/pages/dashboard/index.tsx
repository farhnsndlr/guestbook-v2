import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowRight,
    Bell,
    CalendarDays,
    CheckCheck,
    CheckCircle,
    CircleDot,
    ClipboardCheck,
    Clock3,
    MessageSquare,
    Play,
    Plus,
    Star,
    UserRoundX,
    Users,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { appointmentStatusConfig } from '@/lib/appointment-status';
import { visitStatusConfig } from '@/lib/visit-status';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import MeetingCalendar from '@/components/dashboard/meeting-calendar';
import { Spinner } from '@/components/ui/spinner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { DateTimePicker } from '@/components/ui/date-time-picker';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { approve as approveAppointment, reject as rejectAppointment, reschedule as rescheduleAppointment, show as showAppointment } from '@/routes/appointments';
import { verify as verifyVisit } from '@/routes/visits';
import { index as appointmentsIndex } from '@/routes/appointments';
import { index as feedbackIndex, show as showFeedback } from '@/routes/feedback';
import { create as createVisit, index as visitsIndex } from '@/routes/visits';
import type { Appointment, Auth, Feedback, FeedbackByTeam, NotificationItem, Visit } from '@/types';
import { cn } from '@/lib/utils';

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
    activeAppointments?: Appointment[];
    latestAppointments: Appointment[];
    latestVisits: Visit[];
    latestFeedback: Feedback[];
    feedbackByTeam?: FeedbackByTeam[] | null;
    can: {
        create_visit: boolean;
    };
    staff_profile_linked: boolean;
    layout_variant: 'admin' | 'staff' | 'front_office';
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

type OpStatusProps = {
    accent: 'blue' | 'green' | 'red';
    icon: React.ComponentType<{ className?: string }>;
    label: string;
    value: number;
};

const kpiCards: KpiCardProps[] = [
    { label: 'Kunjungan', value: 0, icon: Users, accent: 'blue' },
    { label: 'Janji Temu', value: 0, icon: CalendarDays, accent: 'blue' },
    { label: 'Menunggu', value: 0, icon: Clock3, accent: 'amber' },
    { label: 'Selesai', value: 0, icon: CheckCheck, accent: 'green' },
    { label: 'Ditolak', value: 0, icon: XCircle, accent: 'red' },
];

const opStatus: OpStatusProps[] = [
    { label: 'Walk-in', value: 0, icon: Users, accent: 'blue' },
    { label: 'Dilayani', value: 0, icon: CircleDot, accent: 'green' },
    { label: 'Tidak Hadir', value: 0, icon: UserRoundX, accent: 'red' },
];

const accentConfig = {
    blue: { dot: 'bg-primary', icon: 'text-primary' },
    amber: { dot: 'bg-amber-500', icon: 'text-amber-500' },
    green: { dot: 'bg-green-500', icon: 'text-green-500' },
    red: { dot: 'bg-red-500', icon: 'text-red-500' },
};

function formatDateTime(
    iso: string | null | undefined,
    options: Intl.DateTimeFormatOptions,
): string {
    if (! iso) return '-';
    const value = new Date(iso);
    if (Number.isNaN(value.getTime())) return iso;
    return value.toLocaleDateString('id-ID', options);
}

function formatFullDate(date: Date): string {
    return date.toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

function formatShortDate(iso: string | null | undefined): string {
    if (! iso) return '-';
    const value = new Date(iso);
    if (Number.isNaN(value.getTime())) return iso;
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
        <div className="rounded-xl border border-border bg-card p-3 neo-raised transition-[box-shadow,transform] duration-150 ease-out hover:shadow-neo-subtle">
            <div className="flex items-center justify-between gap-2">
                <div className="min-w-0 flex-1">
                    <p className="truncate text-xs font-medium text-muted-foreground">{label}</p>
                    <p className="mt-0.5 text-xl font-semibold tabular-nums text-foreground">{value}</p>
                </div>
                <div className={cn(
                    'flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-card neo-sunken',
                    colors.icon,
                )}>
                    <Icon className="h-5 w-5" />
                </div>
            </div>
        </div>
    );
}

function OpStatusItem({ accent, icon: Icon, label, value }: OpStatusProps) {
    const colors = accentConfig[accent];

    return (
        <div className="flex items-center justify-between rounded-xl border border-border bg-card px-3 py-2.5 neo-sunken transition-[background-color,border-color] duration-150">
            <span className="flex min-w-0 items-center gap-2">
                <span className={cn('h-1.5 w-1.5 shrink-0 rounded-full', colors.dot)} />
                <span className="truncate text-xs text-muted-foreground">{label}</span>
            </span>
            <span className="flex items-center gap-1.5">
                <span className="text-sm font-semibold tabular-nums text-foreground">{value}</span>
                <Icon className={cn('h-3.5 w-3.5', colors.icon)} />
            </span>
        </div>
    );
}

function NotificationCard({ items, unreadCount }: { items: NotificationItem[]; unreadCount: number }) {
    if (items.length === 0) {
        return (
            <SectionCard title="Notifikasi" icon={Bell}>
                <div className="flex items-center justify-center gap-2 rounded-xl border border-border bg-card px-3 py-3 text-center neo-sunken">
                    <Bell className="h-4 w-4 shrink-0 text-muted-foreground/40" />
                    <p className="text-xs text-muted-foreground">
                        Tidak Ada Notifikasi
                    </p>
                </div>
            </SectionCard>
        );
    }

    const openNotification = (item: NotificationItem) => {
        router.post(item.read_url);
    };

    return (
        <SectionCard title="Notifikasi" icon={Bell} unreadCount={unreadCount}>
            <ul className="max-h-64 space-y-2 overflow-y-auto overscroll-contain pr-1">
                {items.map((item) => (
                    <li key={item.id}>
                        <button
                            type="button"
                            onClick={() => openNotification(item)}
                            className="flex w-full items-start gap-3 rounded-xl border border-border bg-card px-3 py-2.5 text-left transition-[background-color,border-color,opacity] duration-150 hover:bg-primary/5 hover:border-primary/20 active:opacity-80"
                        >
                            <span className="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-red-500" aria-hidden="true" />
                            <span className="min-w-0 flex-1">
                                <span className="block truncate text-sm font-medium text-foreground">{item.title}</span>
                                <span className="mt-0.5 line-clamp-1 block text-xs text-muted-foreground">{item.message}</span>
                            </span>
                            <span className="shrink-0 text-xs text-muted-foreground/70">
                                {item.created_at ? formatShortDate(item.created_at) : ''}
                            </span>
                        </button>
                    </li>
                ))}
            </ul>
        </SectionCard>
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
        <span className={cn(
            'mr-1.5 inline-block h-1.5 w-1.5 shrink-0 rounded-full',
            dotColors[variant] ?? 'bg-gray-400',
        )} />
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
                'rounded-xl border border-border bg-card p-4 neo-raised',
                className,
            )}
        >
            <div className="mb-3 flex items-center justify-between">
                <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                    {Icon ? <Icon className="h-4 w-4 text-primary" /> : null}
                    {title}
                    {unreadCount && unreadCount > 0 ? (
                        <span
                            className="rounded-full bg-red-500 px-2 py-0.5 text-xs font-semibold tabular-nums text-white"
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

function EmptyState({ icon: Icon, title }: { icon: React.ComponentType<{ className?: string }>; title: string }) {
    return (
        <div className="flex min-h-24 flex-col items-center justify-center rounded-xl border border-border bg-card py-6 text-center neo-sunken">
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

function ActiveAppointmentCard({ apt }: { apt: Appointment }) {
    const [processing, setProcessing] = useState<string | null>(null);
    const [completeOpen, setCompleteOpen] = useState(false);

    const runStart = () => {
        if (processing) {
            return;
        }
        setProcessing('start');
        router.post(`/appointments/${apt.id}/start`, {}, {
            preserveScroll: true,
            onSuccess: () => toast.success('Pertemuan janji temu telah dimulai.'),
            onError: () => toast.error('Gagal memulai pertemuan janji temu.'),
            onFinish: () => setProcessing(null),
        });
    };

    const runComplete = () => {
        if (processing) {
            return;
        }
        setProcessing('complete');
        setCompleteOpen(false);
        router.post(`/appointments/${apt.id}/complete`, {}, {
            preserveScroll: true,
            onSuccess: () => toast.success('Pertemuan janji temu telah selesai. Feedback telah diaktifkan untuk pengunjung.'),
            onError: () => toast.error('Gagal menyelesaikan pertemuan janji temu.'),
            onFinish: () => setProcessing(null),
        });
    };

    const caps = apt.capabilities;
    const isInProgress = apt.status === 'In Progress';
    const isReady = apt.is_ready;

    return (
        <div className="rounded-xl border border-border bg-card p-3.5 neo-raised transition-[box-shadow,transform] duration-150 ease-out hover:shadow-neo-subtle">
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="min-w-0 flex-1 space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <p className="truncate text-sm font-bold text-foreground">
                            {apt.visitor?.name ?? '-'}
                        </p>
                        {apt.visitor?.institution_name && (
                            <span className="truncate rounded-md bg-muted px-2 py-0.5 text-[11px] font-medium text-muted-foreground">
                                {apt.visitor.institution_name}
                            </span>
                        )}
                    </div>
                    <p className="truncate text-xs font-medium text-muted-foreground">
                        {apt.service?.name ?? '-'}
                    </p>
                    <div className="flex items-center gap-2 text-xs text-muted-foreground">
                        <Clock3 className="h-3.5 w-3.5 text-primary" />
                        <span><strong className="font-semibold text-foreground">Jadwal:</strong> {formatShortDate(apt.scheduled_at)} WIB</span>
                    </div>
                </div>

                <div className="flex flex-col items-start gap-2.5 sm:items-end">
                    <div className="flex items-center gap-2">
                        {isInProgress ? (
                            <span className="inline-flex items-center gap-1.5 rounded-full border border-blue-200 bg-blue-50 px-2.5 py-1 text-xs font-semibold text-blue-700">
                                <span className="h-2 w-2 animate-pulse rounded-full bg-blue-500" />
                                Sedang Berlangsung
                            </span>
                        ) : isReady ? (
                            <span className="inline-flex items-center gap-1.5 rounded-full border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">
                                <span className="h-2 w-2 rounded-full bg-emerald-500" />
                                Siap Dilayani
                            </span>
                        ) : (
                            <StatusBadge status={apt.status} />
                        )}
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {caps?.can_start ? (
                            <button
                                type="button"
                                onClick={runStart}
                                disabled={processing !== null}
                                className={cn(quickBtnPrimary, 'h-8 px-3 text-xs')}
                            >
                                <Play className="mr-1 h-3 w-3 fill-current" />
                                Mulai Pertemuan
                            </button>
                        ) : null}

                        {caps?.can_complete ? (
                            <button
                                type="button"
                                onClick={() => setCompleteOpen(true)}
                                disabled={processing !== null}
                                className={cn(quickBtnPrimary, 'h-8 bg-emerald-600 px-3 text-xs hover:bg-emerald-700')}
                            >
                                <CheckCircle className="mr-1 h-3 w-3" />
                                Selesaikan Pertemuan
                            </button>
                        ) : null}

                        <Link
                            href={showAppointment({ appointment: apt.id }).url}
                            className={cn(quickBtnNeutral, 'h-8 px-3 text-xs')}
                        >
                            Detail
                        </Link>
                    </div>
                </div>
            </div>

            <ConfirmationDialog
                open={completeOpen}
                onOpenChange={setCompleteOpen}
                title="Selesaikan Pertemuan?"
                description="Pastikan proses pelayanan atau pertemuan dengan pengunjung telah selesai."
                confirmText={processing === 'complete' ? 'Menyelesaikan...' : 'Ya, Selesaikan'}
                loading={processing === 'complete'}
                onConfirm={runComplete}
            />
        </div>
    );
}

function AppointmentCard({ apt }: { apt: Appointment }) {
    const [processing, setProcessing] = useState<string | null>(null);
    const [confirmOpen, setConfirmOpen] = useState<'approve' | 'reject' | 'complete' | null>(null);
    const [rescheduleOpen, setRescheduleOpen] = useState(false);
    const [scheduledAt, setScheduledAt] = useState(() => apt.scheduled_at.slice(0, 16));

    const runAction = (action: 'approve' | 'reject' | 'start' | 'complete') => {
        if (processing) {
            return;
        }
        setProcessing(action);
        setConfirmOpen(null);

        if (action === 'start') {
            router.post(`/appointments/${apt.id}/start`, {}, {
                preserveScroll: true,
                onSuccess: () => toast.success('Pertemuan janji temu telah dimulai.'),
                onError: () => toast.error('Gagal memulai pertemuan janji temu.'),
                onFinish: () => setProcessing(null),
            });
            return;
        }

        if (action === 'complete') {
            router.post(`/appointments/${apt.id}/complete`, {}, {
                preserveScroll: true,
                onSuccess: () => toast.success('Pertemuan janji temu telah selesai. Feedback telah diaktifkan untuk pengunjung.'),
                onError: () => toast.error('Gagal menyelesaikan pertemuan janji temu.'),
                onFinish: () => setProcessing(null),
            });
            return;
        }

        const post = action === 'approve' ? approveAppointment : rejectAppointment;
        router.post(post({ appointment: apt.id }).url, action === 'reject' ? { reason: 'Ditolak dari dashboard.' } : {}, {
            preserveScroll: true,
            onSuccess: () => toast.success(action === 'approve' ? 'Janji temu disetujui.' : 'Janji temu ditolak.'),
            onError: () => toast.error('Gagal memproses janji temu.'),
            onFinish: () => setProcessing(null),
        });
    };

    const runReschedule = () => {
        if (processing) {
            return;
        }
        setProcessing('reschedule');
        router.post(rescheduleAppointment({ appointment: apt.id }).url, { scheduled_at: scheduledAt }, {
            preserveScroll: true,
            onSuccess: () => {
                setRescheduleOpen(false);
                toast.success('Janji temu dijadwal ulang.');
            },
            onError: () => toast.error('Gagal menjadwal ulang janji temu.'),
            onFinish: () => setProcessing(null),
        });
    };

    const caps = apt.capabilities;

    return (
        <div className="rounded-xl border border-border bg-card px-3 py-2.5">
            <div className="flex items-start justify-between gap-2">
                <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-medium text-foreground">{apt.visitor?.name ?? '-'}</p>
                    <p className="truncate text-xs text-muted-foreground">{apt.service?.name ?? '-'}</p>
                </div>
                <div className="flex flex-col items-end gap-1">
                    <StatusBadge status={apt.status} />
                    <span className="text-xs text-muted-foreground/70">{formatShortDate(apt.scheduled_at)}</span>
                </div>
            </div>
            {caps?.can_approve || caps?.can_reject || caps?.can_reschedule || caps?.can_start || caps?.can_complete ? (
                <div className="mt-2 flex flex-wrap items-center gap-2 border-t border-border pt-2">
                    {caps.can_approve ? (
                        <button
                            type="button"
                            onClick={() => setConfirmOpen('approve')}
                            disabled={processing !== null}
                            className={quickBtnPrimary}
                        >
                            Setujui
                        </button>
                    ) : null}
                    {caps.can_start ? (
                        <button
                            type="button"
                            onClick={() => runAction('start')}
                            disabled={processing !== null}
                            className={quickBtnPrimary}
                        >
                            <Play className="mr-1 h-3 w-3 fill-current" />
                            Mulai Pertemuan
                        </button>
                    ) : null}
                    {caps.can_complete ? (
                        <button
                            type="button"
                            onClick={() => setConfirmOpen('complete')}
                            disabled={processing !== null}
                            className={cn(quickBtnPrimary, 'bg-emerald-600 hover:bg-emerald-700')}
                        >
                            <CheckCircle className="mr-1 h-3 w-3" />
                            Selesaikan
                        </button>
                    ) : null}
                    {caps.can_reschedule ? (
                        <button
                            type="button"
                            onClick={() => setRescheduleOpen(true)}
                            disabled={processing !== null}
                            className={quickBtnNeutral}
                        >
                            Jadwalkan Ulang
                        </button>
                    ) : null}
                    {caps.can_reject ? (
                        <button
                            type="button"
                            onClick={() => setConfirmOpen('reject')}
                            disabled={processing !== null}
                            className={quickBtnSoftRed}
                        >
                            Tolak
                        </button>
                    ) : null}
                </div>
            ) : null}

            <ConfirmationDialog
                open={confirmOpen === 'approve'}
                onOpenChange={(open) => !open && setConfirmOpen(null)}
                title="Setujui Janji Temu?"
                description={`Apakah Anda yakin ingin menyetujui janji temu dari ${apt.visitor?.name ?? 'pengunjung'}?\n\nLayanan: ${apt.service?.name ?? '-'}\nJadwal: ${formatShortDate(apt.scheduled_at)}`}
                confirmText={processing === 'approve' ? 'Menyetujui...' : 'Setujui'}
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
                title="Selesaikan Pertemuan?"
                description="Pastikan proses pelayanan atau pertemuan dengan pengunjung telah selesai."
                confirmText={processing === 'complete' ? 'Menyelesaikan...' : 'Ya, Selesaikan'}
                loading={processing === 'complete'}
                onConfirm={() => runAction('complete')}
            />

            <ConfirmationDialog
                open={rescheduleOpen}
                onOpenChange={setRescheduleOpen}
                title="Jadwalkan Ulang Janji Temu"
                description={`Pilih jadwal baru untuk ${apt.visitor?.name ?? 'pengunjung'} (${apt.service?.name ?? '-'}).`}
                confirmText={processing === 'reschedule' ? 'Menyimpan...' : 'Simpan'}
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
        router.post(verifyVisit({ visit: visit.id }).url, {}, {
            preserveScroll: true,
            onSuccess: () => toast.success('Kunjungan diverifikasi.'),
            onError: () => toast.error('Gagal memverifikasi kunjungan.'),
            onFinish: () => setProcessing(false),
        });
    };

    return (
        <div className="rounded-xl border border-border bg-card px-3 py-2.5">
            <div className="flex items-start justify-between gap-2">
                <div className="min-w-0 flex-1">
                    <p className="truncate text-sm font-medium text-foreground">{visit.visitor?.name ?? '-'}</p>
                    <p className="truncate text-xs text-muted-foreground">{visit.service?.name ?? '-'}</p>
                </div>
                <div className="flex flex-col items-end gap-1">
                    <VisitStatusBadge status={visit.visit_status} />
                    <span className="text-xs text-muted-foreground/70">{formatShortDate(visit.arrived_at ?? visit.created_at)}</span>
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
                className="flex h-7 w-7 items-center justify-center rounded-lg border border-border bg-card text-sm font-semibold text-muted-foreground transition-[color,box-shadow,opacity] duration-150 hover:text-primary hover:shadow-neo-subtle active:neo-recessed disabled:cursor-not-allowed disabled:opacity-35 disabled:shadow-none"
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
                        'flex h-7 min-w-7 items-center justify-center rounded-lg border px-1.5 text-xs font-semibold tabular-nums transition-[color,background-color,box-shadow] duration-150 active:neo-recessed',
                        page === currentPage
                            ? 'border-primary/20 bg-primary/10 text-primary neo-sunken'
                            : 'border-border bg-card text-muted-foreground hover:text-primary hover:shadow-neo-subtle',
                    )}
                >
                    {page}
                </button>
            ))}

            <button
                type="button"
                onClick={() => onPageChange(currentPage + 1)}
                disabled={currentPage === totalPages}
                className="flex h-7 w-7 items-center justify-center rounded-lg border border-border bg-card text-sm font-semibold text-muted-foreground transition-[color,box-shadow,opacity] duration-150 hover:text-primary hover:shadow-neo-subtle active:neo-recessed disabled:cursor-not-allowed disabled:opacity-35 disabled:shadow-none"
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
    stacked = false,
}: {
    appointments: Appointment[];
    visits: Visit[];
    stacked?: boolean;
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
        <div className={cn('grid min-w-0 gap-4', !stacked && 'lg:grid-cols-2')}>
            <SectionCard
                className="flex h-64 min-w-0 flex-col"
                title="Janji Temu Terbaru"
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
                {appointments.length === 0 ? (
                    <div className="flex min-h-0 flex-1 flex-col justify-center">
                        <EmptyState title="Belum Ada Janji Temu" icon={CalendarDays} />
                    </div>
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
                className="flex h-64 min-w-0 flex-col"
                title="Kunjungan Terbaru"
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
                {visits.length === 0 ? (
                    <div className="flex min-h-0 flex-1 flex-col justify-center">
                        <EmptyState title="Belum Ada Kunjungan" icon={ClipboardCheck} />
                    </div>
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
    activeAppointments,
    latestAppointments,
    latestVisits,
    latestFeedback,
    feedbackByTeam,
    can,
    staff_profile_linked,
    layout_variant,
}: Props) {
    const { auth } = usePage<DashboardPageProps>().props;

    const notificationItems = auth.notifications?.items ?? [];
    const notificationCount = auth.notifications?.unread_count ?? 0;

    const primaryMetrics = [
        { ...kpiCards[0], value: summary.total_visits },
        { ...kpiCards[1], value: summary.total_appointments },
        { ...kpiCards[2], value: summary.waiting },
        { ...kpiCards[3], value: summary.completed },
        { ...kpiCards[4], value: summary.rejected },
    ];

    const opMetrics = [
        { ...opStatus[0], value: summary.walk_in ?? summary.walk_in_today },
        { ...opStatus[1], value: summary.in_service },
        { ...opStatus[2], value: summary.no_show },
    ];

    const today = formatFullDate(new Date());

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Dashboard" />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header */}
                <section className="rounded-xl border border-border bg-card px-4 py-4 neo-raised">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="min-w-0">
                            <h1 className="truncate text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Selamat Datang, {auth.user.name}
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">{today}</p>
                        </div>

                        {can.create_visit ? (
                            <Link
                                href={createVisit().url}
                                className="inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-xs font-semibold text-primary-foreground neo-raised active:neo-recessed sm:text-sm hover:bg-primary/90"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Tambah Kunjungan
                            </Link>
                        ) : null}
                    </div>
                </section>

                {!staff_profile_linked ? (
                    <section className="flex flex-col items-center justify-center rounded-xl border border-border bg-card px-4 py-12 text-center neo-sunken sm:px-6 sm:py-16">
                        <div className="mb-4 flex h-14 w-14 items-center justify-center rounded-full border border-border bg-card text-amber-500 neo-raised">
                            <AlertCircle className="h-6 w-6" />
                        </div>
                        <h3 className="text-sm font-semibold text-foreground">Profil Pegawai Belum Terhubung</h3>
                        <p className="mt-1 max-w-sm text-xs leading-relaxed text-muted-foreground">
                            Akun Anda belum terhubung dengan data pegawai. Hubungi administrator untuk menghubungkan akun Anda dengan profil pegawai.
                        </p>
                    </section>
                ) : (
                <>
                {/* KPI Cards */}
                <section className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-5 sm:gap-3">
                    {primaryMetrics.map((metric) => (
                        <KpiCard key={metric.label} {...metric} />
                    ))}
                </section>

                {/* Operational Status */}
                <section className="rounded-xl border border-border bg-card p-3 neo-sunken">
                    <div className="mb-2 text-xs font-semibold text-foreground">Status Operasional</div>
                    <div className="grid grid-cols-1 gap-2 min-[480px]:grid-cols-3">
                        {opMetrics.map((metric) => (
                            <OpStatusItem key={metric.label} {...metric} />
                        ))}
                    </div>
                </section>

                {/* Notifications */}
                <NotificationCard items={notificationItems} unreadCount={notificationCount} />

                {/* Janji Temu Aktif Section */}
                {activeAppointments && activeAppointments.length > 0 && (
                    <SectionCard
                        title="Janji Temu Aktif"
                        icon={Clock3}
                        action={
                            <span className="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">
                                {activeAppointments.length} Aktif
                            </span>
                        }
                    >
                        <div className="space-y-3">
                            {activeAppointments.map((apt) => (
                                <ActiveAppointmentCard key={apt.id} apt={apt} />
                            ))}
                        </div>
                    </SectionCard>
                )}

                {layout_variant === 'staff' ? (
                    <div className="grid min-w-0 grid-cols-1 items-start gap-4 lg:grid-cols-2">
                        <MeetingCalendar />
                        <RecentDashboardCards
                            appointments={latestAppointments}
                            visits={latestVisits}
                            stacked
                        />
                    </div>
                ) : (
                    <>
                        {/* Meeting Calendar + Admin-only feedback visualization */}
                        <MeetingCalendar feedbackByTeam={feedbackByTeam} />

                        <RecentDashboardCards
                            appointments={latestAppointments}
                            visits={latestVisits}
                        />
                    </>
                )}

                {/* Feedback (Admin and Staff only, hidden for Front Office) */}
                {layout_variant !== 'front_office' && (
                    <SectionCard
                        title="Feedback Terbaru"
                        action={
                            <Link
                                href={feedbackIndex().url}
                                className="inline-flex items-center gap-1 text-xs font-medium text-primary hover:underline"
                            >
                                Lihat
                                <ArrowRight className="h-3 w-3" />
                            </Link>
                        }
                    >
                        {latestFeedback.length === 0 ? (
                            <EmptyState title="Belum Ada Feedback" icon={MessageSquare} />
                        ) : (
                            <div className="space-y-2">
                                {latestFeedback.map((feedback) => (
                                    <Link
                                        key={feedback.id}
                                        href={showFeedback({ feedback: feedback.id }).url}
                                        className="flex items-start gap-3 rounded-xl border border-border bg-card px-3 py-2.5 transition-colors hover:bg-primary/[0.02]"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className="truncate text-sm font-medium text-foreground">
                                                    {feedback.visit?.visitor?.name ?? '-'}
                                                </p>
                                                <div className="flex items-center gap-1 text-amber-400" aria-label={`Rating ${feedback.rating} dari 5`}>
                                                    <span className="flex gap-0.5" aria-hidden="true">
                                                        {Array.from({ length: 5 }, (_, index) => (
                                                            <Star
                                                                key={index}
                                                                className={cn(
                                                                    'h-2.5 w-2.5',
                                                                    index < feedback.rating ? 'fill-current' : 'text-muted-foreground/20',
                                                                )}
                                                            />
                                                        ))}
                                                    </span>
                                                    <span className="text-xs text-muted-foreground">{feedback.rating}/5</span>
                                                </div>
                                            </div>
                                            <p className="mt-0.5 line-clamp-1 text-xs text-muted-foreground">
                                                {feedback.comment || 'Tanpa komentar'}
                                            </p>
                                        </div>
                                        <span className="shrink-0 text-xs text-muted-foreground/70">
                                            {formatDateTime(feedback.submitted_at, {
                                                 day: 'numeric',
                                                 month: 'short',
                                            })}
                                        </span>
                                    </Link>
                                ))}
                            </div>
                        )}
                    </SectionCard>
                )}
                </>
                )}
            </div>
        </AdminDashboardLayout>
    );
}
