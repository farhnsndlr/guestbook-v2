import { Head, Link, usePage } from '@inertiajs/react';
import {
    CalendarPlus,
    Calendar,
    ChevronRight,
    MessageSquare,
    Star,
    User as UserIcon,
} from 'lucide-react';
import { useState } from 'react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import { appointmentStatusConfig } from '@/lib/appointment-status';
import {
    index as appointmentsIndex,
    show as showAppointment,
} from '@/routes/appointments';
import { create as createVisitorAppointment } from '@/routes/appointments/visitor';
import type { Appointment } from '@/types';

type Props = {
    auth: any;
    latestAppointments: Appointment[];
    completedAppointmentsWithoutFeedback?: Appointment[];
};

export default function VisitorDashboard({
    auth,
    latestAppointments,
    completedAppointmentsWithoutFeedback,
}: Props) {
    const page = usePage();
    const canCreateAppointment = page.props.auth?.can?.createAppointment ?? true;

    // Next upcoming (future, non-terminal) appointment from the own-data list.
    const [now] = useState(() => Date.now());
    const upcoming = latestAppointments
        .filter(
            (a) =>
                new Date(a.scheduled_at).getTime() >= now &&
                ['Pending', 'Approved', 'In Progress'].includes(a.status),
        )
        .sort(
            (a, b) =>
                new Date(a.scheduled_at).getTime() -
                new Date(b.scheduled_at).getTime(),
        )[0];

    const formatDate = (iso: string) => {
        const d = new Date(iso);

        if (isNaN(d.getTime())) {
            return iso;
        }

        return d.toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        });
    };

    return (
        <VisitorDashboardLayout>
            <Head title="Beranda" />

            <div className="mx-auto w-full max-w-4xl min-w-0 p-3 sm:p-6 md:p-8">
                <div className="mb-8">
                    <h1 className="mb-2 text-xl leading-tight font-bold tracking-tight break-words text-foreground sm:text-2xl md:text-3xl">
                        <span className="block sm:inline">Selamat Datang,</span>{' '}
                        {auth.user?.name}
                    </h1>
                    <p className="text-muted-foreground">
                        Kelola kunjungan dan janji temu Anda melalui portal ini.
                    </p>
                </div>

                {/* Completed Appointments Feedback Prompt */}
                {completedAppointmentsWithoutFeedback &&
                    completedAppointmentsWithoutFeedback.length > 0 && (
                        <div className="mb-8 space-y-4">
                            {completedAppointmentsWithoutFeedback.map((apt) => (
                                <div
                                    key={apt.id}
                                    className="neo-raised flex flex-col items-start justify-between gap-4 rounded-2xl border-2 border-emerald-500/30 bg-card p-5 sm:flex-row sm:items-center"
                                >
                                    <div className="flex min-w-0 items-start gap-3.5">
                                        <div className="neo-sunken flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                                            <MessageSquare className="h-5 w-5" />
                                        </div>
                                        <div className="min-w-0">
                                            <h3 className="text-base font-bold break-words text-foreground">
                                                Janji Temu Anda Telah Selesai
                                            </h3>
                                            <p className="mt-0.5 text-xs break-words text-muted-foreground sm:text-sm">
                                                Terima kasih telah menggunakan
                                                layanan{' '}
                                                {apt.service?.name ?? 'Ditdaya'}
                                                . Bagaimana pengalaman Anda?
                                            </p>
                                            <p className="mt-1 text-xs break-words text-muted-foreground/80">
                                                {formatDate(apt.scheduled_at)}
                                            </p>
                                        </div>
                                    </div>
                                    <Link
                                        href={
                                            apt.feedback_token
                                                ? `/feedback/${apt.feedback_token}`
                                                : `/feedback`
                                        }
                                        className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex min-h-10 w-full shrink-0 items-center justify-center gap-2 rounded-xl bg-emerald-600 px-5 py-2 text-center text-xs leading-snug font-bold tracking-wide text-white uppercase transition-all duration-200 hover:bg-emerald-700 sm:w-auto sm:text-sm"
                                    >
                                        <Star className="h-4 w-4 fill-current" />
                                        Berikan Feedback
                                    </Link>
                                </div>
                            ))}
                        </div>
                    )}

                {/* Quick Actions */}
                <div className="mb-10 grid grid-cols-1 gap-4 sm:grid-cols-2 md:grid-cols-3">
                    <Tooltip>
                        <TooltipTrigger asChild>
                            <Link
                                href={createVisitorAppointment().url}
                                className={`neo-raised hover:shadow-neo-subtle active:neo-recessed group flex flex-col items-center justify-center gap-3 rounded-2xl border border-border bg-card p-5 text-center transition-all ${
                                    !canCreateAppointment ? 'opacity-70' : ''
                                }`}
                            >
                                <div className="neo-sunken flex h-12 w-12 items-center justify-center rounded-full text-primary">
                                    <CalendarPlus className="h-6 w-6" />
                                </div>
                                <span className="font-semibold text-foreground transition-colors group-hover:text-primary">
                                    Ajukan Janji Temu
                                </span>
                            </Link>
                        </TooltipTrigger>
                        {!canCreateAppointment && (
                            <TooltipContent>
                                Janji temu tidak tersedia di luar jam layanan
                            </TooltipContent>
                        )}
                    </Tooltip>

                    <Link
                        href={appointmentsIndex().url}
                        className="neo-raised hover:shadow-neo-subtle active:neo-recessed group flex flex-col items-center justify-center gap-3 rounded-2xl border border-border bg-card p-5 text-center transition-all"
                    >
                        <div className="neo-sunken flex h-12 w-12 items-center justify-center rounded-full text-primary">
                            <Calendar className="h-6 w-6" />
                        </div>
                        <span className="font-semibold text-foreground transition-colors group-hover:text-primary">
                            Janji Temu Saya
                        </span>
                    </Link>

                    <Link
                        href="/settings/profile"
                        className="neo-raised hover:shadow-neo-subtle active:neo-recessed group flex flex-col items-center justify-center gap-3 rounded-2xl border border-border bg-card p-5 text-center transition-all sm:col-span-2 md:col-span-1"
                    >
                        <div className="neo-sunken flex h-12 w-12 items-center justify-center rounded-full text-primary">
                            <UserIcon className="h-6 w-6" />
                        </div>
                        <span className="font-semibold text-foreground transition-colors group-hover:text-primary">
                            Profil Saya
                        </span>
                    </Link>
                </div>

                {/* Upcoming Appointment */}
                {upcoming && (
                    <div className="mb-6">
                        <div className="mb-3 flex flex-wrap items-start justify-between gap-2">
                            <h2 className="min-w-0 text-lg font-bold break-words text-foreground">
                                Janji Temu Berikutnya
                            </h2>
                            <Link
                                href={
                                    showAppointment({
                                        appointment: upcoming.id,
                                    }).url
                                }
                                className="shrink-0 text-sm font-semibold text-primary hover:text-primary/80"
                            >
                                Lihat Janji Temu
                            </Link>
                        </div>
                        <div className="neo-subtle rounded-2xl border border-border bg-card p-5">
                            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                                <div className="min-w-0">
                                    <h3 className="line-clamp-2 text-base font-bold break-words text-foreground">
                                        {upcoming.service?.name ?? '-'}
                                    </h3>
                                    <p className="mt-1 text-sm break-words text-muted-foreground">
                                        {formatDate(upcoming.scheduled_at)}
                                    </p>
                                </div>
                                <div className="flex shrink-0 items-center gap-1.5 self-start rounded-full border border-white bg-white/50 px-2.5 py-1 sm:self-auto">
                                    <span
                                        className={`h-1.5 w-1.5 rounded-full ${appointmentStatusConfig(upcoming.status).dotColor}`}
                                    />
                                    <span className="text-[11px] font-medium text-muted-foreground">
                                        {
                                            appointmentStatusConfig(
                                                upcoming.status,
                                            ).label
                                        }
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                )}

                {/* Appointment Summary */}
                <div>
                    <div className="mb-4 flex flex-wrap items-start justify-between gap-2">
                        <h2 className="min-w-0 text-lg font-bold break-words text-foreground">
                            Janji Temu Terbaru
                        </h2>
                        <Link
                            href={appointmentsIndex().url}
                            className="shrink-0 text-sm font-semibold text-primary hover:text-primary/80"
                        >
                            Lihat Semua
                        </Link>
                    </div>

                    <div className="neo-subtle rounded-2xl border border-border bg-card p-4 sm:p-6">
                        {latestAppointments.length > 0 ? (
                            <div className="flex flex-col gap-3">
                                {latestAppointments.map((apt) => (
                                    <Link
                                        key={apt.id}
                                        href={
                                            showAppointment({
                                                appointment: apt.id,
                                            }).url
                                        }
                                        className="neo-sunken group flex min-w-0 items-center justify-between gap-2 rounded-xl border border-border bg-card p-3 transition-all hover:border-primary/20 sm:p-4"
                                    >
                                        <div className="min-w-0 flex-1 sm:pr-4">
                                            <h4 className="mb-1 line-clamp-2 text-sm font-semibold break-words text-foreground">
                                                {apt.service?.name ?? '-'}
                                            </h4>
                                            <p className="text-xs break-words text-muted-foreground">
                                                {formatDate(apt.scheduled_at)}
                                            </p>
                                        </div>
                                        <div className="flex shrink-0 items-center gap-2">
                                            <div className="hidden items-center gap-1.5 rounded-full border border-white bg-white/50 px-2.5 py-1 sm:flex">
                                                <span
                                                    className={`h-1.5 w-1.5 rounded-full ${appointmentStatusConfig(apt.status).dotColor}`}
                                                />
                                                <span className="text-[11px] font-medium text-muted-foreground">
                                                    {
                                                        appointmentStatusConfig(
                                                            apt.status,
                                                        ).label
                                                    }
                                                </span>
                                            </div>
                                            <div className="neo-raised flex h-6 w-6 items-center justify-center rounded-full text-muted-foreground/70 group-hover:text-primary">
                                                <ChevronRight className="h-4 w-4" />
                                            </div>
                                        </div>
                                    </Link>
                                ))}
                            </div>
                        ) : (
                            <div className="flex flex-col items-center py-8 text-center sm:py-10">
                                <div className="neo-sunken mb-4 flex h-16 w-16 items-center justify-center rounded-full border border-border bg-card text-muted-foreground/40 sm:h-20 sm:w-20">
                                    <CalendarPlus
                                        className="h-8 w-8 sm:h-10 sm:w-10"
                                        strokeWidth={1.5}
                                    />
                                </div>
                                <h3 className="mb-1 text-lg font-bold text-foreground">
                                    Belum Ada Janji Temu
                                </h3>
                                <p className="mb-6 text-sm text-muted-foreground">
                                    Anda belum memiliki pengajuan janji temu.
                                </p>
                                <Tooltip>
                                    <TooltipTrigger asChild>
                                        <Link
                                            href={createVisitorAppointment().url}
                                            className={`neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex h-[52px] items-center gap-2 rounded-xl bg-primary px-6 text-sm font-semibold tracking-[0.05em] text-primary-foreground uppercase transition-all duration-200 hover:bg-primary/90 ${
                                                !canCreateAppointment ? 'opacity-70' : ''
                                            }`}
                                        >
                                            Ajukan Janji Temu
                                        </Link>
                                    </TooltipTrigger>
                                    {!canCreateAppointment && (
                                        <TooltipContent>
                                            Janji temu tidak tersedia di luar jam layanan
                                        </TooltipContent>
                                    )}
                                </Tooltip>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </VisitorDashboardLayout>
    );
}
VisitorDashboard.layout = null;
