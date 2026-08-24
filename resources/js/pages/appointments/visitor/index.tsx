import { Head, Link, useForm } from '@inertiajs/react';
import { CalendarPlus, ChevronRight, Clock, User } from 'lucide-react';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import { show } from '@/routes/appointments';
import { appointmentStatusConfig } from '@/lib/appointment-status';
import type { Appointment, PaginatedData } from '@/types';

type Props = {
    appointments: PaginatedData<Appointment>;
    filters: { status?: string };
};

export default function VisitorAppointmentsIndex({ appointments, filters }: Props) {
    const { data: filterData, setData, get, processing } = useForm({
        status: filters.status ?? '',
    });

    const formatDate = (iso: string) => {
        const d = new Date(iso);
        if (isNaN(d.getTime())) return iso;
        return d.toLocaleDateString('id-ID', {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        });
    };

    const formatTime = (iso: string) => {
        const d = new Date(iso);
        if (isNaN(d.getTime())) return '';
        return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) + ' WIB';
    };

    return (
        <VisitorDashboardLayout>
            <Head title="Janji Temu Saya" />

            <div className="w-full min-w-0 max-w-4xl mx-auto flex flex-col p-3 sm:p-6 md:p-8">
                <div className="mb-6 sm:mb-8 flex items-end justify-between">
                    <div>
                        <h1 className="text-xl sm:text-2xl md:text-3xl font-bold text-foreground tracking-tight mb-2">
                            Janji Temu Saya
                        </h1>
                        <p className="text-muted-foreground">
                            Kelola dan pantau pengajuan janji temu Anda.
                        </p>
                    </div>
                    <div className="hidden sm:block">
                        <Link
                            href="/janji-temu"
                            className="inline-flex items-center gap-2 px-5 py-2.5 bg-primary text-primary-foreground neo-raised rounded-xl text-sm font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all hover:bg-primary/90"
                        >
                            <CalendarPlus className="w-4 h-4" />
                            Ajukan Janji Temu
                        </Link>
                    </div>
                </div>

                <div className="bg-card neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 border border-border flex-1">
                    {/* Status Filter */}
                    <form
                        onSubmit={(e) => { e.preventDefault(); get('/appointments'); }}
                        className="mb-5"
                    >
                        <select
                            value={filterData.status}
                            onChange={(e) => {
                                setData('status', e.target.value);
                                get('/appointments', { preserveState: true, preserveScroll: true });
                            }}
                            className="w-full bg-card neo-sunken rounded-xl border border-border px-4 py-2.5 text-sm text-muted-foreground focus:outline-none focus:ring-2 focus:ring-ring transition-all"
                        >
                            <option value="">Semua Status</option>
                            <option value="Pending">Menunggu Verifikasi</option>
                            <option value="Approved">Disetujui</option>
                            <option value="Rejected">Ditolak</option>
                            <option value="Cancelled">Dibatalkan</option>
                            <option value="No Show">Tidak Hadir</option>
                        </select>
                    </form>

                    {/* Empty State */}
                    {(!appointments.data || appointments.data.length === 0) && (
                        <>
                            {filterData.status ? (
                                <div className="flex flex-col items-center text-center py-8 sm:py-10">
                                    <div className="w-16 h-16 sm:w-20 sm:h-20 rounded-full bg-card neo-sunken flex items-center justify-center border border-border text-muted-foreground/40 mb-4">
                                        <CalendarPlus className="w-8 h-8 sm:w-10 sm:h-10" strokeWidth={1.5} />
                                    </div>
                                    <h3 className="text-lg font-bold text-foreground mb-1">Janji Temu Tidak Ditemukan</h3>
                                    <p className="text-sm text-muted-foreground mb-6">Belum ada janji temu dengan status tersebut.</p>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setData('status', '');
                                            get('/appointments', { preserveState: true, preserveScroll: true });
                                        }}
                                        className="inline-flex items-center gap-2 h-[52px] px-6 bg-card text-muted-foreground neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200"
                                    >
                                        Reset Filter
                                    </button>
                                </div>
                            ) : (
                                <div className="flex flex-col items-center text-center py-8 sm:py-10">
                                    <div className="w-16 h-16 sm:w-20 sm:h-20 rounded-full bg-card neo-sunken flex items-center justify-center border border-border text-muted-foreground/40 mb-4">
                                        <CalendarPlus className="w-8 h-8 sm:w-10 sm:h-10" strokeWidth={1.5} />
                                    </div>
                                    <h3 className="text-lg font-bold text-foreground mb-1">Belum Ada Janji Temu</h3>
                                    <p className="text-sm text-muted-foreground mb-6">Anda belum memiliki pengajuan janji temu.</p>
                                    <Link
                                        href="/janji-temu"
                                        className="inline-flex items-center gap-2 h-[52px] px-6 bg-primary text-primary-foreground neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 uppercase hover:bg-primary/90"
                                    >
                                        Ajukan Janji Temu
                                    </Link>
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
                                    className="block bg-card neo-sunken rounded-xl border border-border p-4 sm:p-5 hover:border-primary/20 hover:shadow-neo-subtle transition-all group"
                                >
                                    <div className="flex items-start justify-between gap-4">
                                        <div className="flex-1 min-w-0">
                                            <div className="flex items-center gap-2 mb-1.5">
                                                <span className="inline-flex items-center gap-1 text-[11px] sm:text-xs font-semibold px-2 py-0.5 rounded-full bg-card/50 border border-border">
                                                    <span className={`w-1.5 h-1.5 rounded-full ${appointmentStatusConfig(apt.status).dotColor}`} />
                                                    {appointmentStatusConfig(apt.status).label}
                                                </span>
                                            </div>
                                            <h4 className="font-semibold text-foreground text-sm sm:text-base mb-1">
                                                {apt.service?.name ?? '-'}
                                            </h4>
                                            <div className="flex flex-col sm:flex-row sm:items-center gap-0.5 sm:gap-3 text-xs text-muted-foreground/70">
                                                <span className="flex items-center gap-1"><User className="w-3 h-3" />{apt.staff?.name ?? '-'}</span>
                                                <span className="hidden sm:inline text-muted-foreground/30">·</span>
                                                <span className="flex items-center gap-1"><Clock className="w-3 h-3" />{formatDate(apt.scheduled_at)} · {formatTime(apt.scheduled_at)}</span>
                                            </div>
                                            {apt.purpose && (
                                                <p className="text-xs text-muted-foreground/60 mt-1.5 truncate">{apt.purpose}</p>
                                            )}
                                        </div>
                                        <div className="shrink-0 flex items-center text-muted-foreground/30 group-hover:text-primary transition-colors pt-1">
                                            <ChevronRight className="w-4 h-4" />
                                        </div>
                                    </div>
                                </Link>
                            ))}
                        </div>
                    )}

                    {/* Pagination */}
                    {appointments.data && appointments.data.length > 0 && appointments.last_page > 1 && (
                        <div className="flex items-center justify-center gap-1 mt-6">
                            {appointments.links?.map((link: any, i: number) => {
                                if (!link.url) return (
                                    <span key={i} className="inline-flex items-center justify-center w-8 h-8 text-xs text-muted-foreground/30 select-none" dangerouslySetInnerHTML={{ __html: link.label }} />
                                );
                                return (
                                    <Link
                                        key={i}
                                        href={link.url}
                                        className={`inline-flex items-center justify-center min-w-[2rem] h-8 px-2 text-xs rounded-lg transition-colors ${link.active ? 'bg-primary text-primary-foreground font-semibold' : 'text-muted-foreground hover:bg-primary/10'}`}
                                        dangerouslySetInnerHTML={{ __html: link.label }}
                                        preserveScroll
                                    />
                                );
                            })}
                        </div>
                    )}

                    {/* Mobile CTA */}
                    <div className="mt-6 sm:hidden">
                        <Link
                            href="/janji-temu"
                            className="w-full flex items-center justify-center gap-2 h-12 bg-primary text-primary-foreground neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold active:neo-recessed transition-all hover:bg-primary/90"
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
