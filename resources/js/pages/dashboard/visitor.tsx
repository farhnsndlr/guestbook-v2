import { Head, Link } from '@inertiajs/react';
import { CalendarPlus, Calendar, ChevronRight, User as UserIcon } from 'lucide-react';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import { show as showAppointment } from '@/routes/appointments';
import { appointmentStatusConfig } from '@/lib/appointment-status';
import type { Appointment } from '@/types';

type Props = {
    auth: any;
    latestAppointments: Appointment[];
};

export default function VisitorDashboard({ auth, latestAppointments }: Props) {
    // Next upcoming (future, non-terminal) appointment from the own-data list.
    const now = Date.now();
    const upcoming = latestAppointments
        .filter((a) => new Date(a.scheduled_at).getTime() >= now && ['Pending', 'Approved'].includes(a.status))
        .sort((a, b) => new Date(a.scheduled_at).getTime() - new Date(b.scheduled_at).getTime())[0];

    const formatDate = (iso: string) => {
        const d = new Date(iso);
        if (isNaN(d.getTime())) return iso;
        return d.toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
        });
    };

    return (
        <VisitorDashboardLayout>
            <Head title="Beranda" />

            <div className="w-full max-w-4xl mx-auto min-w-0 p-3 sm:p-6 md:p-8">
                <div className="mb-8">
                    <h1 className="text-xl sm:text-2xl md:text-3xl font-bold text-[#0d1c2e] tracking-tight mb-2">
                        Selamat Datang, {auth.user?.name}
                    </h1>
                    <p className="text-[#404751]">
                        Kelola kunjungan dan janji temu Anda melalui portal ini.
                    </p>
                </div>

                {/* Quick Actions */}
                <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-4 mb-10">
                    <Link
                        href="/janji-temu"
                        className="bg-[#f0f2f5] neo-raised rounded-2xl p-5 border border-white/40 flex flex-col items-center justify-center text-center gap-3 hover:shadow-neo-subtle active:neo-recessed transition-all group"
                    >
                        <div className="w-12 h-12 neo-sunken rounded-full flex items-center justify-center text-[#067ac1]">
                            <CalendarPlus className="w-6 h-6" />
                        </div>
                        <span className="font-semibold text-[#0d1c2e] group-hover:text-[#067ac1] transition-colors">Ajukan Janji Temu</span>
                    </Link>

                    <Link
                        href="/appointments"
                        className="bg-[#f0f2f5] neo-raised rounded-2xl p-5 border border-white/40 flex flex-col items-center justify-center text-center gap-3 hover:shadow-neo-subtle active:neo-recessed transition-all group"
                    >
                        <div className="w-12 h-12 neo-sunken rounded-full flex items-center justify-center text-[#067ac1]">
                            <Calendar className="w-6 h-6" />
                        </div>
                        <span className="font-semibold text-[#0d1c2e] group-hover:text-[#067ac1] transition-colors">Janji Temu Saya</span>
                    </Link>

                    <Link
                        href="/settings/profile"
                        className="bg-[#f0f2f5] neo-raised rounded-2xl p-5 border border-white/40 flex flex-col items-center justify-center text-center gap-3 hover:shadow-neo-subtle active:neo-recessed transition-all group sm:col-span-2 md:col-span-1"
                    >
                        <div className="w-12 h-12 neo-sunken rounded-full flex items-center justify-center text-[#067ac1]">
                            <UserIcon className="w-6 h-6" />
                        </div>
                        <span className="font-semibold text-[#0d1c2e] group-hover:text-[#067ac1] transition-colors">Profil Saya</span>
                    </Link>
                </div>

                {/* Upcoming Appointment */}
                {upcoming && (
                    <div className="mb-6">
                        <div className="flex items-center justify-between mb-3">
                            <h2 className="text-lg font-bold text-[#0d1c2e]">Janji Temu Berikutnya</h2>
                            <Link href={showAppointment({ appointment: upcoming.id }).url} className="text-sm font-semibold text-[#067ac1] hover:text-[#067ac1]/80">
                                Lihat Janji Temu
                            </Link>
                        </div>
                        <div className="bg-[#f0f2f5] neo-raised rounded-2xl p-5 border border-white/40">
                            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div className="min-w-0">
                                    <h3 className="font-bold text-[#0d1c2e] text-base truncate">{upcoming.service?.name ?? '-'}</h3>
                                    <p className="text-sm text-[#404751] mt-1">
                                        {formatDate(upcoming.scheduled_at)} · {upcoming.staff?.name ?? '-'}
                                    </p>
                                </div>
                                <div className="shrink-0 flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white/50 border border-white self-start sm:self-auto">
                                    <span className={`w-1.5 h-1.5 rounded-full ${appointmentStatusConfig(upcoming.status).dotColor}`} />
                                    <span className="text-[11px] font-medium text-[#404751]">
                                        {appointmentStatusConfig(upcoming.status).label}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>
                )}

                {/* Appointment Summary */}
                <div>
                    <div className="flex items-center justify-between mb-4">
                        <h2 className="text-lg font-bold text-[#0d1c2e]">Janji Temu Terbaru</h2>
                        <Link href="/appointments" className="text-sm font-semibold text-[#067ac1] hover:text-[#067ac1]/80">
                            Lihat Semua
                        </Link>
                    </div>

                    <div className="bg-[#f0f2f5] neo-raised rounded-2xl p-6 border border-white/40">
                        {latestAppointments.length > 0 ? (
                            <div className="flex flex-col gap-3">
                                {latestAppointments.map((apt) => (
                                    <Link
                                        key={apt.id}
                                        href={showAppointment({ appointment: apt.id }).url}
                                        className="flex items-center justify-between bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 p-4 hover:border-[#067ac1]/20 transition-all group"
                                    >
                                        <div className="min-w-0 flex-1 pr-4">
                                            <h4 className="font-semibold text-[#0d1c2e] text-sm truncate mb-1">
                                                {apt.service?.name ?? '-'}
                                            </h4>
                                            <p className="text-xs text-[#404751] truncate">
                                                {formatDate(apt.scheduled_at)} · {apt.staff?.name ?? '-'}
                                            </p>
                                        </div>
                                        <div className="shrink-0 flex items-center gap-2">
                                            <div className="hidden sm:flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-white/50 border border-white">
                                                <span className={`w-1.5 h-1.5 rounded-full ${appointmentStatusConfig(apt.status).dotColor}`} />
                                                <span className="text-[11px] font-medium text-[#404751]">
                                                    {appointmentStatusConfig(apt.status).label}
                                                </span>
                                            </div>
                                            <div className="w-6 h-6 rounded-full neo-raised flex items-center justify-center text-[#404751]/50 group-hover:text-[#067ac1]">
                                                <ChevronRight className="w-4 h-4" />
                                            </div>
                                        </div>
                                    </Link>
                                ))}
                            </div>
                        ) : (
                            <div className="flex flex-col items-center text-center py-8 sm:py-10">
                                <div className="w-16 h-16 sm:w-20 sm:h-20 rounded-full bg-[#f0f2f5] neo-sunken flex items-center justify-center border border-white/40 text-[#404751]/40 mb-4">
                                    <CalendarPlus className="w-8 h-8 sm:w-10 sm:h-10" strokeWidth={1.5} />
                                </div>
                                <h3 className="text-lg font-bold text-[#0d1c2e] mb-1">Belum Ada Janji Temu</h3>
                                <p className="text-sm text-[#404751] mb-6">Anda belum memiliki pengajuan janji temu.</p>
                                <Link
                                    href="/janji-temu"
                                    className="inline-flex items-center gap-2 h-[52px] px-6 bg-[#067ac1] text-white neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 uppercase"
                                >
                                    Ajukan Janji Temu
                                </Link>
                            </div>
                        )}
                    </div>
                </div>
            </div>
        </VisitorDashboardLayout>
    );
}
VisitorDashboard.layout = null;