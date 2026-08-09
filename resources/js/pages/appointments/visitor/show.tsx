import { Head, Link, useForm } from '@inertiajs/react';
import { FileText, AlertCircle, CheckCircle, XCircle, Clock, Calendar, CalendarPlus } from 'lucide-react';
import { useState } from 'react';
import { Spinner } from '@/components/ui/spinner';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import type { Appointment } from '@/types';

type Props = {
    appointment: Appointment & {
        assignment_letter?: {
            id: string;
            file_path: string;
            file_name: string;
            file_size: number;
        } | null;
    };
    transitions: {
        can_approve: boolean;
        can_reject: boolean;
        can_cancel: boolean;
        can_reschedule: boolean;
        can_no_show: boolean;
    };
    can: {
        update: boolean;
        delete: boolean;
    };
};

const statusLabel: Record<string, string> = {
    Pending: 'Menunggu Verifikasi',
    Approved: 'Disetujui',
    Rejected: 'Ditolak',
    Rescheduled: 'Dijadwalkan Ulang',
    Cancelled: 'Dibatalkan',
    'No Show': 'Tidak Hadir',
};

const statusDot: Record<string, string> = {
    Pending: 'bg-amber-400',
    Approved: 'bg-green-500',
    Rejected: 'bg-red-400',
    Rescheduled: 'bg-blue-400',
    Cancelled: 'bg-gray-400',
    'No Show': 'bg-red-500',
};

const statusBg: Record<string, string> = {
    Pending: 'bg-amber-50 border-amber-200',
    Approved: 'bg-green-50 border-green-200',
    Rescheduled: 'bg-blue-50 border-blue-200',
};

