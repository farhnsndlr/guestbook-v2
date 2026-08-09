import { Head, Link, useForm } from '@inertiajs/react';
import { CalendarPlus, Clock, User } from 'lucide-react';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import { show } from '@/routes/appointments';
import type { Appointment, PaginatedData } from '@/types';

type Props = {
    appointments: PaginatedData<Appointment>;
    filters: { status?: string };
};

const statusLabel: Record<string, string> = {
    Pending: 'Menunggu Verifikasi',
    Approved: 'Disetujui',
    Rejected: 'Ditolak',
    Rescheduled: 'Dijadwalkan Ulang',
    Cancelled: 'Dibatalkan',
    'No Show': 'Tidak Hadir',
};

const statusColor: Record<string, string> = {
    Pending: 'bg-amber-50 text-amber-700 border-amber-200',
    Approved: 'bg-green-50 text-green-700 border-green-200',
    Rejected: 'bg-red-50 text-red-600 border-red-200',
    Rescheduled: 'bg-blue-50 text-blue-700 border-blue-200',
    Cancelled: 'bg-gray-50 text-gray-500 border-gray-200',
    'No Show': 'bg-red-50 text-red-600 border-red-200',
};

const statusDot: Record<string, string> = {
    Pending: 'bg-amber-400',
    Approved: 'bg-green-500',
    Rejected: 'bg-red-400',
    Rescheduled: 'bg-blue-400',
    Cancelled: 'bg-gray-400',
    'No Show': 'bg-red-500',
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

            <div className="w-full h-full p-6 md:p-8 max-w-4xl mx-auto flex flex-col">
                <div className="mb-6 sm:mb-8 flex items-end justify-between">
                    <div>
                        <h1 className="text-2xl md:text-3xl font-bold text-[#0d1c2e] tracking-tight mb-2">
                            Janji Temu Saya
                        </h1>
                        <p className="text-[#404751]">
                            Kelola dan pantau pengajuan janji temu Anda.
                        </p>
                    </div>
                    <div className="hidden sm:block">
                        <Link
                            href="/janji-temu"
                            className="inline-flex items-center gap-2 px-5 py-2.5 bg-[#067ac1] text-white neo-raised rounded-xl text-sm font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all"
                        >
                            <CalendarPlus className="w-4 h-4" />
                            Ajukan Janji Temu
                        </Link>
                    </div>
                </div>

                <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 border border-white/40 flex-1">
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
                            className="w-full bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 px-4 py-2.5 text-sm text-[#404751] focus:outline-none focus:ring-2 focus:ring-[#067ac1]/20 transition-all"
                        >
                            <option value="">Semua Status</option>
                            <option value="Pending">Menunggu Verifikasi</option>
                            <option value="Approved">Disetujui</option>
                            <option value="Rejected">Ditolak</option>
                            <option value="Rescheduled">Dijadwalkan Ulang</option>
                            <option value="Cancelled">Dibatalkan</option>
                            <option value="No Show">Tidak Hadir</option>
                        </select>
                    </form>

                    {/* Empty State */}
                    {(!appointments.data || appointments.data.length === 0) && (
                        <>
                            {filterData.status ? (
                                <div className="flex flex-col items-center text-center py-8 sm:py-10">
                                    <div className="w-16 h-16 sm:w-20 sm:h-20 rounded-full bg-[#f0f2f5] neo-sunken flex items-center justify-center border border-white/40 text-[#404751]/40 mb-4">
                                        <CalendarPlus className="w-8 h-8 sm:w-10 sm:h-10" strokeWidth={1.5} />
                                    </div>
                                    <h3 className="text-lg font-bold text-[#0d1c2e] mb-1">Janji Temu Tidak Ditemukan</h3>
                                    <p className="text-sm text-[#404751] mb-6">Belum ada janji temu dengan status tersebut.</p>
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setData('status', '');
                                            get('/appointments', { preserveState: true, preserveScroll: true });
                                        }}
                                        className="inline-flex items-center gap-2 h-[52px] px-6 bg-[#f0f2f5] text-[#404751] neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200"
                                    >
                                        Reset Filter
                                    </button>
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
                        </>
                    )}

                    {/* Appointment List */}
                    {appointments.data && appointments.data.length > 0 && (
                        <div className="grid gap-3">
                            {appointments.data.map((apt: any) => (
                                <Link
                                    key={apt.id}
                                    href={show({ appointment: apt.id }).url}
                                    className="block bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 p-4 sm:p-5 hover:border-[#067ac1]/20 hover:shadow-neo-subtle transition-all group"
                                >
                                    <div className="flex items-start justify-between gap-4">
                                        <div className="flex-1 min-w-0">
                                            <div className="flex items-center gap-2 mb-1.5">
                                                <span className={`inline-flex items-center gap-1 text-[10px] sm:text-[11px] font-semibold px-2 py-0.5 rounded-full border ${statusColor[apt.status] ?? 'bg-gray-50 text-gray-600 border-gray-200'}`}>
                                                    <span className={`w-1.5 h-1.5 rounded-full ${statusDot[apt.status] ?? 'bg-gray-400'}`} />
                                                    {statusLabel[apt.status] ?? apt.status}
                                                </span>
                                            </div>
                                            <h4 className="font-semibold text-[#0d1c2e] text-sm sm:text-base mb-1">
                                                {apt.service?.name ?? '-'}
                                            </h4>
                                            <div className="flex flex-col sm:flex-row sm:items-center gap-0.5 sm:gap-3 text-xs text-[#404751]/70">
                                                <span className="flex items-center gap-1"><User className="w-3 h-3" />{apt.staff?.name ?? '-'}</span>
                                                <span className="hidden sm:inline text-[#404751]/30">·</span>
                                                <span className="flex items-center gap-1"><Clock className="w-3 h-3" />{formatDate(apt.scheduled_at)} · {formatTime(apt.scheduled_at)}</span>
                                            </div>
                                            {apt.purpose && (
                                                <p className="text-xs text-[#404751]/60 mt-1.5 truncate">{apt.purpose}</p>
                                            )}
                                        </div>
                                        <div className="shrink-0 flex items-center text-[#404751]/30 group-hover:text-[#067ac1] transition-colors pt-1">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                                <path d="m9 18 6-6-6-6"/>
                                            </svg>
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
                                    <span key={i} className="inline-flex items-center justify-center w-8 h-8 text-xs text-[#404751]/30 select-none" dangerouslySetInnerHTML={{ __html: link.label }} />
                                );
                                return (
                                    <Link
                                        key={i}
                                        href={link.url}
                                        className={`inline-flex items-center justify-center min-w-[2rem] h-8 px-2 text-xs rounded-lg transition-colors ${link.active ? 'bg-[#067ac1] text-white font-semibold' : 'text-[#404751] hover:bg-[#067ac1]/10'}`}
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
                            className="w-full flex items-center justify-center gap-2 h-12 bg-[#067ac1] text-white neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold active:neo-recessed transition-all"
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
