import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    FileText,
    AlertCircle,
    CheckCircle,
    XCircle,
    Clock,
    Calendar,
    History,
    Pencil,
    MessageSquare,
    Star,
} from 'lucide-react';
import { useState } from 'react';
import { AssignmentLetterPreview } from '@/components/assignment-letter-preview';
import VisitorConfirmModal from '@/components/visitor-confirm-modal';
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
        feedback?: { id: string } | null;
    };
    transitions: {
        can_approve: boolean;
        can_reject: boolean;
        can_cancel: boolean;
        can_reschedule: boolean;
        can_no_show: boolean;
        can_complete: boolean;
    };
    can: {
        update: boolean;
        delete: boolean;
        cancel: boolean;
    };
};

const statusLabel: Record<string, string> = {
    Pending: 'Menunggu Verifikasi',
    Approved: 'Disetujui',
    'In Progress': 'Sedang Berlangsung',
    Completed: 'Selesai',
    Rejected: 'Ditolak',
    Cancelled: 'Dibatalkan',
    'No Show': 'Tidak Hadir',
};

const statusDot: Record<string, string> = {
    Pending: 'bg-amber-400',
    Approved: 'bg-green-500',
    'In Progress': 'bg-blue-500',
    Completed: 'bg-emerald-500',
    Rejected: 'bg-red-400',
    Cancelled: 'bg-gray-400',
    'No Show': 'bg-red-500',
};

const statusBg: Record<string, string> = {
    Pending: 'bg-amber-50 border-amber-200',
    Approved: 'bg-green-50 border-green-200',
    'In Progress': 'bg-blue-50 border-blue-200',
    Completed: 'bg-emerald-50 border-emerald-200',
};

