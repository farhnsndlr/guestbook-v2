import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarDays,
    CheckCircle,
    Download,
    FileText,
    Forward,
    History,
    Info,
    MoreVertical,
    Pencil,
    Play,
    Trash2,
    Upload,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import type { ComponentProps } from 'react';
import { toast } from 'sonner';
import { AssignmentLetterPreview } from '@/components/assignment-letter-preview';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { MeetingAssignmentCard } from '@/components/meeting-assignment-card';
import type { Assignment } from '@/components/meeting-assignment-card';
import { ServiceResultSection } from '@/components/service-result-section';
import { Button } from '@/components/ui/button';
import { DateTimePicker } from '@/components/ui/date-time-picker';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { VisitorInfoCard } from '@/components/visitor-info-card';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import {
    appointmentStatusConfig,
    appointmentStatusLabel,
} from '@/lib/appointment-status';
import { cn } from '@/lib/utils';
import { assignmentOptions } from '@/routes/appointments';
import appointmentAssignment from '@/routes/appointments/assignment';
import type { Appointment, AppointmentLog } from '@/types';

type Props = {
    appointment: Appointment;
    is_leadership_correspondence?: boolean;
    correspondence_id?: string | null;
    director_email?: string | null;
    can_update_director_email?: boolean;
    milestones: AppointmentLog[];
    transitions: {
        can_approve: boolean;
        can_dispose: boolean;
        can_reject: boolean;
        can_cancel: boolean;
        can_reschedule: boolean;
        can_no_show: boolean;
        can_start?: boolean;
        can_complete?: boolean;
    };
    can: {
        update: boolean;
        uploadLetter?: boolean;
        manageLetter?: boolean;
        assign: boolean;
        delete: boolean;
        recordResult: boolean;
        viewVisitor: boolean;
    };
    assignment: Assignment | null;
    assignmentHistories?: ComponentProps<
        typeof MeetingAssignmentCard
    >['assignmentHistories'];
    visitorDetailUrl: string | null;
    disposition_staff: Array<{ id: string; name: string }>;
    layout_variant: 'admin' | 'staff' | 'front_office' | 'secretary';
};

function StatusBadge({ status }: { status: string }) {
    const config = appointmentStatusConfig(status);

    return (
        <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-2.5 py-1 text-xs font-medium">
            <span className={cn('h-1.5 w-1.5 rounded-full', config.dotColor)} />
            <span className={config.textColor}>{config.label}</span>
        </span>
    );
}

function InfoItem({
    label,
    value,
    primary = false,
}: {
    label: string;
    value: string | React.ReactNode;
    primary?: boolean;
}) {
    return (
        <div className="min-w-0 space-y-1">
            <span className="text-xs font-medium text-muted-foreground">
                {label}
            </span>
            <p
                className={cn(
                    'break-words text-foreground',
                    primary ? 'text-base font-semibold' : 'text-sm',
                )}
            >
                {value || '—'}
            </p>
        </div>
    );
}

function SectionTitle({
    icon: Icon,
    children,
}: {
    icon: React.ComponentType<{ className?: string }>;
    children: React.ReactNode;
}) {
    return (
        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
            <Icon className="h-4 w-4 text-primary" />
            {children}
        </h2>
    );
}

function formatJadwal(iso: string) {
    const d = new Date(iso);

    if (isNaN(d.getTime())) {
        return { date: iso, time: '' };
    }

    return {
        date: d.toLocaleDateString('id-ID', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }),
        time:
            d.toLocaleTimeString('id-ID', {
                hour: '2-digit',
                minute: '2-digit',
            }) + ' WIB',
    };
}

function startTiming(startedAt: string, scheduledAt: string) {
    const started = new Date(startedAt).getTime();
    const scheduled = new Date(scheduledAt).getTime();
    const minutes = Math.round(Math.abs(started - scheduled) / 60000);

    if (started < scheduled) {
        return `Dimulai ${minutes} menit lebih awal`;
    }

    if (started > scheduled) {
        return `Dimulai ${minutes} menit setelah jadwal`;
    }

    return 'Tepat waktu';
}

function formatLogDate(iso: string) {
    const d = new Date(iso);

    return (
        d.toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }) +
        ' · ' +
        d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })
    );
}

