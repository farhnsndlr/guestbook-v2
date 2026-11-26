import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Calendar,
    CheckCircle,
    Clock,
    Download,
    FileText,
    Mail,
    Play,
    User,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { AssignmentLetterPreview } from '@/components/assignment-letter-preview';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { ServiceResultSection } from '@/components/service-result-section';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { appointmentStatusConfig } from '@/lib/appointment-status';
import { cn } from '@/lib/utils';
import { visitStatusConfig, visitStatusLabel } from '@/lib/visit-status';
import type { LeadershipCorrespondence } from '@/types/leadership-correspondence';

type VisitCapabilities = {
    can_verify?: boolean;
    can_start_service: boolean;
    can_complete: boolean;
    can_record_result: boolean;
};

type VisitAssignment = {
    team_id?: string | null;
    staff_id?: string | null;
    assigned_at?: string | null;
    team?: { id: string; code: string; name: string } | null;
    staff?: { id: string; name: string } | null;
    assigned_by?: { id: string; name: string } | null;
};

type VisitMilestone = {
    id: string | number;
    previous_status?: string | null;
    new_status: string;
    remarks?: string | null;
    actor?: { name: string } | null;
    created_at?: string | null;
};

type Props = {
    correspondence: LeadershipCorrespondence;
    can?: {
        verify?: boolean;
        approve?: boolean;
        reject?: boolean;
    };
    appointment_capabilities?: {
        can_verify?: boolean;
        can_reject?: boolean;
        can_reschedule?: boolean;
        can_start: boolean;
        can_complete: boolean;
        can_record_result: boolean;
    };
    visit_capabilities?: VisitCapabilities;
    visit_assignment?: VisitAssignment | null;
    visit_availability_warning?: string | null;
    visit_milestones?: VisitMilestone[];
    is_walk_in_visit?: boolean;
    layout_variant?: 'admin' | 'staff' | 'front_office' | 'secretary';
};

const eventLabels: Record<string, string> = {
    submitted: 'Diajukan',
    verified: 'Diverifikasi',
    approved: 'Disetujui',
    rejected: 'Ditolak',
    revision_requested: 'Revisi diminta',
    forwarded: 'Diteruskan kepada pimpinan',
    response_recorded: 'Tanggapan dicatat',
    completed: 'Selesai',
    cancelled: 'Dibatalkan',
    director_email_updated: 'Email Direktur Diperbarui',
};

