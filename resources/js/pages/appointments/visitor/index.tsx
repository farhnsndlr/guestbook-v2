import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { CalendarPlus, ChevronRight, Clock, History } from 'lucide-react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import { appointmentStatusConfig } from '@/lib/appointment-status';
import { index, show } from '@/routes/appointments';
import { create as createVisitorAppointment } from '@/routes/appointments/visitor';
import type { Appointment, PaginatedData } from '@/types';

type Props = {
    appointments: PaginatedData<Appointment>;
    filters: { status?: string };
};

export default function VisitorAppointmentsIndex({
    appointments,
    filters,
}: Props) {
    const page = usePage();
    const canCreateAppointment = page.props.auth?.can?.createAppointment ?? true;

    const {
        data: filterData,
        setData,
        get,
    } = useForm({
        status: filters.status ?? '',
    });

    const formatDate = (iso: string) => {
        const d = new Date(iso);

        if (isNaN(d.getTime())) {
            return iso;
        }

        return d.toLocaleDateString('id-ID', {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        });
    };

    const formatTime = (iso: string) => {
        const d = new Date(iso);

        if (isNaN(d.getTime())) {
            return '';
        }

        return (
            d.toLocaleTimeString('id-ID', {
                hour: '2-digit',
                minute: '2-digit',
            }) + ' WIB'
        );
    };

    return (
        <VisitorDashboardLayout>
            <Head title="Janji Temu Saya" />

            <div className="mx-auto flex w-full max-w-4xl min-w-0 flex-col p-3 sm:p-6 md:p-8">
                <div className="mb-6 flex items-end justify-between sm:mb-8">
                    <div>
                        <h1 className="mb-2 text-xl font-bold tracking-tight text-foreground sm:text-2xl md:text-3xl">
                            Janji Temu Saya
                        </h1>
                        <p className="text-muted-foreground">
                            Kelola dan pantau pengajuan janji temu Anda.
                        </p>
                    </div>
                    <div className="hidden sm:block">
                        <Tooltip>
                            <TooltipTrigger asChild>
                                <Link
                                    href={createVisitorAppointment().url}
                                    className={`neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex items-center gap-2 rounded-xl bg-primary px-5 py-2.5 text-sm font-semibold text-primary-foreground transition-all hover:bg-primary/90 ${
                                        !canCreateAppointment ? 'opacity-70' : ''
                                    }`}
                                >
                                    <CalendarPlus className="h-4 w-4" />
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
                </div>

                <div className="neo-subtle flex-1 rounded-2xl border border-border bg-card p-6 sm:rounded-3xl sm:p-8">
                    {/* Status Filter */}
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            get(index().url);
                        }}
                        className="mb-5"
                    >
                        <select
                            value={filterData.status}
                            onChange={(e) => {
                                setData('status', e.target.value);
                                get(index().url, {
                                    preserveState: true,
                                    preserveScroll: true,
                                });
                            }}
                            className="neo-sunken w-full rounded-xl border border-border bg-card px-4 py-2.5 text-sm text-muted-foreground transition-all focus:ring-2 focus:ring-ring focus:outline-none"
                        >
                            <option value="">Semua Status</option>
                            <option value="Pending">Menunggu Verifikasi</option>
                            <option value="Approved">Disetujui</option>
                            <option value="In Progress">
                                Sedang Berlangsung
                            </option>
                            <option value="Completed">Selesai</option>
                            <option value="Rejected">Ditolak</option>
                            <option value="Cancelled">Dibatalkan</option>
                            <option value="No Show">Tidak Hadir</option>
                        </select>
                    </form>

                    {/* Empty State */}
                    {(!appointments.data || appointments.data.length === 0) && (
                        <>
                            {filterData.status ? (
                                <div className="flex flex-col items-center py-8 text-center sm:py-10">
                                    <div className="neo-sunken mb-4 flex h-16 w-16 items-center justify-center rounded-full border border-border bg-card text-muted-foreground/40 sm:h-20 sm:w-20">
                                        <CalendarPlus
                                            className="h-8 w-8 sm:h-10 sm:w-10"
                                            strokeWidth={1.5}
                                        />
                                    </div>
                                    <h3 className="mb-1 text-lg font-bold text-foreground">
                                        Janji Temu Tidak Ditemukan
                                    </h3>
                                    <p className="mb-6 text-sm text-muted-foreground">
                                        Belum ada janji temu dengan status
                                        tersebut.
                                    </p>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setData('status', '');
                                            get(index().url, {
                                                preserveState: true,
                                                preserveScroll: true,
                                            });
                                        }}
                                        className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex h-[52px] items-center gap-2 rounded-xl bg-card px-6 text-sm font-semibold tracking-[0.05em] text-muted-foreground transition-all duration-200"
                                    >
                                        Reset Filter
                                    </button>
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
                                        Anda belum memiliki pengajuan janji
                                        temu.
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
                        </>
                    )}

                    {/* Appointment List */}
                    {appointments.data && appointments.data.length > 0 && (
                        <div className="grid gap-3">
                            {appointments.data.map((apt: any) => (
                                <Link
                                    key={apt.id}
                                    href={show({ appointment: apt.id }).url}
                                    className="neo-sunken hover:shadow-neo-subtle group block rounded-xl border border-border bg-card p-4 transition-all hover:border-primary/20 sm:p-5"
                                >
                                    <div className="flex items-start justify-between gap-4">
                                        <div className="min-w-0 flex-1">
                                            <div className="mb-1.5 flex items-center gap-2">
                                                <span className="inline-flex items-center gap-1 rounded-full border border-border bg-card/50 px-2 py-0.5 text-[11px] font-semibold sm:text-xs">
                                                    <span
                                                        className={`h-1.5 w-1.5 rounded-full ${appointmentStatusConfig(apt.status).dotColor}`}
                                                    />
                                                    {
                                                        appointmentStatusConfig(
                                                            apt.status,
                                                        ).label
                                                    }
                                                </span>
                                            </div>
                                            <h4 className="mb-1 text-sm font-semibold text-foreground sm:text-base">
                                                {apt.service?.name ?? '-'}
                                            </h4>
                                            <div className="flex flex-col gap-0.5 text-xs text-muted-foreground/70 sm:flex-row sm:items-center sm:gap-3">
                                                <span className="flex items-center gap-1">
                                                    <Clock className="h-3 w-3" />
                                                    {formatDate(
                                                        apt.scheduled_at,
                                                    )}{' '}
                                                    ·{' '}
                                                    {formatTime(
                                                        apt.scheduled_at,
                                                    )}
                                                </span>
                                                {apt.schedule_changed && (
                                                    <span className="mt-1 inline-flex w-fit items-center gap-1 rounded-full border border-amber-300 bg-amber-50 px-2 py-0.5 font-semibold text-amber-800 sm:mt-0">
                                                        <History className="h-3 w-3" />
                                                        Jadwal Diperbarui
                                                    </span>
                                                )}
                                            </div>
                                            {apt.purpose && (
                                                <p className="mt-1.5 truncate text-xs text-muted-foreground/60">
                                                    {apt.purpose}
                                                </p>
                                            )}
                                        </div>
                                        <div className="flex shrink-0 items-center pt-1 text-muted-foreground/30 transition-colors group-hover:text-primary">
                                            <ChevronRight className="h-4 w-4" />
                                        </div>
                                    </div>
                                </Link>
                            ))}
                        </div>
                    )}

                    {/* Pagination */}
                    {appointments.data &&
                        appointments.data.length > 0 &&
                        appointments.last_page > 1 && (
                            <div className="mt-6 flex items-center justify-center gap-1">
                                {appointments.links?.map(
                                    (link: any, i: number) => {
                                        if (!link.url) {
                                            return (
                                                <span
                                                    key={i}
                                                    className="inline-flex h-8 w-8 items-center justify-center text-xs text-muted-foreground/30 select-none"
                                                    dangerouslySetInnerHTML={{
                                                        __html: link.label,
                                                    }}
                                                />
                                            );
                                        }

                                        return (
                                            <Link
                                                key={i}
                                                href={link.url}
                                                className={`inline-flex h-8 min-w-[2rem] items-center justify-center rounded-lg px-2 text-xs transition-colors ${link.active ? 'bg-primary font-semibold text-primary-foreground' : 'text-muted-foreground hover:bg-primary/10'}`}
                                                dangerouslySetInnerHTML={{
                                                    __html: link.label,
                                                }}
                                                preserveScroll
                                            />
                                        );
                                    },
                                )}
                            </div>
                        )}

                    {/* Mobile CTA */}
                    <div className="mt-6 sm:hidden">
                        <Link
                            href="/janji-temu"
                            className="neo-raised active:neo-recessed flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-primary text-sm font-semibold tracking-[0.05em] text-primary-foreground transition-all hover:bg-primary/90"
                        >
                            AJUKAN JANJI TEMU
                        </Link>
                    </div>
                </div>
            </div>
        </VisitorDashboardLayout>
    );
}

VisitorAppointmentsIndex.layout = null;