export default function AppointmentShow({
    appointment,
    is_leadership_correspondence = false,
    director_email = null,
    milestones,
    transitions,
    can,
    assignment,
    assignmentHistories,
    visitorDetailUrl,
    disposition_staff,
    layout_variant,
}: Props) {
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);
    const [letterDeleteModalOpen, setLetterDeleteModalOpen] = useState(false);
    const [isLetterDeleting, setIsLetterDeleting] = useState(false);
    const [showRejectForm, setShowRejectForm] = useState(false);
    const [dispositionOpen, setDispositionOpen] = useState(false);
    const [showRescheduleForm, setShowRescheduleForm] = useState(false);

    const [approveModalOpen, setApproveModalOpen] = useState(false);
    const [optionalDirectorEmail, setOptionalDirectorEmail] = useState(
        director_email ?? '',
    );
    const [isApproving, setIsApproving] = useState(false);
    const [startModalOpen, setStartModalOpen] = useState(false);
    const [isStarting, setIsStarting] = useState(false);
    const [completeModalOpen, setCompleteModalOpen] = useState(false);
    const [isCompleting, setIsCompleting] = useState(false);
    const [cancelModalOpen, setCancelModalOpen] = useState(false);
    const [isCancelling, setIsCancelling] = useState(false);
    const [noShowModalOpen, setNoShowModalOpen] = useState(false);
    const [isNoShowing, setIsNoShowing] = useState(false);

    const rejectForm = useForm({ reason: '' });
    const dispositionForm = useForm({
        target_staff_id: '',
        disposition_note: '',
    });
    const rescheduleForm = useForm({
        scheduled_at: appointment.scheduled_at.slice(0, 16),
        remarks: '',
    });
    const letterForm = useForm({ letter: null as File | null });

    const handleDisposition = (e: React.FormEvent) => {
        e.preventDefault();
        dispositionForm.post(`/appointments/${appointment.id}/dispose`, {
            onSuccess: () => {
                setDispositionOpen(false);
                dispositionForm.reset();
                toast.success('Janji temu berhasil didisposisikan.');
            },
            onError: () => toast.error('Gagal mendisposisikan janji temu.'),
        });
    };

    const handleApprove = () => {
        setIsApproving(true);
        router.post(
            `/appointments/${appointment.id}/approve`,
            is_leadership_correspondence
                ? { director_email: optionalDirectorEmail.trim() || null }
                : {},
            {
                onSuccess: () => {
                    setApproveModalOpen(false);
                    toast.success('Janji temu disetujui.');
                },
                onError: () => toast.error('Gagal menyetujui janji temu.'),
                onFinish: () => setIsApproving(false),
            },
        );
    };

    const handleStart = () => {
        setIsStarting(true);
        router.post(
            `/appointments/${appointment.id}/start`,
            {},
            {
                onSuccess: () => {
                    setStartModalOpen(false);
                    toast.success('Pertemuan janji temu telah dimulai.');
                },
                onError: () =>
                    toast.error('Gagal memulai pertemuan janji temu.'),
                onFinish: () => setIsStarting(false),
            },
        );
    };

    const handleComplete = () => {
        setIsCompleting(true);
        router.post(
            `/appointments/${appointment.id}/complete`,
            {},
            {
                onSuccess: () => {
                    setCompleteModalOpen(false);
                    toast.success(
                        'Pertemuan janji temu telah selesai. Feedback telah diaktifkan untuk pengunjung.',
                    );
                },
                onError: () =>
                    toast.error('Gagal menyelesaikan pertemuan janji temu.'),
                onFinish: () => setIsCompleting(false),
            },
        );
    };

    const handleCancelAppt = () => {
        setIsCancelling(true);
        router.post(
            `/appointments/${appointment.id}/cancel`,
            {},
            {
                onSuccess: () => {
                    setCancelModalOpen(false);
                    toast.success('Janji temu dibatalkan.');
                },
                onError: () => toast.error('Gagal membatalkan janji temu.'),
                onFinish: () => setIsCancelling(false),
            },
        );
    };

    const handleMarkNoShow = () => {
        setIsNoShowing(true);
        router.post(
            `/appointments/${appointment.id}/no-show`,
            {},
            {
                onSuccess: () => {
                    setNoShowModalOpen(false);
                    toast.success('Janji temu ditandai sebagai Tidak Hadir.');
                },
                onError: () => toast.error('Gagal menandai janji temu.'),
                onFinish: () => setIsNoShowing(false),
            },
        );
    };

    const handleUploadLetter = (e: React.FormEvent) => {
        e.preventDefault();
        letterForm.post(`/appointments/${appointment.id}/letter`, {
            onSuccess: () => {
                letterForm.reset();
                toast.success('Surat tugas berhasil diunggah.');
            },
            onError: () => toast.error('Gagal mengunggah surat tugas.'),
        });
    };

    const handleDeleteLetter = () => {
        setIsLetterDeleting(true);
        router.delete(`/appointments/${appointment.id}/letter`, {
            onSuccess: () => {
                setLetterDeleteModalOpen(false);
                toast.success('Surat tugas berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus surat tugas.');
                setIsLetterDeleting(false);
            },
        });
    };

    const handleReject = (e: React.FormEvent) => {
        e.preventDefault();
        rejectForm.post(`/appointments/${appointment.id}/reject`, {
            onSuccess: () => {
                setShowRejectForm(false);
                rejectForm.reset();
                toast.success('Janji temu ditolak.');
            },
            onError: () => toast.error('Gagal menolak janji temu.'),
        });
    };

    const handleReschedule = (e: React.FormEvent) => {
        e.preventDefault();
        rescheduleForm.post(`/appointments/${appointment.id}/reschedule`, {
            onSuccess: () => {
                setShowRescheduleForm(false);
                rescheduleForm.reset();
                toast.success('Janji temu dijadwal ulang.');
            },
            onError: () => toast.error('Gagal menjadwal ulang janji temu.'),
        });
    };

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/appointments/${appointment.id}`, {
            onSuccess: () => toast.success('Janji temu berhasil dihapus.'),
            onError: () => {
                toast.error('Gagal menghapus janji temu.');
                setIsDeleting(false);
            },
        });
    };

    const hasWorkflowActions =
        transitions.can_approve ||
        transitions.can_dispose ||
        transitions.can_reject ||
        transitions.can_cancel ||
        transitions.can_reschedule ||
        transitions.can_no_show ||
        transitions.can_start ||
        transitions.can_complete;
    const schedule = formatJadwal(appointment.scheduled_at);

    const btnBase =
        'inline-flex h-10 items-center justify-center gap-1.5 rounded-lg px-4 text-xs font-semibold transition-all active:neo-recessed disabled:cursor-not-allowed disabled:opacity-50';
    const btnPrimary = `${btnBase} bg-primary text-primary-foreground neo-raised hover:bg-primary/90`;
    const btnNeutral = `${btnBase} border border-border bg-card text-foreground neo-raised hover:text-primary`;
    const btnSoftRed = `${btnBase} border border-destructive/20 bg-destructive/10 text-destructive neo-raised hover:bg-destructive/20`;

    const inputCls =
        'h-10 w-full rounded-lg border border-border bg-card px-3 text-sm text-foreground placeholder:text-muted-foreground/60 focus:border-primary/40 focus:ring-2 focus:ring-ring';

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head
                title={`Janji Temu - ${appointment.service?.name ?? appointment.visitor?.name ?? 'Detail'}`}
            />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header */}
                <section className="neo-subtle rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex min-w-0 flex-1 items-center gap-3">
                            <Link
                                href="/riwayat"
                                aria-label="Kembali ke Riwayat Pertemuan"
                                className="neo-raised active:neo-recessed flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-muted-foreground hover:text-primary"
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                            <div className="min-w-0 flex-1">
                                <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                    Riwayat Pertemuan
                                </p>
                                <h1 className="text-lg font-semibold break-words text-foreground">
                                    {appointment.service?.name ?? 'Janji Temu'}
                                </h1>
                                <p className="text-xs break-words text-muted-foreground">
                                    {appointment.visitor?.name ?? '—'}
                                    {[
                                        appointment.visitor?.institution_name,
                                        appointment.visitor?.phone,
                                    ].filter(Boolean).length > 0 && (
                                        <>
                                            {' '}
                                            ·{' '}
                                            {[
                                                appointment.visitor
                                                    ?.institution_name,
                                                appointment.visitor?.phone,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </>
                                    )}
                                </p>
                            </div>
                        </div>
                        <div className="flex shrink-0 items-center gap-2">
                            <StatusBadge status={appointment.status} />
                            {(can.update || can.delete) && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Aksi janji temu"
                                            className="h-9 w-9 text-muted-foreground hover:bg-primary/10 hover:text-primary"
                                        >
                                            <MoreVertical className="h-4 w-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        className="neo-subtle border-border bg-card"
                                    >
                                        {can.update && (
                                            <DropdownMenuItem
                                                asChild
                                                className="text-sm text-muted-foreground hover:bg-primary/10 hover:text-primary focus:bg-primary/10"
                                            >
                                                <Link
                                                    href={`/appointments/${appointment.id}/edit`}
                                                    className="flex items-center gap-2"
                                                >
                                                    <Pencil className="h-4 w-4" />
                                                    Ubah
                                                </Link>
                                            </DropdownMenuItem>
                                        )}
                                        {can.delete && (
                                            <DropdownMenuItem
                                                onClick={() =>
                                                    setDeleteModalOpen(true)
                                                }
                                                className="flex cursor-pointer items-center gap-2 text-sm text-destructive hover:bg-destructive/10 focus:bg-destructive/10"
                                            >
                                                <Trash2 className="h-4 w-4" />
                                                Hapus
                                            </DropdownMenuItem>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                        </div>
                    </div>
                </section>

                {/* Workflow actions */}
                {hasWorkflowActions && (
                    <section className="neo-sunken rounded-xl border border-border bg-card p-4">
                        <div className="flex flex-wrap items-center gap-2">
                            {transitions.can_approve && (
                                <button
                                    type="button"
                                    onClick={() => setApproveModalOpen(true)}
                                    className={btnPrimary}
                                >
                                    Setujui
                                </button>
                            )}
                            {transitions.can_dispose && (
                                <button
                                    type="button"
                                    onClick={() => setDispositionOpen(true)}
                                    className={btnNeutral}
                                >
                                    <Forward className="h-4 w-4" />
                                    Disposisi
                                </button>
                            )}
                            {transitions.can_start && (
                                <button
                                    type="button"
                                    onClick={() => setStartModalOpen(true)}
                                    className={btnPrimary}
                                >
                                    <Play className="mr-1 h-4 w-4 fill-current" />
                                    Mulai Pertemuan
                                </button>
                            )}
                            {transitions.can_complete && (
                                <button
                                    type="button"
                                    onClick={() => setCompleteModalOpen(true)}
                                    className={cn(
                                        btnPrimary,
                                        'bg-emerald-600 hover:bg-emerald-700',
                                    )}
                                >
                                    <CheckCircle className="mr-1 h-4 w-4" />
                                    Selesaikan Pertemuan
                                </button>
                            )}
                            {transitions.can_reschedule && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        setShowRescheduleForm(
                                            !showRescheduleForm,
                                        )
                                    }
                                    className={btnNeutral}
                                >
                                    Jadwalkan Ulang
                                </button>
                            )}
                            {transitions.can_cancel && (
                                <button
                                    type="button"
                                    onClick={() => setCancelModalOpen(true)}
                                    className={btnNeutral}
                                >
                                    Batalkan
                                </button>
                            )}
                            {transitions.can_no_show && (
                                <button
                                    type="button"
                                    onClick={() => setNoShowModalOpen(true)}
                                    className={btnNeutral}
                                >
                                    <XCircle className="h-4 w-4 text-destructive" />
                                    Tandai Tidak Hadir
                                </button>
                            )}
                            {transitions.can_reject && (
                                <button
                                    type="button"
                                    onClick={() =>
                                        setShowRejectForm(!showRejectForm)
                                    }
                                    className={btnSoftRed}
                                >
                                    Tolak
                                </button>
                            )}
                        </div>

                        {showRejectForm && (
                            <form
                                onSubmit={handleReject}
                                className="neo-sunken mt-4 space-y-3 rounded-xl border border-border bg-card p-4"
                            >
                                <div>
                                    <Label
                                        htmlFor="reject-reason"
                                        className="text-xs font-medium text-foreground"
                                    >
                                        Alasan Penolakan{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="reject-reason"
                                        value={rejectForm.data.reason}
                                        onChange={(e) =>
                                            rejectForm.setData(
                                                'reason',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Alasan penolakan..."
                                        required
                                        className={cn(inputCls, 'mt-1')}
                                    />
                                    {rejectForm.errors.reason && (
                                        <p className="mt-1 text-xs text-destructive">
                                            {rejectForm.errors.reason}
                                        </p>
                                    )}
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <button
                                        type="submit"
                                        disabled={rejectForm.processing}
                                        className={`${btnSoftRed} h-9`}
                                    >
                                        {rejectForm.processing && (
                                            <Spinner className="h-3.5 w-3.5" />
                                        )}
                                        {rejectForm.processing
                                            ? 'Kirim...'
                                            : 'Kirim'}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setShowRejectForm(false)}
                                        className={`${btnNeutral} h-9`}
                                    >
                                        Batal
                                    </button>
                                </div>
                            </form>
                        )}

                        {showRescheduleForm && (
                            <form
                                onSubmit={handleReschedule}
                                className="neo-sunken mt-4 space-y-3 rounded-xl border border-border bg-card p-4"
                            >
                                <div>
                                    <DateTimePicker
                                        value={rescheduleForm.data.scheduled_at}
                                        onChange={(val) =>
                                            rescheduleForm.setData(
                                                'scheduled_at',
                                                val,
                                            )
                                        }
                                        error={
                                            rescheduleForm.errors.scheduled_at
                                        }
                                    />
                                </div>
                                <div>
                                    <Label
                                        htmlFor="reschedule-remarks"
                                        className="text-xs font-medium text-foreground"
                                    >
                                        Catatan
                                    </Label>
                                    <Input
                                        id="reschedule-remarks"
                                        value={rescheduleForm.data.remarks}
                                        onChange={(e) =>
                                            rescheduleForm.setData(
                                                'remarks',
                                                e.target.value,
                                            )
                                        }
                                        placeholder="Alasan penjadwalan ulang..."
                                        className={cn(inputCls, 'mt-1')}
                                    />
                                </div>
                                <div className="flex flex-wrap gap-2">
                                    <button
                                        type="submit"
                                        disabled={rescheduleForm.processing}
                                        className={`${btnPrimary} h-9`}
                                    >
                                        {rescheduleForm.processing && (
                                            <Spinner className="h-3.5 w-3.5" />
                                        )}
                                        {rescheduleForm.processing
                                            ? 'Menyimpan...'
                                            : 'Simpan'}
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setShowRescheduleForm(false)
                                        }
                                        className={`${btnNeutral} h-9`}
                                    >
                                        Batal
                                    </button>
                                </div>
                            </form>
                        )}
                    </section>
                )}

                {/* Appointment + Visitor information */}
                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                        <SectionTitle icon={CalendarDays}>
                            Informasi Janji Temu
                        </SectionTitle>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <InfoItem
                                label="Layanan"
                                value={appointment.service?.name ?? '—'}
                                primary
                            />
                            {appointment.original_staff ? (
                                <>
                                    <InfoItem
                                        label="Pegawai Tujuan Awal"
                                        value={appointment.original_staff.name}
                                    />
                                    <InfoItem
                                        label="Penanggung Jawab Saat Ini"
                                        value={appointment.staff?.name ?? '—'}
                                    />
                                </>
                            ) : (
                                <InfoItem
                                    label="Pegawai"
                                    value={
                                        appointment.staff?.name ?? (
                                            <span className="text-muted-foreground/70 italic">
                                                Belum ditugaskan
                                            </span>
                                        )
                                    }
                                />
                            )}
                            <InfoItem
                                label="Jadwal"
                                value={
                                    <span>
                                        {schedule.date}
                                        {schedule.time && (
                                            <span className="block text-xs text-muted-foreground">
                                                {schedule.time}
                                            </span>
                                        )}
                                        {appointment.schedule_changed &&
                                            appointment.original_scheduled_at && (
                                                <span className="mt-1 block text-xs font-semibold text-amber-700">
                                                    <Info className="mr-1 inline h-3.5 w-3.5" />
                                                    Jadwal diperbarui · Awal:{' '}
                                                    {formatLogDate(
                                                        appointment.original_scheduled_at,
                                                    )}
                                                </span>
                                            )}
                                    </span>
                                }
                            />
                            {appointment.calendar_summary && (
                                <InfoItem
                                    label="Ringkasan Kalender"
                                    value={
                                        <span>
                                            {
                                                appointment.calendar_summary
                                                    .summary
                                            }
                                            {appointment.calendar_summary
                                                .ready ? (
                                                <span className="block text-xs text-muted-foreground">
                                                    {
                                                        appointment
                                                            .calendar_summary
                                                            .duration_minutes
                                                    }{' '}
                                                    menit ·{' '}
                                                    {
                                                        appointment
                                                            .calendar_summary
                                                            .location
                                                    }
                                                </span>
                                            ) : (
                                                appointment.calendar_summary.missing_reasons.map(
                                                    (reason) => (
                                                        <span
                                                            key={reason}
                                                            className="block text-xs text-muted-foreground"
                                                        >
                                                            {reason}
                                                        </span>
                                                    ),
                                                )
                                            )}
                                        </span>
                                    }
                                />
                            )}
                            <InfoItem
                                label="Tujuan"
                                value={appointment.purpose || '—'}
                            />
                            {appointment.started_at && (
                                <InfoItem
                                    label="Mulai Aktual"
                                    value={
                                        <span>
                                            {formatLogDate(
                                                appointment.started_at,
                                            )}
                                            <span className="mt-1 block w-fit rounded-full border border-border bg-muted px-2 py-0.5 text-xs font-semibold text-foreground">
                                                {startTiming(
                                                    appointment.started_at,
                                                    appointment.scheduled_at,
                                                )}
                                            </span>
                                        </span>
                                    }
                                />
                            )}
                            {appointment.completed_at && (
                                <InfoItem
                                    label="Waktu Selesai"
                                    value={formatLogDate(
                                        appointment.completed_at,
                                    )}
                                />
                            )}
                            <div className="sm:col-span-2">
                                <InfoItem
                                    label="Keterangan"
                                    value={appointment.description || '—'}
                                />
                            </div>
                        </div>
                    </section>

                    {assignment && (
                        <MeetingAssignmentCard
                            assignment={assignment}
                            assignmentHistories={assignmentHistories}
                            canAssign={can.assign}
                            optionsUrl={assignmentOptions.url({
                                appointment: appointment.id,
                            })}
                            assignmentUrl={appointmentAssignment.update.url({
                                appointment: appointment.id,
                            })}
                        />
                    )}

                    <ServiceResultSection
                        record={appointment}
                        canRecord={can.recordResult}
                        url={`/appointments/${appointment.id}/service-result`}
                    />

                    <VisitorInfoCard
                        visitorName={appointment.visitor?.name ?? 'Pengunjung'}
                        href={visitorDetailUrl}
                        canView={can.viewVisitor}
                        email={appointment.visitor?.contact_email}
                        visitorId={
                            layout_variant === 'staff'
                                ? appointment.visitor?.id
                                : undefined
                        }
                        emailSubject={`Tindak Lanjut ${appointment.service?.name ?? 'Layanan'} - Pertemuan ${appointment.id}`}
                        emailContext={{
                            type: 'appointment',
                            id: appointment.id,
                        }}
                    >
                        {appointment.visitor ? (
                            <div className="grid gap-4">
                                <InfoItem
                                    label="Nama"
                                    primary
                                    value={appointment.visitor.name}
                                />
                                <InfoItem
                                    label="Email"
                                    value={
                                        appointment.visitor.contact_email ||
                                        'Email belum tersedia'
                                    }
                                />
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <InfoItem
                                        label="Instansi"
                                        value={
                                            appointment.visitor
                                                .institution_name || '—'
                                        }
                                    />
                                    <InfoItem
                                        label="Nomor Telepon"
                                        value={appointment.visitor.phone || '—'}
                                    />
                                </div>
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">—</p>
                        )}
                    </VisitorInfoCard>
                </div>

                {/* Rejection reason */}
                {appointment.status === 'Rejected' &&
                    appointment.rejection_reason && (
                        <section className="rounded-xl border border-destructive/20 bg-destructive/10 p-5">
                            <h2 className="mb-2 flex items-center gap-2 text-sm font-semibold text-destructive">
                                <XCircle className="h-4 w-4" />
                                Alasan Penolakan
                            </h2>
                            <p className="text-sm leading-relaxed text-destructive">
                                {appointment.rejection_reason}
                            </p>
                        </section>
                    )}

                {/* Assignment letter */}
                <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                    <SectionTitle icon={FileText}>Surat Tugas</SectionTitle>
                    {appointment.assignment_letter ? (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card px-4 py-3">
                            <div className="flex min-w-0 items-center gap-3">
                                <FileText className="h-8 w-8 shrink-0 text-primary" />
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-medium text-foreground">
                                        {
                                            appointment.assignment_letter
                                                .file_name
                                        }
                                    </p>
                                    <p className="text-xs text-muted-foreground">
                                        {(
                                            appointment.assignment_letter
                                                .file_size / 1024
                                        ).toFixed(1)}{' '}
                                        KB
                                    </p>
                                </div>
                            </div>
                            <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:flex-wrap sm:items-center">
                                <AssignmentLetterPreview
                                    previewUrl={`/appointments/${appointment.id}/letter/preview`}
                                    downloadUrl={`/appointments/${appointment.id}/letter`}
                                    triggerClassName="w-full sm:w-auto"
                                />
                                <a
                                    href={`/appointments/${appointment.id}/letter`}
                                    className={`${btnNeutral} min-h-11 w-full sm:w-auto`}
                                >
                                    <Download className="h-4 w-4" />
                                    Unduh
                                </a>
                                {can.update && (
                                    <button
                                        type="button"
                                        onClick={() =>
                                            setLetterDeleteModalOpen(true)
                                        }
                                        className={`${btnSoftRed} h-9`}
                                    >
                                        <Trash2 className="h-4 w-4" />
                                        Hapus
                                    </button>
                                )}
                            </div>
                        </div>
                    ) : (
                        <div>
                            <p className="mb-4 text-sm text-muted-foreground">
                                Belum ada surat tugas yang diunggah.
                            </p>
                            {(can.uploadLetter ?? can.update) && (
                                <form
                                    onSubmit={handleUploadLetter}
                                    className="flex flex-col gap-3 sm:flex-row sm:items-end"
                                >
                                    <div className="flex-1">
                                        <Input
                                            type="file"
                                            accept=".pdf"
                                            aria-label="Unggah surat tugas"
                                            onChange={(e) => {
                                                const file =
                                                    e.target.files?.[0] || null;
                                                letterForm.setData(
                                                    'letter',
                                                    file,
                                                );
                                            }}
                                            className={inputCls}
                                        />
                                        {letterForm.errors.letter && (
                                            <p className="mt-1 text-xs text-destructive">
                                                {letterForm.errors.letter}
                                            </p>
                                        )}
                                    </div>
                                    <button
                                        type="submit"
                                        disabled={
                                            letterForm.processing ||
                                            !letterForm.data.letter
                                        }
                                        className={`${btnPrimary} shrink-0`}
                                    >
                                        {letterForm.processing && (
                                            <Spinner className="h-3.5 w-3.5" />
                                        )}
                                        <Upload className="h-4 w-4" />
                                        Unggah
                                    </button>
                                </form>
                            )}
                        </div>
                    )}
                </section>

                {/* Audit timeline */}
                <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                    <SectionTitle icon={History}>Riwayat Status</SectionTitle>
                    {milestones.length > 0 ? (
                        <ol className="relative space-y-6 before:absolute before:inset-y-1 before:left-[5px] before:w-px before:bg-[#d1d9e6]">
                            {milestones.map((log) => {
                                const prevConfig = appointmentStatusConfig(
                                    log.previous_status,
                                );
                                const newConfig = appointmentStatusConfig(
                                    log.new_status,
                                );

                                return (
                                    <li key={log.id} className="relative pl-6">
                                        <span
                                            className={cn(
                                                'absolute top-1.5 left-0 h-[11px] w-[11px] rounded-full border border-border bg-card',
                                                newConfig.dotColor,
                                            )}
                                        />
                                        <p className="text-sm font-medium text-foreground">
                                            {log.actor?.name ?? 'Sistem'}
                                        </p>
                                        {log.previous_staff && log.new_staff ? (
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                Mendisposisikan dari{' '}
                                                <span className="font-medium text-foreground">
                                                    {log.previous_staff.name}
                                                </span>{' '}
                                                kepada{' '}
                                                <span className="font-medium text-foreground">
                                                    {log.new_staff.name}
                                                </span>
                                            </p>
                                        ) : (
                                            <p className="mt-0.5 text-xs">
                                                <span
                                                    className={
                                                        prevConfig.textColor
                                                    }
                                                >
                                                    {appointmentStatusLabel(
                                                        log.previous_status,
                                                    )}
                                                </span>
                                                <span className="mx-1.5 text-muted-foreground">
                                                    →
                                                </span>
                                                <span
                                                    className={cn(
                                                        'font-medium',
                                                        newConfig.textColor,
                                                    )}
                                                >
                                                    {appointmentStatusLabel(
                                                        log.new_status,
                                                    )}
                                                </span>
                                            </p>
                                        )}
                                        <p className="mt-0.5 text-xs text-muted-foreground">
                                            {formatLogDate(log.created_at)}
                                        </p>
                                        {log.remarks && (
                                            <p className="mt-1.5 text-xs leading-relaxed text-muted-foreground">
                                                <span className="font-medium text-foreground">
                                                    Catatan:
                                                </span>{' '}
                                                {log.remarks}
                                            </p>
                                        )}
                                    </li>
                                );
                            })}
                        </ol>
                    ) : (
                        <p className="text-sm text-muted-foreground">
                            Belum ada riwayat perubahan status.
                        </p>
                    )}
                </section>
            </div>

            <Dialog
                open={dispositionOpen}
                onOpenChange={(open) =>
                    !dispositionForm.processing && setDispositionOpen(open)
                }
            >
                <DialogContent>
                    <form onSubmit={handleDisposition} className="space-y-5">
                        <DialogHeader>
                            <DialogTitle>Disposisikan Janji Temu</DialogTitle>
                            <DialogDescription>
                                Delegasikan penanganan janji temu ini kepada
                                pegawai lain.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="space-y-4">
                            <div className="space-y-2">
                                <Label>Pegawai Tujuan</Label>
                                <Select
                                    value={dispositionForm.data.target_staff_id}
                                    onValueChange={(value) =>
                                        dispositionForm.setData(
                                            'target_staff_id',
                                            value,
                                        )
                                    }
                                >
                                    <SelectTrigger className="min-h-11 w-full">
                                        <SelectValue placeholder="Pilih Pegawai" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {disposition_staff.map((staff) => (
                                            <SelectItem
                                                key={staff.id}
                                                value={staff.id}
                                            >
                                                {staff.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                {dispositionForm.errors.target_staff_id && (
                                    <p className="text-xs text-destructive">
                                        {dispositionForm.errors.target_staff_id}
                                    </p>
                                )}
                            </div>
                            <div className="space-y-2">
                                <Label htmlFor="disposition-note">
                                    Catatan Disposisi{' '}
                                    <span className="font-normal text-muted-foreground">
                                        (Opsional)
                                    </span>
                                </Label>
                                <Textarea
                                    id="disposition-note"
                                    value={
                                        dispositionForm.data.disposition_note
                                    }
                                    onChange={(e) =>
                                        dispositionForm.setData(
                                            'disposition_note',
                                            e.target.value,
                                        )
                                    }
                                    maxLength={1000}
                                />
                            </div>
                        </div>
                        <DialogFooter>
                            <button
                                type="button"
                                disabled={dispositionForm.processing}
                                onClick={() => setDispositionOpen(false)}
                                className={btnNeutral}
                            >
                                Batal
                            </button>
                            <button
                                type="submit"
                                disabled={
                                    dispositionForm.processing ||
                                    !dispositionForm.data.target_staff_id
                                }
                                className={btnPrimary}
                            >
                                {dispositionForm.processing && (
                                    <Spinner className="h-4 w-4" />
                                )}
                                {dispositionForm.processing
                                    ? 'Memproses...'
                                    : 'Disposisikan'}
                            </button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Janji Temu"
                description={`Apakah Anda yakin ingin menghapus janji temu dengan "${appointment.visitor?.name}"?`}
                confirmText="Hapus"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />

            <ConfirmationDialog
                open={letterDeleteModalOpen}
                onOpenChange={setLetterDeleteModalOpen}
                title="Hapus Surat Tugas"
                description="Apakah Anda yakin ingin menghapus surat tugas ini?"
                confirmText="Hapus"
                variant="destructive"
                loading={isLetterDeleting}
                onConfirm={handleDeleteLetter}
            />

            <ConfirmationDialog
                open={approveModalOpen}
                onOpenChange={(open) => {
                    setApproveModalOpen(open);

                    if (open) {
                        setOptionalDirectorEmail(director_email ?? '');
                    }
                }}
                title="Setujui Janji Temu?"
                description={`Apakah Anda yakin ingin menyetujui janji temu ini?\n\nPengunjung: ${appointment.visitor?.name}\nLayanan: ${appointment.service?.name}\nJadwal: ${new Date(appointment.scheduled_at).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' })}`}
                confirmText={isApproving ? 'Memproses...' : 'Setujui'}
                loading={isApproving}
                onConfirm={handleApprove}
            >
                {is_leadership_correspondence && (
                    <div className="grid gap-1.5 text-left">
                        <Label
                            htmlFor="appt-approve-director-email"
                            className="text-xs font-semibold text-muted-foreground"
                        >
                            Email Direktur Tujuan (Opsional)
                        </Label>
                        <Input
                            id="appt-approve-director-email"
                            type="email"
                            placeholder="contoh: direktur.sumberdaya@kemdiktisaintek.go.id"
                            value={optionalDirectorEmail}
                            onChange={(e) =>
                                setOptionalDirectorEmail(e.target.value)
                            }
                            disabled={isApproving}
                        />
                        <p className="text-[11px] text-muted-foreground">
                            Opsional — Hanya untuk undangan attendee Google
                            Calendar. Kosongkan jika ingin dilewati.
                        </p>
                    </div>
                )}
            </ConfirmationDialog>

            <ConfirmationDialog
                open={startModalOpen}
                onOpenChange={setStartModalOpen}
                title="Mulai Pertemuan?"
                description={`Pertemuan dijadwalkan pada ${formatJadwal(appointment.scheduled_at).time}.\nApakah pertemuan akan dimulai sekarang?`}
                confirmText={isStarting ? 'Memproses...' : 'Mulai Pertemuan'}
                loading={isStarting}
                onConfirm={handleStart}
            />

            <ConfirmationDialog
                open={completeModalOpen}
                onOpenChange={setCompleteModalOpen}
                title="Akhiri Pertemuan?"
                description="Apakah Anda yakin ingin mengakhiri pertemuan ini? Pengunjung akan menerima email untuk memberikan feedback setelah pertemuan selesai."
                confirmText={
                    isCompleting ? 'Memproses...' : 'Ya, Akhiri Pertemuan'
                }
                loading={isCompleting}
                onConfirm={handleComplete}
            />

            <ConfirmationDialog
                open={cancelModalOpen}
                onOpenChange={setCancelModalOpen}
                title="Batalkan Janji Temu?"
                description={`Apakah Anda yakin ingin membatalkan janji temu ini?\n\nPengunjung: ${appointment.visitor?.name}\nLayanan: ${appointment.service?.name}\nJadwal: ${new Date(appointment.scheduled_at).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' })}`}
                confirmText={
                    isCancelling ? 'Memproses...' : 'Batalkan Janji Temu'
                }
                variant="destructive"
                loading={isCancelling}
                onConfirm={handleCancelAppt}
            />

            <ConfirmationDialog
                open={noShowModalOpen}
                onOpenChange={setNoShowModalOpen}
                title="Tandai Tidak Hadir?"
                description={`Apakah Anda yakin ingin menandai pengunjung sebagai tidak hadir?\n\nPengunjung: ${appointment.visitor?.name}\nLayanan: ${appointment.service?.name}\nJadwal: ${new Date(appointment.scheduled_at).toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' })}`}
                confirmText={
                    isNoShowing ? 'Memproses...' : 'Tandai Tidak Hadir'
                }
                variant="destructive"
                loading={isNoShowing}
                onConfirm={handleMarkNoShow}
            />
        </AdminDashboardLayout>
    );
}