export default function VisitorAppointmentShow({ appointment, transitions, can }: Props) {
    const canCancel = can.update && transitions.can_cancel;
    const canReschedule = can.update && transitions.can_reschedule;

    const [cancelModalOpen, setCancelModalOpen] = useState(false);
    const [cancelSuccess, setCancelSuccess] = useState(false);

    const [rescheduleModalOpen, setRescheduleModalOpen] = useState(false);
    const [rescheduleSuccess, setRescheduleSuccess] = useState(false);

    const { post: cancelPost, processing: cancelProcessing } = useForm();
    const { data: rescheduleData, setData: setRescheduleData, post: reschedulePost, processing: rescheduleProcessing, errors: rescheduleErrors, clearErrors: clearRescheduleErrors } = useForm({
        scheduled_at: '',
        remarks: '',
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

    const formatFileSize = (bytes: number) => {
        if (bytes < 1024) return bytes + ' B';
        if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    };

    const handleCancel = () => {
        cancelPost(`/appointments/${appointment.id}/cancel`, {
            preserveScroll: true,
            onSuccess: () => {
                setCancelModalOpen(false);
                setCancelSuccess(true);
            },
        });
    };

    const handleReschedule = () => {
        if (!rescheduleData.scheduled_at) {
            return;
        }
        reschedulePost(`/appointments/${appointment.id}/reschedule`, {
            preserveScroll: true,
            onSuccess: () => {
                setRescheduleModalOpen(false);
                setRescheduleSuccess(true);
                setRescheduleData('scheduled_at', '');
                setRescheduleData('remarks', '');
            },
        });
    };

    const status = appointment.status;
    const letter = appointment.assignment_letter;

    return (
        <VisitorDashboardLayout>
            <Head title="Detail Janji Temu" />

            {/* Cancel Success Overlay */}
            {cancelSuccess && (
                <div className="fixed inset-0 z-[60] flex items-center justify-center bg-[#0d1c2e]/40 p-4 sm:p-6 transition-opacity">
                    <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 max-w-sm w-full border border-white/40 flex flex-col items-center text-center">
                        <div className="w-16 h-16 sm:w-20 sm:h-20 mb-5 sm:mb-6 rounded-full bg-[#f0f2f5] neo-sunken flex items-center justify-center border border-white/20 text-[#067ac1]">
                            <CheckCircle className="w-8 h-8 sm:w-10 sm:h-10 opacity-90" strokeWidth={1.5} />
                        </div>
                        <h3 className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight mb-3">
                            Janji Temu Dibatalkan
                        </h3>
                        <p className="text-sm text-[#404751] leading-relaxed mb-6 max-w-[320px]">
                            Janji temu berhasil dibatalkan.
                        </p>
                        <Link
                            href="/appointments"
                            className="w-full flex items-center justify-center gap-2 h-[52px] px-6 bg-[#067ac1] text-white rounded-xl shadow-sm text-sm tracking-[0.05em] font-semibold hover:bg-[#0568a5] active:scale-[0.98] transition-all duration-200"
                        >
                            Kembali ke Janji Temu Saya
                        </Link>
                    </div>
                </div>
            )}

            {/* Reschedule Success Overlay */}
            {rescheduleSuccess && (
                <div className="fixed inset-0 z-[60] flex items-center justify-center bg-[#0d1c2e]/40 p-4 sm:p-6 transition-opacity">
                    <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 max-w-sm w-full border border-white/40 flex flex-col items-center text-center">
                        <div className="w-16 h-16 sm:w-20 sm:h-20 mb-5 sm:mb-6 rounded-full bg-[#f0f2f5] neo-sunken flex items-center justify-center border border-white/20 text-[#067ac1]">
                            <CheckCircle className="w-8 h-8 sm:w-10 sm:h-10 opacity-90" strokeWidth={1.5} />
                        </div>
                        <h3 className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight mb-3">
                            Jadwal Berhasil Diajukan
                        </h3>
                        <p className="text-sm text-[#404751] leading-relaxed mb-6">
                            Jadwal pertemuan Anda berhasil diperbarui dan sedang menunggu verifikasi.
                        </p>
                        <button
                            type="button"
                            onClick={() => setRescheduleSuccess(false)}
                            className="w-full flex items-center justify-center gap-2 h-[52px] px-6 bg-[#067ac1] text-white rounded-xl shadow-sm text-sm tracking-[0.05em] font-semibold hover:bg-[#0568a5] active:scale-[0.98] transition-all duration-200"
                        >
                            Baik, Saya Mengerti
                        </button>
                    </div>
                </div>
            )}

            {/* Reschedule Modal */}
            {rescheduleModalOpen && (
                <div className="fixed inset-0 z-[60] flex items-center justify-center bg-[#0d1c2e]/40 p-4 sm:p-6 transition-opacity">
                    <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 max-w-md w-full border border-white/40 flex flex-col items-center text-center">
                        <div className="w-16 h-16 sm:w-20 sm:h-20 mb-5 sm:mb-6 rounded-full bg-[#f0f2f5] neo-sunken flex items-center justify-center border border-white/20 text-[#067ac1]">
                            <CalendarPlus className="w-8 h-8 sm:w-10 sm:h-10 opacity-90" strokeWidth={1.5} />
                        </div>
                        <h3 className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight mb-3">
                            Jadwalkan Ulang
                        </h3>
                        <p className="text-sm text-[#404751] leading-relaxed mb-6">
                            Pilih jadwal baru untuk janji temu Anda.
                        </p>
                        <div className="w-full space-y-4 mb-6 text-left">
                            <div className="grid gap-2">
                                <label htmlFor="scheduled_at" className="text-xs font-semibold text-[#404751]/70 pl-1">
                                    Tanggal & Waktu Pertemuan <span className="text-red-400">*</span>
                                </label>
                                <input
                                    id="scheduled_at"
                                    type="datetime-local"
                                    value={rescheduleData.scheduled_at}
                                    onChange={(e) => {
                                        setRescheduleData('scheduled_at', e.target.value);
                                        clearRescheduleErrors('scheduled_at');
                                    }}
                                    disabled={rescheduleProcessing}
                                    className={`w-full bg-[#f0f2f5] neo-sunken rounded-xl border px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-[#067ac1]/20 transition-all ${rescheduleErrors.scheduled_at ? 'border-red-300 focus:ring-red-500/20' : 'border-white/40'}`}
                                />
                                {rescheduleErrors.scheduled_at && (
                                    <p className="text-sm font-medium text-red-500 mt-1 pl-1">
                                        {rescheduleErrors.scheduled_at.includes('required') ? 'Jadwal baru wajib diisi.' :
                                         rescheduleErrors.scheduled_at.includes('past') || rescheduleErrors.scheduled_at.includes('mendatang') ? 'Jadwal yang dipilih harus merupakan waktu yang akan datang.' :
                                         rescheduleErrors.scheduled_at}
                                    </p>
                                )}
                            </div>
                            <div className="grid gap-2">
                                <label htmlFor="remarks" className="text-xs font-semibold text-[#404751]/70 pl-1">
                                    Catatan <span className="text-xs text-[#404751]/40">(Opsional)</span>
                                </label>
                                <textarea
                                    id="remarks"
                                    rows={2}
                                    value={rescheduleData.remarks}
                                    onChange={(e) => setRescheduleData('remarks', e.target.value)}
                                    disabled={rescheduleProcessing}
                                    placeholder="Alasan jadwal ulang..."
                                    className="w-full bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-[#067ac1]/20 transition-all resize-none"
                                />
                            </div>
                        </div>
                        <div className="flex gap-3 w-full">
                            <button
                                type="button"
                                onClick={() => {
                                    setRescheduleModalOpen(false);
                                    clearRescheduleErrors();
                                }}
                                disabled={rescheduleProcessing}
                                className="flex-1 flex items-center justify-center h-[52px] px-4 bg-[#f0f2f5] text-[#404751] neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30 disabled:opacity-50"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                onClick={handleReschedule}
                                disabled={rescheduleProcessing || !rescheduleData.scheduled_at}
                                className="flex-1 flex items-center justify-center gap-2 h-[52px] px-4 bg-[#067ac1] text-white rounded-xl shadow-sm text-sm tracking-[0.05em] font-semibold hover:bg-[#0568a5] active:scale-[0.98] transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30 disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                {rescheduleProcessing && <Spinner className="w-4 h-4" />}
                                {rescheduleProcessing ? 'Menjadwalkan...' : 'Jadwalkan Ulang'}
                            </button>
                        </div>
                    </div>
                    <div className="absolute inset-0 -z-10" onClick={() => !rescheduleProcessing && setRescheduleModalOpen(false)} />
                </div>
            )}

            {/* Cancel Confirmation Modal */}
            {cancelModalOpen && (
                <div className="fixed inset-0 z-[60] flex items-center justify-center bg-[#0d1c2e]/40 p-4 sm:p-6 transition-opacity">
                    <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 max-w-sm w-full border border-white/40 flex flex-col items-center text-center">
                        <div className="w-16 h-16 sm:w-20 sm:h-20 mb-5 sm:mb-6 rounded-full bg-[#f0f2f5] neo-sunken flex items-center justify-center border border-white/20 text-red-500">
                            <AlertCircle className="w-8 h-8 sm:w-10 sm:h-10 opacity-90" strokeWidth={1.5} />
                        </div>
                        <h3 className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight mb-3">
                            Batalkan Janji Temu?
                        </h3>
                        <p className="text-sm text-[#404751] leading-relaxed mb-6">
                            Apakah Anda yakin ingin membatalkan janji temu ini?
                        </p>
                        <div className="w-full space-y-3 text-sm text-[#404751] mb-6 text-left">
                            <div className="flex justify-between border-b border-white/30 pb-2">
                                <span className="text-[#404751]/70">Layanan</span>
                                <span className="font-semibold text-right">{appointment.service?.name ?? '-'}</span>
                            </div>
                            <div className="flex justify-between border-b border-white/30 pb-2">
                                <span className="text-[#404751]/70">Pegawai</span>
                                <span className="font-semibold text-right">{appointment.staff?.name ?? '-'}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-[#404751]/70">Jadwal</span>
                                <span className="font-semibold text-right">{formatDate(appointment.scheduled_at)}</span>
                            </div>
                        </div>
                        <div className="flex gap-3 w-full">
                            <button
                                type="button"
                                onClick={() => setCancelModalOpen(false)}
                                disabled={cancelProcessing}
                                className="flex-1 flex items-center justify-center h-[52px] px-4 bg-[#f0f2f5] text-[#404751] neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30 disabled:opacity-50"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                onClick={handleCancel}
                                disabled={cancelProcessing}
                                className="flex-1 flex items-center justify-center gap-2 h-[52px] px-4 bg-red-500 text-white rounded-xl shadow-sm text-sm tracking-[0.05em] font-semibold hover:bg-red-600 active:scale-[0.98] transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-red-400/30 disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                {cancelProcessing && <Spinner className="w-4 h-4" />}
                                {cancelProcessing ? 'Membatalkan...' : 'Ya, Batalkan'}
                            </button>
                        </div>
                    </div>
                    <div className="absolute inset-0 -z-10" onClick={() => !cancelProcessing && setCancelModalOpen(false)} />
                </div>
            )}

            <div className="w-full h-full p-6 md:p-8 max-w-3xl mx-auto flex flex-col">
                <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 border border-white/40 flex-1">
                    {/* Header with back button */}
                    <div className="flex items-start mb-5 relative">
                        <div className="shrink-0 -ml-2 -mt-1 relative z-10">
                            <Link
                                href="/appointments"
                                className="inline-flex w-10 h-10 items-center justify-center rounded-full bg-[#f0f2f5] text-[#404751] hover:text-[#067ac1] neo-raised hover:shadow-neo-subtle active:neo-recessed transition-all focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30"
                                aria-label="Kembali ke Janji Temu Saya"
                            >
                                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                    <path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>
                                </svg>
                            </Link>
                        </div>
                        <div className="flex-1 space-y-1 pt-1 -ml-8 pr-2 text-center">
                            <h2 className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight">Detail Janji Temu</h2>
                        </div>
                    </div>

                            {/* Status Badge */}
                            <div className={`flex items-center justify-center gap-2 py-3 px-4 rounded-xl border mb-6 ${statusBg[status] ?? 'bg-gray-50 border-gray-200'}`}>
                                <span className={`w-2.5 h-2.5 rounded-full ${statusDot[status] ?? 'bg-gray-400'}`} />
                                <span className="text-sm font-semibold text-[#0d1c2e]">
                                    {statusLabel[status] ?? status}
                                </span>
                            </div>

                            {/* Cancelled success banner (inline after page reload) */}
                            {/* ponytail: handled by flash message if we reload, or status change inline */}

                            {/* Divider */}
                            <div className="border-t border-white/40 mb-6" />

                            {/* Informasi Pertemuan */}
                            <div className="space-y-5">
                                <h3 className="text-sm font-semibold text-[#404751]/70 uppercase tracking-[0.05em]">Informasi Pertemuan</h3>

                                <div className="space-y-4">
                                    {/* Layanan */}
                                    <div>
                                        <span className="text-xs font-semibold text-[#404751]/50 uppercase tracking-[0.03em]">Layanan</span>
                                        <p className="text-sm text-[#0d1c2e] font-medium mt-0.5">{appointment.service?.name ?? '-'}</p>
                                    </div>

                                    {/* Pegawai */}
                                    <div>
                                        <span className="text-xs font-semibold text-[#404751]/50 uppercase tracking-[0.03em]">Pegawai yang Dituju</span>
                                        <p className="text-sm text-[#0d1c2e] font-medium mt-0.5">{appointment.staff?.name ?? '-'}</p>
                                    </div>

                                    {/* Jadwal */}
                                    <div>
                                        <span className="text-xs font-semibold text-[#404751]/50 uppercase tracking-[0.03em]">Jadwal Pertemuan</span>
                                        <p className="text-sm text-[#0d1c2e] font-medium mt-0.5 flex items-center gap-2">
                                            <Calendar className="w-4 h-4 text-[#404751]/50 shrink-0" />
                                            {formatDate(appointment.scheduled_at)}
                                            <span className="text-[#404751]/30">·</span>
                                            <Clock className="w-4 h-4 text-[#404751]/50 shrink-0" />
                                            {formatTime(appointment.scheduled_at)}
                                        </p>
                                    </div>

                                    {/* Tujuan / Keperluan */}
                                    <div>
                                        <span className="text-xs font-semibold text-[#404751]/50 uppercase tracking-[0.03em]">Tujuan / Keperluan</span>
                                        <p className="text-sm text-[#0d1c2e] font-medium mt-0.5">{appointment.purpose || '-'}</p>
                                    </div>

                                    {/* Keterangan */}
                                    {appointment.description && (
                                        <div>
                                            <span className="text-xs font-semibold text-[#404751]/50 uppercase tracking-[0.03em]">Keterangan</span>
                                            <p className="text-sm text-[#0d1c2e] font-medium mt-0.5">{appointment.description}</p>
                                        </div>
                                    )}

                                    {/* Tanggal Pengajuan */}
                                    <div>
                                        <span className="text-xs font-semibold text-[#404751]/50 uppercase tracking-[0.03em]">Tanggal Pengajuan</span>
                                        <p className="text-sm text-[#0d1c2e] font-medium mt-0.5">{formatDate(appointment.created_at)}</p>
                                    </div>
                                </div>
                            </div>

                            {/* Rejection Reason */}
                            {status === 'Rejected' && appointment.rejection_reason && (
                                <>
                                    <div className="border-t border-white/40 my-6" />
                                    <div>
                                        <h3 className="text-sm font-semibold text-red-500 uppercase tracking-[0.05em] mb-3">Alasan Penolakan</h3>
                                        <div className="bg-red-50 neo-sunken rounded-xl border border-red-100 p-4">
                                            <p className="text-sm text-red-700">{appointment.rejection_reason}</p>
                                        </div>
                                    </div>
                                </>
                            )}

                            {/* Surat Tugas */}
                            <div className="border-t border-white/40 my-6" />
                            <div>
                                <h3 className="text-sm font-semibold text-[#404751]/70 uppercase tracking-[0.05em] mb-3">Surat Tugas</h3>
                                {letter ? (
                                    <div className="flex items-center justify-between bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 px-4 py-3">
                                        <div className="flex items-center gap-3 min-w-0">
                                            <FileText className="w-4 h-4 text-[#067ac1] shrink-0" />
                                            <div className="text-sm text-[#404751] truncate">
                                                <span className="font-medium">{letter.file_name}</span>
                                                <span className="text-[#404751]/50 ml-2 text-xs">{formatFileSize(letter.file_size)}</span>
                                            </div>
                                        </div>
                                        <a
                                            href={`/appointments/${appointment.id}/letter`}
                                            className="shrink-0 ml-3 text-xs font-semibold text-[#067ac1] hover:text-[#067ac1]/80 transition-colors"
                                        >
                                            Lihat Surat Tugas
                                        </a>
                                    </div>
                                ) : (
                                    <div className="bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 p-4 text-center">
                                        <p className="text-sm text-[#404751]/50">Belum ada surat tugas.</p>
                                    </div>
                                )}
                            </div>

                            {/* Actions */}
                            {(canReschedule || canCancel) && (
                                <div className="border-t border-white/40 my-6" />
                            )}

                            <div className="flex flex-col gap-3">
                                {canReschedule && (
                                    <button
                                        type="button"
                                        onClick={() => setRescheduleModalOpen(true)}
                                        className="w-full flex items-center justify-center gap-2 h-[52px] px-6 bg-[#067ac1] text-white neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30"
                                    >
                                        <CalendarPlus className="w-4 h-4" />
                                        Jadwalkan Ulang
                                    </button>
                                )}

                                {canCancel && (
                                    <button
                                        type="button"
                                        onClick={() => setCancelModalOpen(true)}
                                        className="w-full flex items-center justify-center gap-2 h-[52px] px-6 bg-[#f0f2f5] text-red-500 neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 border border-red-100 focus:outline-none focus:ring-2 focus:ring-red-400/30"
                                    >
                                        <XCircle className="w-4 h-4" />
                                        Batalkan Janji Temu
                                    </button>
                                )}
                            </div>
                        </div>
                    </div>
        </VisitorDashboardLayout>
    );
}

VisitorAppointmentShow.layout = null;