export default function VisitorAppointmentShow({
    appointment,
    transitions,
    can,
}: Props) {
    const canEdit = can.update;
    const canCancel = can.cancel && transitions.can_cancel;

    const [cancelModalOpen, setCancelModalOpen] = useState(false);
    const [cancelSuccess, setCancelSuccess] = useState(false);
    const [completeModalOpen, setCompleteModalOpen] = useState(false);

    const { post: cancelPost, processing: cancelProcessing } = useForm();
    const { post: completePost, processing: completeProcessing } = useForm();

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

    const formatFileSize = (bytes: number) => {
        if (bytes < 1024) {
return bytes + ' B';
}

        if (bytes < 1024 * 1024) {
return (bytes / 1024).toFixed(1) + ' KB';
}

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

    const handleComplete = () => {
        completePost(`/appointments/${appointment.id}/complete`, {
            preserveScroll: true,
            onSuccess: () => setCompleteModalOpen(false),
        });
    };

    const status = appointment.status;
    const letter = appointment.assignment_letter;

    return (
        <VisitorDashboardLayout>
            <Head title="Detail Janji Temu" />

            {/* Cancel Success Modal */}
            <VisitorConfirmModal
                open={cancelSuccess}
                onClose={() => setCancelSuccess(false)}
                title="Janji Temu Dibatalkan"
                description="Janji temu berhasil dibatalkan."
                dismissOnly
                dismissLabel="Kembali ke Janji Temu Saya"
                icon={
                    <CheckCircle
                        className="h-8 w-8 sm:h-10 sm:w-10"
                        strokeWidth={1.5}
                    />
                }
            />

            <VisitorConfirmModal
                open={completeModalOpen}
                onClose={() =>
                    !completeProcessing && setCompleteModalOpen(false)
                }
                title="Selesaikan Pertemuan?"
                description="Pastikan pertemuan Anda telah benar-benar selesai. Status janji temu akan diubah menjadi selesai."
                confirmLabel="Ya, Selesaikan Pertemuan"
                onConfirm={handleComplete}
                processing={completeProcessing}
                processingLabel="Menyelesaikan..."
                icon={
                    <CheckCircle
                        className="h-8 w-8 sm:h-10 sm:w-10"
                        strokeWidth={1.5}
                    />
                }
            />

            {/* Cancel Confirmation Modal */}
            <VisitorConfirmModal
                open={cancelModalOpen}
                onClose={() => !cancelProcessing && setCancelModalOpen(false)}
                title="Batalkan Janji Temu?"
                description="Apakah Anda yakin ingin membatalkan janji temu ini?"
                confirmLabel="Ya, Batalkan"
                onConfirm={handleCancel}
                processing={cancelProcessing}
                processingLabel="Membatalkan..."
                confirmClassName="bg-destructive text-destructive-foreground hover:bg-destructive/90"
                icon={
                    <AlertCircle
                        className="h-8 w-8 sm:h-10 sm:w-10"
                        strokeWidth={1.5}
                    />
                }
                iconClassName="text-destructive"
            >
                <div className="mb-6 w-full space-y-3 text-left text-sm text-muted-foreground">
                    <div className="flex justify-between border-b border-border pb-2">
                        <span className="text-muted-foreground/70">
                            Layanan
                        </span>
                        <span className="text-right font-semibold text-foreground">
                            {appointment.service?.name ?? '-'}
                        </span>
                    </div>
                    <div className="flex justify-between border-b border-border pb-2">
                        <span className="text-muted-foreground/70">
                            Pegawai
                        </span>
                        <span className="text-right font-semibold text-foreground">
                            {appointment.staff?.name ?? '-'}
                        </span>
                    </div>
                    <div className="flex justify-between">
                        <span className="text-muted-foreground/70">Jadwal</span>
                        <span className="text-right font-semibold text-foreground">
                            {formatDate(appointment.scheduled_at)}
                        </span>
                    </div>
                </div>
            </VisitorConfirmModal>

            <div className="mx-auto flex w-full max-w-3xl min-w-0 flex-col p-3 sm:p-6 md:p-8">
                <div className="neo-raised flex-1 rounded-2xl border border-border bg-card p-5 sm:rounded-3xl sm:p-6 md:p-8">
                    {/* Header with back button */}
                    <div className="relative mb-5 flex items-start">
                        <div className="relative z-10 -mt-1 -ml-2 shrink-0">
                            <Link
                                href="/appointments"
                                className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex h-10 w-10 items-center justify-center rounded-full bg-card text-muted-foreground transition-all hover:text-primary focus:ring-2 focus:ring-ring focus:outline-none"
                                aria-label="Kembali ke Janji Temu Saya"
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                        </div>
                        <div className="-ml-8 flex-1 space-y-1 pt-1 pr-2 text-center">
                            <h2 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Detail Janji Temu
                            </h2>
                        </div>
                    </div>

                    {/* Status Badge */}
                    <div
                        className={`mb-6 flex items-center justify-center gap-2 rounded-xl border px-4 py-3 ${statusBg[status] ?? 'border-border bg-card'}`}
                    >
                        <span
                            className={`h-2.5 w-2.5 rounded-full ${statusDot[status] ?? 'bg-gray-400'}`}
                        />
                        <span className="text-sm font-semibold text-foreground">
                            {statusLabel[status] ?? status}
                        </span>
                    </div>

                    {/* Divider */}
                    <div className="mb-6 border-t border-border" />

                    {/* Informasi Pertemuan */}
                    <div className="space-y-5">
                        <h3 className="text-sm font-semibold tracking-[0.05em] text-muted-foreground/70 uppercase">
                            Informasi Pertemuan
                        </h3>

                        <div className="space-y-4">
                            {/* Layanan */}
                            <div>
                                <span className="text-xs font-semibold tracking-[0.03em] text-muted-foreground/60 uppercase">
                                    Layanan
                                </span>
                                <p className="mt-0.5 text-sm font-medium text-foreground">
                                    {appointment.service?.name ?? '-'}
                                </p>
                            </div>

                            {/* Pegawai */}
                            <div>
                                <span className="text-xs font-semibold tracking-[0.03em] text-muted-foreground/60 uppercase">
                                    Pegawai yang Dituju
                                </span>
                                <p className="mt-0.5 text-sm font-medium text-foreground">
                                    {appointment.staff?.name ?? '-'}
                                </p>
                            </div>

                            {/* Jadwal */}
                            <div>
                                <span className="text-xs font-semibold tracking-[0.03em] text-muted-foreground/60 uppercase">
                                    Jadwal Pertemuan
                                </span>
                                {appointment.schedule_changed &&
                                appointment.original_scheduled_at ? (
                                    <div className="neo-sunken mt-2 space-y-3 rounded-xl border border-amber-300 bg-amber-50 p-4">
                                        <div className="inline-flex items-center gap-2 font-semibold text-amber-800">
                                            <History className="h-4 w-4 shrink-0" />
                                            <span className="text-sm">
                                                Jadwal Anda Telah Diperbarui
                                            </span>
                                        </div>
                                        <div>
                                            <span className="text-xs font-semibold tracking-wide text-amber-800/70 uppercase">
                                                Jadwal Terbaru
                                            </span>
                                            <p className="mt-1 flex flex-wrap items-center gap-2 font-semibold text-foreground">
                                                <Calendar className="h-4 w-4 shrink-0 text-amber-700" />
                                                {formatDate(
                                                    appointment.scheduled_at,
                                                )}
                                                <span className="text-muted-foreground/30">
                                                    ·
                                                </span>
                                                <Clock className="h-4 w-4 shrink-0 text-amber-700" />
                                                {formatTime(
                                                    appointment.scheduled_at,
                                                )}
                                            </p>
                                        </div>
                                        <div className="border-t border-amber-200 pt-3 text-muted-foreground">
                                            <span className="text-xs font-semibold tracking-wide uppercase">
                                                Sebelumnya
                                            </span>
                                            <p className="mt-1 text-sm">
                                                {formatDate(
                                                    appointment.original_scheduled_at,
                                                )}{' '}
                                                ·{' '}
                                                {formatTime(
                                                    appointment.original_scheduled_at,
                                                )}
                                            </p>
                                        </div>
                                    </div>
                                ) : (
                                    <p className="mt-0.5 flex flex-wrap items-center gap-2 text-sm font-medium text-foreground">
                                        <Calendar className="h-4 w-4 shrink-0 text-muted-foreground/60" />
                                        {formatDate(appointment.scheduled_at)}
                                        <span className="text-muted-foreground/30">
                                            ·
                                        </span>
                                        <Clock className="h-4 w-4 shrink-0 text-muted-foreground/60" />
                                        {formatTime(appointment.scheduled_at)}
                                    </p>
                                )}
                            </div>

                            {/* Tujuan / Keperluan */}
                            <div>
                                <span className="text-xs font-semibold tracking-[0.03em] text-muted-foreground/60 uppercase">
                                    Tujuan / Keperluan
                                </span>
                                <p className="mt-0.5 text-sm font-medium text-foreground">
                                    {appointment.purpose || '-'}
                                </p>
                            </div>

                            {/* Keterangan */}
                            {appointment.description && (
                                <div>
                                    <span className="text-xs font-semibold tracking-[0.03em] text-muted-foreground/60 uppercase">
                                        Keterangan
                                    </span>
                                    <p className="mt-0.5 text-sm font-medium text-foreground">
                                        {appointment.description}
                                    </p>
                                </div>
                            )}

                            {/* Tanggal Pengajuan */}
                            <div>
                                <span className="text-xs font-semibold tracking-[0.03em] text-muted-foreground/60 uppercase">
                                    Tanggal Pengajuan
                                </span>
                                <p className="mt-0.5 text-sm font-medium text-foreground">
                                    {formatDate(appointment.created_at)}
                                </p>
                            </div>
                        </div>
                    </div>

                    {/* Rejection Reason */}
                    {status === 'Rejected' && appointment.rejection_reason && (
                        <>
                            <div className="my-6 border-t border-border" />
                            <div>
                                <h3 className="mb-3 text-sm font-semibold tracking-[0.05em] text-destructive uppercase">
                                    Alasan Penolakan
                                </h3>
                                <div className="neo-sunken rounded-xl border border-destructive/20 bg-destructive/10 p-4">
                                    <p className="text-sm text-destructive">
                                        {appointment.rejection_reason}
                                    </p>
                                </div>
                            </div>
                        </>
                    )}

                    {/* Surat Tugas */}
                    <div className="my-6 border-t border-border" />
                    <div>
                        <h3 className="mb-3 text-sm font-semibold tracking-[0.05em] text-muted-foreground/70 uppercase">
                            Surat Tugas
                        </h3>
                        {letter ? (
                            <div className="neo-sunken flex flex-col gap-3 rounded-xl border border-border bg-card px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <div className="flex min-w-0 items-center gap-3">
                                    <FileText className="h-4 w-4 shrink-0 text-primary" />
                                    <div className="truncate text-sm text-muted-foreground">
                                        <span className="font-medium text-foreground">
                                            {letter.file_name}
                                        </span>
                                        <span className="ml-2 text-xs text-muted-foreground/60">
                                            {formatFileSize(letter.file_size)}
                                        </span>
                                    </div>
                                </div>
                                <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row">
                                    <AssignmentLetterPreview
                                        previewUrl={`/appointments/${appointment.id}/letter/preview`}
                                        downloadUrl={`/appointments/${appointment.id}/letter`}
                                        triggerClassName="w-full sm:w-auto"
                                    />
                                    <a
                                        href={`/appointments/${appointment.id}/letter`}
                                        className="inline-flex min-h-11 w-full items-center justify-center rounded-xl bg-primary px-4 text-xs font-semibold text-primary-foreground hover:bg-primary/90 sm:w-auto"
                                    >
                                        Download
                                    </a>
                                </div>
                            </div>
                        ) : (
                            <div className="neo-sunken rounded-xl border border-border bg-card p-4 text-center">
                                <p className="text-sm text-muted-foreground/60">
                                    Belum ada surat tugas.
                                </p>
                            </div>
                        )}
                    </div>

                    {/* Feedback prompt for completed appointments */}
                    {status === 'Completed' && !appointment.feedback && (
                        <div className="neo-raised mt-6 rounded-xl border border-emerald-300 bg-emerald-50/50 p-4">
                            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div className="flex items-center gap-3">
                                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-emerald-100 text-emerald-700">
                                        <MessageSquare className="h-5 w-5" />
                                    </div>
                                    <div>
                                        <p className="text-sm font-bold text-foreground">
                                            Pertemuan Telah Selesai
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            Bagikan pengalaman pelayanan Anda
                                            untuk membantu kami meningkatkan
                                            kualitas.
                                        </p>
                                    </div>
                                </div>
                                <Link
                                    href={
                                        appointment.feedback_token
                                            ? `/feedback/${appointment.feedback_token}`
                                            : `/feedback`
                                    }
                                    className="active:neo-recessed inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-4 text-xs font-bold text-white shadow-sm transition-all hover:bg-emerald-700 sm:text-sm"
                                >
                                    <Star className="h-4 w-4 fill-current" />
                                    Berikan Feedback
                                </Link>
                            </div>
                        </div>
                    )}

                    {/* Actions — only the actions the backend allows for this status */}
                    {(canEdit || canCancel) && (
                        <div className="my-6 border-t border-border" />
                    )}

                    <div className="flex flex-col gap-3">
                        {transitions.can_complete && (
                            <div className="neo-sunken rounded-xl border border-blue-200 bg-blue-50 p-4">
                                <p className="text-sm font-bold text-foreground">
                                    Pertemuan Sedang Berlangsung
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Tandai selesai setelah pertemuan Anda
                                    benar-benar berakhir.
                                </p>
                                <button
                                    type="button"
                                    onClick={() => setCompleteModalOpen(true)}
                                    className="neo-raised mt-3 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground hover:bg-primary/90"
                                >
                                    <CheckCircle className="h-4 w-4" />
                                    Tandai Pertemuan Selesai
                                </button>
                            </div>
                        )}

                        {canEdit && (
                            <Link
                                href={`/appointments/${appointment.id}/edit`}
                                className="neo-raised hover:shadow-neo-subtle active:neo-recessed flex h-[52px] w-full items-center justify-center gap-2 rounded-xl bg-primary px-6 text-sm font-semibold tracking-[0.05em] text-primary-foreground transition-all duration-200 hover:bg-primary/90 focus:ring-2 focus:ring-ring focus:outline-none"
                            >
                                <Pencil className="h-4 w-4" />
                                Ubah Janji Temu
                            </Link>
                        )}

                        {canCancel && (
                            <button
                                type="button"
                                onClick={() => setCancelModalOpen(true)}
                                className="neo-raised hover:shadow-neo-subtle active:neo-recessed flex h-[52px] w-full items-center justify-center gap-2 rounded-xl border border-destructive/20 bg-card px-6 text-sm font-semibold tracking-[0.05em] text-destructive transition-all duration-200 focus:ring-2 focus:ring-destructive/30 focus:outline-none"
                            >
                                <XCircle className="h-4 w-4" />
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