export default function LeadershipCorrespondenceShow({
    correspondence,
    can,
    appointment_capabilities,
    visit_capabilities,
    visit_assignment,
    visit_availability_warning,
    visit_milestones = [],
    is_walk_in_visit,
    layout_variant = 'staff',
}: Props) {
    const [verifyModalOpen, setVerifyModalOpen] = useState(false);
    const [rejectModalOpen, setRejectModalOpen] = useState(false);
    const [verifyDirectorEmail, setVerifyDirectorEmail] = useState(
        correspondence.director_email ?? '',
    );
    const [rejectReason, setRejectReason] = useState('');
    const [isVerifying, setIsVerifying] = useState(false);
    const [isRejecting, setIsRejecting] = useState(false);
    const [startModalOpen, setStartModalOpen] = useState(false);
    const [completeModalOpen, setCompleteModalOpen] = useState(false);
    const [isStarting, setIsStarting] = useState(false);
    const [isCompleting, setIsCompleting] = useState(false);
    const [visitVerifyModalOpen, setVisitVerifyModalOpen] = useState(false);
    const [visitStartModalOpen, setVisitStartModalOpen] = useState(false);
    const [visitCompleteModalOpen, setVisitCompleteModalOpen] = useState(false);
    const [isVerifyingVisit, setIsVerifyingVisit] = useState(false);
    const [isStartingVisit, setIsStartingVisit] = useState(false);
    const [isCompletingVisit, setIsCompletingVisit] = useState(false);
    const [visitRemarks, setVisitRemarks] = useState('');
    const subjectType = correspondence.visit ? 'visits' : 'appointments';
    const subject = correspondence.visit ?? correspondence.appointment;
    const [directorModalOpen, setDirectorModalOpen] = useState(false);
    const directorForm = useForm({
        director_email: correspondence.director_email ?? '',
    });
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    const canManageDirectorEmail = Boolean(
        correspondence.appointment &&
        (appointment_capabilities?.can_verify || can?.verify || can?.approve),
    );
    const isDirectorInputValid =
        !directorForm.data.director_email.trim() ||
        emailRegex.test(directorForm.data.director_email.trim());

    const handleUpdateDirectorEmail = (e: React.FormEvent) => {
        e.preventDefault();
        directorForm.transform((data) => ({
            director_email: data.director_email.trim() || null,
        }));
        directorForm.patch(
            `/${subjectType}/${subject?.id}/leadership-correspondence/${correspondence.id}/director-email`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDirectorModalOpen(false);
                    toast.success('Pengaturan email Direktur diperbarui.');
                },
            },
        );
    };

    const handleClearAndSkipDirectorEmail = () => {
        directorForm.setData('director_email', '');
        directorForm.transform(() => ({ director_email: null }));
        directorForm.patch(
            `/${subjectType}/${subject?.id}/leadership-correspondence/${correspondence.id}/director-email`,
            {
                preserveScroll: true,
                onSuccess: () => {
                    setDirectorModalOpen(false);
                    toast.success('Email Direktur dilewati / dikosongkan.');
                },
            },
        );
    };

    const handleVerifyAppointment = (skipDirectorEmail = false) => {
        if (!correspondence.appointment || isVerifying) {
            return;
        }

        const trimmed = skipDirectorEmail ? '' : verifyDirectorEmail.trim();

        if (trimmed && !emailRegex.test(trimmed)) {
            toast.error('Format email Direktur tidak valid.');

            return;
        }

        setIsVerifying(true);
        router.post(
            `/appointments/${correspondence.appointment.id}/approve`,
            { director_email: trimmed || null },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setVerifyModalOpen(false);
                    toast.success('Janji temu berhasil diverifikasi.');
                },
                onError: (errs) => {
                    const firstError = Object.values(errs)[0];
                    toast.error(
                        typeof firstError === 'string' && firstError
                            ? firstError
                            : 'Gagal memverifikasi janji temu.',
                    );
                },
                onFinish: () => setIsVerifying(false),
            },
        );
    };

    const handleRejectAppointment = (e: React.FormEvent) => {
        e.preventDefault();

        if (
            !correspondence.appointment ||
            isRejecting ||
            !rejectReason.trim()
        ) {
            return;
        }

        setIsRejecting(true);
        router.post(
            `/appointments/${correspondence.appointment.id}/reject`,
            { reason: rejectReason.trim() },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setRejectModalOpen(false);
                    setRejectReason('');
                    toast.success('Janji temu ditolak.');
                },
                onError: (errs) => {
                    const firstError = Object.values(errs)[0];
                    toast.error(
                        typeof firstError === 'string' && firstError
                            ? firstError
                            : 'Gagal menolak janji temu.',
                    );
                },
                onFinish: () => setIsRejecting(false),
            },
        );
    };

    const handleStartAppointment = () => {
        if (!correspondence.appointment) {
            return;
        }

        setIsStarting(true);
        router.post(
            `/appointments/${correspondence.appointment.id}/start`,
            {},
            {
                preserveScroll: true,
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

    const handleCompleteAppointment = () => {
        if (!correspondence.appointment) {
            return;
        }

        setIsCompleting(true);
        router.post(
            `/appointments/${correspondence.appointment.id}/complete`,
            {},
            {
                preserveScroll: true,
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

    const handleVerifyVisit = () => {
        if (!correspondence.visit || isVerifyingVisit) {
            return;
        }

        setIsVerifyingVisit(true);
        router.post(
            `/visits/${correspondence.visit.id}/verify`,
            { remarks: visitRemarks.trim() || null },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setVisitVerifyModalOpen(false);
                    setVisitRemarks('');
                    toast.success('Kunjungan langsung berhasil diverifikasi.');
                },
                onError: (errs) => {
                    const firstError = Object.values(errs)[0];
                    toast.error(
                        typeof firstError === 'string' && firstError
                            ? firstError
                            : 'Gagal memverifikasi kunjungan.',
                    );
                },
                onFinish: () => setIsVerifyingVisit(false),
            },
        );
    };

    const handleStartVisit = () => {
        if (!correspondence.visit || isStartingVisit) {
            return;
        }

        setIsStartingVisit(true);
        router.post(
            `/visits/${correspondence.visit.id}/start-service`,
            { remarks: visitRemarks.trim() || null },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setVisitStartModalOpen(false);
                    setVisitRemarks('');
                    toast.success('Pelayanan kunjungan langsung dimulai.');
                },
                onError: (errs) => {
                    const firstError = Object.values(errs)[0];
                    toast.error(
                        typeof firstError === 'string' && firstError
                            ? firstError
                            : 'Gagal memulai pelayanan kunjungan.',
                    );
                },
                onFinish: () => setIsStartingVisit(false),
            },
        );
    };

    const handleCompleteVisit = () => {
        if (!correspondence.visit || isCompletingVisit) {
            return;
        }

        setIsCompletingVisit(true);
        router.post(
            `/visits/${correspondence.visit.id}/complete`,
            { remarks: visitRemarks.trim() || null },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setVisitCompleteModalOpen(false);
                    setVisitRemarks('');
                    toast.success('Pelayanan kunjungan langsung selesai.');
                },
                onError: (errs) => {
                    const firstError = Object.values(errs)[0];
                    toast.error(
                        typeof firstError === 'string' && firstError
                            ? firstError
                            : 'Gagal menyelesaikan pelayanan kunjungan.',
                    );
                },
                onFinish: () => setIsCompletingVisit(false),
            },
        );
    };

    const assignmentLetter = subject?.assignment_letter;
    const isWalkInVisit =
        is_walk_in_visit ??
        Boolean(
            correspondence.visit &&
            !correspondence.appointment &&
            correspondence.visit.visit_source === 'Walk-in',
        );
    const visitStatusBadge = correspondence.visit?.visit_status
        ? visitStatusConfig(correspondence.visit.visit_status)
        : null;

    const appointmentStatusBadge = correspondence.appointment?.status
        ? appointmentStatusConfig(correspondence.appointment.status)
        : null;

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title={`Korespondensi - ${subject?.visitor.name ?? '—'}`} />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {visit_availability_warning && (
                    <p
                        role="alert"
                        className="neo-subtle rounded-xl border border-amber-500/30 bg-amber-500/10 p-4 text-sm text-amber-800 dark:text-amber-200"
                    >
                        {visit_availability_warning}
                    </p>
                )}
                <section className="neo-subtle rounded-xl border border-border bg-card p-4">
                    <div className="flex flex-wrap items-center gap-3">
                        <Button asChild size="icon" variant="outline">
                            <Link
                                href="/leadership-correspondences"
                                aria-label="Kembali"
                            >
                                <ArrowLeft />
                            </Link>
                        </Button>
                        <div className="min-w-0 flex-1">
                            <p className="text-xs text-muted-foreground">
                                {correspondence.visit
                                    ? 'Kunjungan Langsung'
                                    : 'Janji Temu'}{' '}
                                · {correspondence.id.slice(0, 8).toUpperCase()}
                            </p>
                            <h1 className="truncate text-xl font-bold">
                                {subject?.visitor.name ?? '—'}
                            </h1>
                        </div>
                        <div className="flex flex-wrap items-center gap-3">
                            <div className="flex flex-col items-start gap-1 sm:items-end">
                                <span className="text-[10px] font-semibold tracking-wider text-muted-foreground uppercase">
                                    {correspondence.visit
                                        ? 'Status Pelaksanaan Kunjungan'
                                        : 'Status Janji Temu'}
                                </span>
                                <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-2.5 py-1 text-xs font-medium">
                                    <span
                                        className={cn(
                                            'size-1.5 rounded-full',
                                            correspondence.visit &&
                                                visitStatusBadge
                                                ? visitStatusBadge.dotColor
                                                : (appointmentStatusBadge?.dotColor ??
                                                      'bg-blue-500'),
                                        )}
                                    />
                                    <span
                                        className={
                                            correspondence.visit &&
                                            visitStatusBadge
                                                ? visitStatusBadge.textColor
                                                : appointmentStatusBadge?.textColor
                                        }
                                    >
                                        {correspondence.visit
                                            ? visitStatusBadge?.label ||
                                              'Belum ada status'
                                            : appointmentStatusBadge?.label ||
                                              correspondence.appointment
                                                  ?.status ||
                                              'Belum ada status'}
                                    </span>
                                </span>
                            </div>
                        </div>
                    </div>
                </section>
                <div className="grid min-w-0 gap-4 xl:grid-cols-[minmax(0,2fr)_minmax(18rem,1fr)]">
                    <div className="min-w-0 space-y-4">
                        <Section title="Data Pengunjung" icon={User}>
                            <dl className="grid gap-4 sm:grid-cols-2">
                                <Info
                                    label="Nama"
                                    value={subject?.visitor.name}
                                />
                                <Info
                                    label="Email"
                                    value={subject?.visitor.email}
                                />
                                <Info
                                    label="Telepon"
                                    value={subject?.visitor.phone}
                                />
                                <Info
                                    label="Instansi"
                                    value={subject?.visitor.institution_name}
                                />
                            </dl>
                        </Section>
                        <Section title="Tujuan dan Dokumen" icon={FileText}>
                            <p className="text-sm break-words whitespace-pre-wrap">
                                {subject?.purpose ?? subject?.notes ?? '—'}
                            </p>
                            {assignmentLetter && (
                                <div className="mt-4 flex flex-wrap items-center gap-2">
                                    <AssignmentLetterPreview
                                        previewUrl={`/leadership-correspondences/${correspondence.id}/letter/preview`}
                                        downloadUrl={`/leadership-correspondences/${correspondence.id}/letter`}
                                    />
                                    <Button asChild variant="outline" size="sm">
                                        <a
                                            href={`/leadership-correspondences/${correspondence.id}/letter`}
                                        >
                                            <Download className="size-4" />
                                            {assignmentLetter.file_name}
                                        </a>
                                    </Button>
                                </div>
                            )}
                        </Section>
                        {!isWalkInVisit && correspondence.appointment && (
                            <Section
                                title="Penanggung Jawab & Undangan Kalender"
                                icon={Mail}
                            >
                                <dl className="grid gap-4 sm:grid-cols-2">
                                    <Info
                                        label="Unit Penanggung Jawab"
                                        value={
                                            correspondence.appointment.team
                                                ? `[${correspondence.appointment.team.code}] ${correspondence.appointment.team.name}`
                                                : 'Sekretariat Pimpinan (SEKPRI)'
                                        }
                                    />
                                    <Info
                                        label="PIC SEKPRI"
                                        value={
                                            correspondence.appointment.staff
                                                ?.name || 'Belum ditugaskan'
                                        }
                                    />
                                    <div className="rounded-lg border border-border/70 bg-muted/30 p-3 sm:col-span-2">
                                        <div className="flex items-center justify-between gap-2">
                                            <dt className="text-xs font-semibold text-muted-foreground">
                                                Email Direktur Tujuan (Opsional
                                                — Google Calendar)
                                            </dt>
                                            {canManageDirectorEmail && (
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="sm"
                                                    className="h-7 text-xs text-primary"
                                                    onClick={() => {
                                                        directorForm.setData(
                                                            'director_email',
                                                            correspondence.director_email ??
                                                                '',
                                                        );
                                                        setDirectorModalOpen(
                                                            true,
                                                        );
                                                    }}
                                                >
                                                    {correspondence.director_email
                                                        ? 'Ubah Email'
                                                        : 'Atur Email (Opsional)'}
                                                </Button>
                                            )}
                                        </div>
                                        <dd className="mt-1 text-sm font-medium">
                                            {correspondence.director_email ? (
                                                <span className="inline-flex items-center gap-1.5 text-foreground">
                                                    <Mail className="size-3.5 text-muted-foreground" />
                                                    {
                                                        correspondence.director_email
                                                    }
                                                </span>
                                            ) : (
                                                <span className="text-xs text-muted-foreground italic">
                                                    Tidak diatur (opsional —
                                                    agenda tetap disinkronkan ke
                                                    Google Calendar)
                                                </span>
                                            )}
                                        </dd>
                                    </div>
                                    {(correspondence.public_notes ||
                                        correspondence.public_response ||
                                        correspondence.internal_response ||
                                        correspondence.decision_reason) && (
                                        <>
                                            {correspondence.public_notes && (
                                                <Info
                                                    label="Pesan / catatan publik"
                                                    value={
                                                        correspondence.public_notes
                                                    }
                                                />
                                            )}
                                            {correspondence.public_response && (
                                                <Info
                                                    label="Respons resmi untuk pengunjung"
                                                    value={
                                                        correspondence.public_response
                                                    }
                                                />
                                            )}
                                            {correspondence.internal_response && (
                                                <Info
                                                    label="Respons internal pimpinan"
                                                    value={
                                                        correspondence.internal_response
                                                    }
                                                />
                                            )}
                                            {correspondence.decision_reason && (
                                                <Info
                                                    label="Alasan keputusan"
                                                    value={
                                                        correspondence.decision_reason
                                                    }
                                                />
                                            )}
                                        </>
                                    )}
                                </dl>
                            </Section>
                        )}
                        {correspondence.appointment && (
                            <>
                                <Section
                                    title="Realisasi Pertemuan Janji Temu"
                                    icon={Calendar}
                                >
                                    <dl className="grid gap-4 sm:grid-cols-2">
                                        <Info
                                            label="Status Janji Temu Operasional"
                                            value={
                                                correspondence.appointment
                                                    .status ||
                                                'Belum ada status'
                                            }
                                        />
                                        <Info
                                            label="Jadwal Rencana"
                                            value={
                                                correspondence.appointment
                                                    .scheduled_at
                                                    ? new Date(
                                                          correspondence
                                                              .appointment
                                                              .scheduled_at,
                                                      ).toLocaleString('id-ID')
                                                    : 'Belum dijadwalkan'
                                            }
                                        />
                                        <Info
                                            label="Waktu Mulai"
                                            value={
                                                correspondence.appointment
                                                    .started_at
                                                    ? new Date(
                                                          correspondence
                                                              .appointment
                                                              .started_at,
                                                      ).toLocaleString('id-ID')
                                                    : 'Belum dimulai'
                                            }
                                        />
                                        <Info
                                            label="Waktu Selesai"
                                            value={
                                                correspondence.appointment
                                                    .completed_at
                                                    ? new Date(
                                                          correspondence
                                                              .appointment
                                                              .completed_at,
                                                      ).toLocaleString('id-ID')
                                                    : 'Belum selesai'
                                            }
                                        />
                                        <Info
                                            label="Hasil Pertemuan (Notulensi)"
                                            value={
                                                correspondence.appointment
                                                    .meeting_result ||
                                                'Belum dicatat'
                                            }
                                        />
                                        <Info
                                            label="Rencana Tindak Lanjut"
                                            value={
                                                correspondence.appointment
                                                    .follow_up ||
                                                'Belum dicatat'
                                            }
                                        />
                                        <Info
                                            label="Status Tindak Lanjut"
                                            value={
                                                correspondence.appointment
                                                    .follow_up_status ||
                                                'Belum ada tindak lanjut'
                                            }
                                        />
                                        <Info
                                            label="Feedback Pengunjung"
                                            value={
                                                correspondence.appointment
                                                    .status === 'Completed'
                                                    ? correspondence.appointment
                                                          .feedback_email_sent_at
                                                        ? 'Email feedback telah dikirimkan'
                                                        : 'Siap menerima feedback'
                                                    : 'Aktif setelah janji temu selesai'
                                            }
                                        />
                                    </dl>
                                </Section>
                                <ServiceResultSection
                                    record={{
                                        meeting_result:
                                            correspondence.appointment
                                                .meeting_result ?? null,
                                        follow_up:
                                            correspondence.appointment
                                                .follow_up ?? null,
                                        follow_up_status:
                                            correspondence.appointment
                                                .follow_up_status ??
                                            'Tidak Ada',
                                        result_recorded_at:
                                            correspondence.appointment
                                                .result_recorded_at ?? null,
                                        result_recorder:
                                            correspondence.appointment
                                                .result_recorder ?? null,
                                    }}
                                    canRecord={Boolean(
                                        appointment_capabilities?.can_record_result,
                                    )}
                                    url={`/appointments/${correspondence.appointment.id}/service-result`}
                                />
                            </>
                        )}
                        {correspondence.visit && (
                            <>
                                <Section
                                    title="Realisasi Pelaksanaan Kunjungan"
                                    icon={Calendar}
                                >
                                    <dl className="grid gap-4 sm:grid-cols-2">
                                        <Info
                                            label="Status Kunjungan Operasional"
                                            value={
                                                visitStatusBadge?.label ||
                                                correspondence.visit
                                                    .visit_status ||
                                                'Belum ada status'
                                            }
                                        />
                                        <Info
                                            label="Nomor Tiket"
                                            value={
                                                correspondence.visit
                                                    .ticket_number ||
                                                'Belum diterbitkan'
                                            }
                                        />
                                        <Info
                                            label="Unit Penanggung Jawab"
                                            value={
                                                visit_assignment?.team
                                                    ? `[${visit_assignment.team.code}] ${visit_assignment.team.name}`
                                                    : correspondence.visit.team
                                                      ? `[${correspondence.visit.team.code}] ${correspondence.visit.team.name}`
                                                      : 'Belum ditugaskan'
                                            }
                                        />
                                        <Info
                                            label="Pegawai Penanggung Jawab (PIC)"
                                            value={
                                                visit_assignment?.staff?.name ||
                                                correspondence.visit.staff
                                                    ?.name ||
                                                'Belum ditugaskan'
                                            }
                                        />
                                        <Info
                                            label="Waktu Kedatangan"
                                            value={
                                                correspondence.visit.arrived_at
                                                    ? new Date(
                                                          correspondence.visit
                                                              .arrived_at,
                                                      ).toLocaleString('id-ID')
                                                    : '—'
                                            }
                                        />
                                        <Info
                                            label="Waktu Mulai"
                                            value={
                                                correspondence.visit.started_at
                                                    ? new Date(
                                                          correspondence.visit
                                                              .started_at,
                                                      ).toLocaleString('id-ID')
                                                    : 'Belum dimulai'
                                            }
                                        />
                                        <Info
                                            label="Waktu Selesai"
                                            value={
                                                correspondence.visit
                                                    .completed_at
                                                    ? new Date(
                                                          correspondence.visit
                                                              .completed_at,
                                                      ).toLocaleString('id-ID')
                                                    : 'Belum selesai'
                                            }
                                        />
                                        <Info
                                            label="Status Tindak Lanjut"
                                            value={
                                                correspondence.visit
                                                    .follow_up_status ||
                                                'Belum ada tindak lanjut'
                                            }
                                        />
                                    </dl>
                                </Section>

                                {(correspondence.visit.visit_status ===
                                    'Completed' ||
                                    Boolean(
                                        visit_capabilities?.can_record_result,
                                    ) ||
                                    Boolean(
                                        correspondence.visit.result_recorded_at,
                                    )) && (
                                    <ServiceResultSection
                                        key={`${correspondence.visit.id}-${correspondence.visit.result_recorded_at ?? 'empty'}`}
                                        record={{
                                            meeting_result:
                                                correspondence.visit
                                                    .meeting_result ?? null,
                                            follow_up:
                                                correspondence.visit
                                                    .follow_up ?? null,
                                            follow_up_status:
                                                correspondence.visit
                                                    .follow_up_status ??
                                                'Tidak Ada',
                                            result_recorded_at:
                                                correspondence.visit
                                                    .result_recorded_at ?? null,
                                            result_recorder:
                                                correspondence.visit
                                                    .result_recorder ?? null,
                                        }}
                                        canRecord={Boolean(
                                            visit_capabilities?.can_record_result,
                                        )}
                                        url={`/visits/${correspondence.visit.id}/service-result`}
                                    />
                                )}
                            </>
                        )}
                    </div>
                    <aside className="min-w-0 space-y-4">
                        {correspondence.visit &&
                            (visit_capabilities?.can_verify ||
                            visit_capabilities?.can_start_service ||
                            visit_capabilities?.can_complete ? (
                                <Section
                                    title="Aksi Pelayanan Kunjungan"
                                    icon={Calendar}
                                >
                                    <div className="grid gap-2">
                                        {visit_capabilities.can_verify && (
                                            <Button
                                                type="button"
                                                className="w-full gap-2"
                                                disabled={
                                                    isVerifyingVisit ||
                                                    isStartingVisit ||
                                                    isCompletingVisit
                                                }
                                                onClick={() => {
                                                    setVisitRemarks('');
                                                    setVisitVerifyModalOpen(
                                                        true,
                                                    );
                                                }}
                                            >
                                                <CheckCircle className="size-4" />
                                                Verifikasi Data
                                            </Button>
                                        )}
                                        {visit_capabilities.can_start_service && (
                                            <Button
                                                type="button"
                                                className="w-full gap-2"
                                                disabled={
                                                    isVerifyingVisit ||
                                                    isStartingVisit ||
                                                    isCompletingVisit
                                                }
                                                onClick={() => {
                                                    setVisitRemarks('');
                                                    setVisitStartModalOpen(
                                                        true,
                                                    );
                                                }}
                                            >
                                                <Play className="size-4" />
                                                Mulai Melayani
                                            </Button>
                                        )}
                                        {visit_capabilities.can_complete && (
                                            <Button
                                                type="button"
                                                className="w-full gap-2"
                                                variant="secondary"
                                                disabled={
                                                    isVerifyingVisit ||
                                                    isStartingVisit ||
                                                    isCompletingVisit
                                                }
                                                onClick={() => {
                                                    setVisitRemarks('');
                                                    setVisitCompleteModalOpen(
                                                        true,
                                                    );
                                                }}
                                            >
                                                <CheckCircle className="size-4" />
                                                Selesaikan Pelayanan
                                            </Button>
                                        )}
                                    </div>
                                </Section>
                            ) : correspondence.visit.visit_status ===
                              'Created' ? (
                                <Section
                                    title="Status Operasional Kunjungan"
                                    icon={Clock}
                                >
                                    <p className="text-xs leading-relaxed text-muted-foreground">
                                        {visit_assignment?.staff_id
                                            ? 'Kunjungan masih menunggu verifikasi data oleh PIC yang ditugaskan atau Admin/Front Office sebelum pelayanan dapat dimulai.'
                                            : 'Kunjungan masih menunggu penugasan PIC oleh Admin/Front Office sebelum dapat diverifikasi dan dilayani.'}
                                    </p>
                                </Section>
                            ) : null)}
                        {correspondence.appointment &&
                            (appointment_capabilities?.can_verify ||
                            appointment_capabilities?.can_reject ||
                            appointment_capabilities?.can_start ||
                            appointment_capabilities?.can_complete ? (
                                <Section
                                    title="Aksi Operasional Janji Temu"
                                    icon={Calendar}
                                >
                                    <div className="grid gap-2">
                                        {appointment_capabilities.can_verify && (
                                            <Button
                                                type="button"
                                                className="w-full gap-2"
                                                onClick={() => {
                                                    setVerifyDirectorEmail(
                                                        correspondence.director_email ??
                                                            '',
                                                    );
                                                    setVerifyModalOpen(true);
                                                }}
                                            >
                                                <CheckCircle className="size-4" />
                                                Verifikasi Data
                                            </Button>
                                        )}
                                        {appointment_capabilities.can_start && (
                                            <Button
                                                type="button"
                                                className="w-full gap-2"
                                                onClick={() =>
                                                    setStartModalOpen(true)
                                                }
                                            >
                                                <Play className="size-4" />
                                                Mulai Pertemuan
                                            </Button>
                                        )}
                                        {appointment_capabilities.can_complete && (
                                            <Button
                                                type="button"
                                                className="w-full gap-2"
                                                variant="secondary"
                                                onClick={() =>
                                                    setCompleteModalOpen(true)
                                                }
                                            >
                                                <CheckCircle className="size-4" />
                                                Selesaikan Pertemuan
                                            </Button>
                                        )}
                                        {appointment_capabilities.can_reject && (
                                            <Button
                                                type="button"
                                                variant="destructive"
                                                className="w-full gap-2"
                                                onClick={() => {
                                                    setRejectReason('');
                                                    setRejectModalOpen(true);
                                                }}
                                            >
                                                <XCircle className="size-4" />
                                                Tolak Pengajuan
                                            </Button>
                                        )}
                                    </div>
                                </Section>
                            ) : correspondence.appointment.status ===
                              'Pending' ? (
                                <Section
                                    title="Status Verifikasi Janji Temu"
                                    icon={Clock}
                                >
                                    <p className="text-xs leading-relaxed text-muted-foreground">
                                        {correspondence.appointment.staff
                                            ? `Pengajuan ini ditugaskan ke ${correspondence.appointment.staff.name}. Hanya PIC SEKPRI yang ditugaskan yang dapat memverifikasi dan memproses pertemuan.`
                                            : 'Menunggu penetapan PIC SEKPRI sebelum dapat diverifikasi.'}
                                    </p>
                                </Section>
                            ) : null)}
                        {isWalkInVisit ? (
                            <Section
                                title="Riwayat Status Kunjungan"
                                icon={Clock}
                            >
                                <ol className="space-y-4">
                                    {visit_milestones.map((log) => {
                                        const cfg = visitStatusConfig(
                                            log.new_status,
                                        );

                                        return (
                                            <li
                                                key={log.id}
                                                className="relative border-l border-border pl-4"
                                            >
                                                <span
                                                    className={cn(
                                                        'absolute top-1.5 -left-1 size-2 rounded-full',
                                                        cfg.dotColor,
                                                    )}
                                                />
                                                <p className="text-sm font-semibold">
                                                    {visitStatusLabel(
                                                        log.new_status,
                                                    )}
                                                </p>
                                                {log.actor && (
                                                    <p className="text-xs text-muted-foreground">
                                                        {log.actor.name}
                                                    </p>
                                                )}
                                                {log.created_at && (
                                                    <p className="text-xs text-muted-foreground">
                                                        {new Date(
                                                            log.created_at,
                                                        ).toLocaleString(
                                                            'id-ID',
                                                        )}
                                                    </p>
                                                )}
                                                {log.remarks && (
                                                    <p className="mt-1 text-xs whitespace-pre-wrap text-muted-foreground">
                                                        {log.remarks}
                                                    </p>
                                                )}
                                            </li>
                                        );
                                    })}
                                    {visit_milestones.length === 0 && (
                                        <li className="text-sm text-muted-foreground">
                                            Belum ada riwayat status kunjungan.
                                        </li>
                                    )}
                                </ol>
                            </Section>
                        ) : (
                            <Section title="Riwayat Proses" icon={Clock}>
                                <ol className="space-y-4">
                                    {correspondence.logs?.map((log) => (
                                        <li
                                            key={log.id}
                                            className="relative border-l border-border pl-4"
                                        >
                                            <span className="absolute top-1 -left-1 size-2 rounded-full bg-primary" />
                                            <p className="text-sm font-semibold">
                                                {eventLabels[log.event] ??
                                                    log.event}
                                            </p>
                                            {log.actor && (
                                                <p className="text-xs text-muted-foreground">
                                                    {log.actor.name}
                                                </p>
                                            )}
                                            <p className="text-xs text-muted-foreground">
                                                {new Date(
                                                    log.created_at,
                                                ).toLocaleString('id-ID')}
                                            </p>
                                            {log.reason && (
                                                <p className="mt-1 text-sm whitespace-pre-wrap">
                                                    {log.reason}
                                                </p>
                                            )}
                                        </li>
                                    ))}
                                    {!correspondence.logs?.length && (
                                        <li className="text-sm text-muted-foreground">
                                            Belum ada riwayat.
                                        </li>
                                    )}
                                </ol>
                            </Section>
                        )}
                    </aside>
                </div>
            </div>
            <Dialog
                open={verifyModalOpen}
                onOpenChange={(open) =>
                    !isVerifying && setVerifyModalOpen(open)
                }
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Verifikasi Data Janji Temu</DialogTitle>
                        <DialogDescription>
                            Pastikan berkas dan jadwal janji temu sudah sesuai
                            sebelum disetujui. Email Direktur bersifat opsional
                            dan dapat dilewati.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="space-y-3">
                        <div className="grid gap-1.5">
                            <Label htmlFor="verify_director_email">
                                Email Direktur Tujuan (Opsional)
                            </Label>
                            <Input
                                id="verify_director_email"
                                type="email"
                                placeholder="contoh: direktur.sumberdaya@kemdiktisaintek.go.id"
                                value={verifyDirectorEmail}
                                onChange={(event) =>
                                    setVerifyDirectorEmail(event.target.value)
                                }
                                disabled={isVerifying}
                            />
                            <p className="text-xs text-muted-foreground">
                                Opsional — Hanya ditambahkan sebagai attendee
                                pada event Google Calendar. Biarkan kosong atau
                                klik Lewati jika tidak diperlukan.
                            </p>
                        </div>
                    </div>
                    <DialogFooter className="flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            disabled={isVerifying}
                            onClick={() => setVerifyModalOpen(false)}
                        >
                            Batal
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={isVerifying}
                            onClick={() => handleVerifyAppointment(true)}
                        >
                            Lewati Email & Verifikasi
                        </Button>
                        <Button
                            type="button"
                            disabled={isVerifying}
                            onClick={() => handleVerifyAppointment(false)}
                        >
                            {isVerifying && <Spinner />}
                            Verifikasi Data
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <Dialog
                open={rejectModalOpen}
                onOpenChange={(open) =>
                    !isRejecting && setRejectModalOpen(open)
                }
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Tolak Pengajuan Janji Temu</DialogTitle>
                        <DialogDescription>
                            Tuliskan alasan penolakan pengajuan janji temu ini.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={handleRejectAppointment}
                        className="space-y-4"
                    >
                        <div className="grid gap-2">
                            <Label htmlFor="reject_reason">
                                Alasan Penolakan *
                            </Label>
                            <Textarea
                                id="reject_reason"
                                maxLength={2000}
                                value={rejectReason}
                                onChange={(event) =>
                                    setRejectReason(event.target.value)
                                }
                                placeholder="Masukkan alasan penolakan..."
                                disabled={isRejecting}
                                required
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={isRejecting}
                                onClick={() => setRejectModalOpen(false)}
                            >
                                Batal
                            </Button>
                            <Button
                                type="submit"
                                variant="destructive"
                                disabled={isRejecting || !rejectReason.trim()}
                            >
                                {isRejecting && <Spinner />}
                                Tolak Pengajuan
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
            <ConfirmationDialog
                open={startModalOpen}
                onOpenChange={setStartModalOpen}
                title="Mulai Pertemuan Pimpinan?"
                description="Apakah Anda yakin ingin memulai pertemuan janji temu pimpinan ini sekarang?"
                confirmText={isStarting ? 'Memproses...' : 'Mulai Pertemuan'}
                loading={isStarting}
                onConfirm={handleStartAppointment}
            />

            <ConfirmationDialog
                open={completeModalOpen}
                onOpenChange={setCompleteModalOpen}
                title="Akhiri Pertemuan Pimpinan?"
                description="Apakah Anda yakin ingin mengakhiri pertemuan ini? Pengunjung akan menerima email feedback otomatis setelah pertemuan diselesaikan."
                confirmText={
                    isCompleting ? 'Memproses...' : 'Ya, Akhiri Pertemuan'
                }
                loading={isCompleting}
                onConfirm={handleCompleteAppointment}
            />

            <ConfirmationDialog
                open={visitVerifyModalOpen}
                onOpenChange={(open) =>
                    !isVerifyingVisit && setVisitVerifyModalOpen(open)
                }
                title="Verifikasi Data Kunjungan?"
                description={`Apakah Anda yakin ingin memverifikasi kunjungan langsung dari ${correspondence.visit?.visitor.name ?? 'pengunjung'}?`}
                confirmText={
                    isVerifyingVisit ? 'Memverifikasi...' : 'Verifikasi Data'
                }
                loading={isVerifyingVisit}
                onConfirm={handleVerifyVisit}
            >
                <div className="grid gap-2">
                    <Label
                        htmlFor="visit-verify-remarks"
                        className="text-xs font-semibold text-muted-foreground"
                    >
                        Catatan (Opsional)
                    </Label>
                    <Textarea
                        id="visit-verify-remarks"
                        rows={2}
                        placeholder="Tambahkan catatan verifikasi..."
                        value={visitRemarks}
                        onChange={(e) => setVisitRemarks(e.target.value)}
                        disabled={isVerifyingVisit}
                    />
                </div>
            </ConfirmationDialog>

            <ConfirmationDialog
                open={visitStartModalOpen}
                onOpenChange={(open) =>
                    !isStartingVisit && setVisitStartModalOpen(open)
                }
                title="Mulai Melayani Pengunjung?"
                description={`Apakah Anda yakin ingin mulai melayani kunjungan langsung untuk ${correspondence.visit?.visitor.name ?? 'pengunjung'}?`}
                confirmText={
                    isStartingVisit ? 'Memproses...' : 'Mulai Melayani'
                }
                loading={isStartingVisit}
                onConfirm={handleStartVisit}
            >
                <div className="grid gap-2">
                    <Label
                        htmlFor="visit-start-remarks"
                        className="text-xs font-semibold text-muted-foreground"
                    >
                        Catatan (Opsional)
                    </Label>
                    <Textarea
                        id="visit-start-remarks"
                        rows={2}
                        placeholder="Tambahkan catatan pelayanan..."
                        value={visitRemarks}
                        onChange={(e) => setVisitRemarks(e.target.value)}
                        disabled={isStartingVisit}
                    />
                </div>
            </ConfirmationDialog>

            <ConfirmationDialog
                open={visitCompleteModalOpen}
                onOpenChange={(open) =>
                    !isCompletingVisit && setVisitCompleteModalOpen(open)
                }
                title="Selesaikan Pelayanan Kunjungan?"
                description={`Apakah Anda yakin ingin menyelesaikan pelayanan kunjungan langsung untuk ${correspondence.visit?.visitor.name ?? 'pengunjung'}? Status kunjungan akan diperbarui menjadi Selesai.`}
                confirmText={
                    isCompletingVisit ? 'Memproses...' : 'Selesaikan Pelayanan'
                }
                loading={isCompletingVisit}
                onConfirm={handleCompleteVisit}
            >
                <div className="grid gap-2">
                    <Label
                        htmlFor="visit-complete-remarks"
                        className="text-xs font-semibold text-muted-foreground"
                    >
                        Catatan (Opsional)
                    </Label>
                    <Textarea
                        id="visit-complete-remarks"
                        rows={2}
                        placeholder="Tambahkan catatan penyelesaian..."
                        value={visitRemarks}
                        onChange={(e) => setVisitRemarks(e.target.value)}
                        disabled={isCompletingVisit}
                    />
                </div>
            </ConfirmationDialog>

            <Dialog
                open={directorModalOpen}
                onOpenChange={setDirectorModalOpen}
            >
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>
                            Atur Email Direktur Tujuan (Opsional)
                        </DialogTitle>
                        <DialogDescription>
                            Email ini bersifat opsional dan hanya digunakan
                            untuk menambahkan Direktur sebagai undangan di event
                            Google Calendar. Jika dilewati atau dikosongkan,
                            agenda tetap disinkronkan ke Google Calendar tanpa
                            mengirim email dari aplikasi.
                        </DialogDescription>
                    </DialogHeader>
                    <form
                        onSubmit={handleUpdateDirectorEmail}
                        className="space-y-4"
                    >
                        <div>
                            <Label htmlFor="edit_director_email">
                                Email Direktur (Opsional)
                            </Label>
                            <Input
                                id="edit_director_email"
                                type="email"
                                placeholder="contoh: direktur.sumberdaya@kemdiktisaintek.go.id"
                                value={directorForm.data.director_email}
                                onChange={(e) =>
                                    directorForm.setData(
                                        'director_email',
                                        e.target.value,
                                    )
                                }
                            />
                            <Error text={directorForm.errors.director_email} />
                        </div>
                        <DialogFooter className="flex-wrap gap-2">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={directorForm.processing}
                                onClick={() => setDirectorModalOpen(false)}
                            >
                                Batal
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                disabled={directorForm.processing}
                                onClick={handleClearAndSkipDirectorEmail}
                            >
                                Lewati / Kosongkan
                            </Button>
                            <Button
                                type="submit"
                                disabled={
                                    directorForm.processing ||
                                    !isDirectorInputValid
                                }
                            >
                                {directorForm.processing && <Spinner />}
                                Simpan Email
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AdminDashboardLayout>
    );
}

function Section({
    title,
    icon: Icon,
    children,
}: {
    title: string;
    icon: React.ComponentType<{ className?: string }>;
    children: React.ReactNode;
}) {
    return (
        <section className="neo-subtle min-w-0 rounded-xl border border-border bg-card p-4">
            <h2 className="mb-4 flex items-center gap-2 font-semibold">
                <Icon className="size-4 text-primary" />
                {title}
            </h2>
            {children}
        </section>
    );
}
function Info({ label, value }: { label: string; value?: string | null }) {
    return (
        <div className="min-w-0">
            <dt className="text-xs text-muted-foreground">{label}</dt>
            <dd className="text-sm font-medium break-words whitespace-pre-wrap">
                {value || '—'}
            </dd>
        </div>
    );
}
function Error({ text }: { text?: string }) {
    return text ? <p className="text-sm text-destructive">{text}</p> : null;
}
