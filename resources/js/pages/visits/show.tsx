import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Check,
    Copy,
    Download,
    ExternalLink,
    FileText,
    History,
    MessageSquare,
    MoreVertical,
    Pencil,
    Phone,
    QrCode,
    Star,
    Trash2,
    Upload,
    User,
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
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import { onRatingKey } from '@/lib/rating';
import { cn } from '@/lib/utils';
import { visitStatusConfig, visitStatusLabel } from '@/lib/visit-status';
import type { Visit } from '@/types';

type Props = {
    visit: Visit;
    milestones: Visit['logs'];
    feedbackQr?: { url: string; svg: string } | null;
    feedbackSubmitted: boolean;
    transitions: {
        can_verify: boolean;
        can_check_in: boolean;
        can_waiting: boolean;
        can_start_service: boolean;
        can_complete: boolean;
        can_enqueue: boolean;
    };
    can: {
        update: boolean;
        reception: boolean;
        service: boolean;
        delete: boolean;
        recordResult: boolean;
    };
    layout_variant: 'admin' | 'staff' | 'front_office' | 'visitor';
};

const inputCls =
    'w-full rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60 resize-y';

function FeedbackForm({ visitId }: { visitId: string }) {
    const { data, setData, post, processing, errors } = useForm({
        rating: 0,
        comment: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        post(`/visits/${visitId}/feedback`, {
            onSuccess: () =>
                toast.success('Feedback berhasil dikirim. Terima kasih!'),
            onError: () => toast.error('Gagal mengirim feedback.'),
        });
    };

    return (
        <form onSubmit={handleSubmit} className="space-y-4">
            <div>
                <Label className="text-sm font-semibold text-muted-foreground">
                    Rating <span className="text-destructive">*</span>
                </Label>
                <div
                    role="slider"
                    aria-labelledby="visit-rating-label"
                    aria-valuemin={1}
                    aria-valuemax={5}
                    aria-valuenow={data.rating}
                    aria-valuetext={
                        data.rating > 0
                            ? `${data.rating} dari 5`
                            : 'Belum dipilih'
                    }
                    tabIndex={0}
                    onKeyDown={(e) =>
                        onRatingKey(e.key, data.rating, (n) =>
                            setData('rating', n),
                        )
                    }
                    className="mt-1 flex w-fit items-center gap-1 rounded-lg focus:ring-2 focus:ring-ring focus:outline-none"
                >
                    <span id="visit-rating-label" className="sr-only">
                        Rating
                    </span>
                    {[1, 2, 3, 4, 5].map((star) => (
                        <Star
                            key={star}
                            onClick={() => setData('rating', star)}
                            className={`h-8 w-8 cursor-pointer transition-colors ${star <= data.rating ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground/30 hover:text-amber-300'}`}
                        />
                    ))}
                </div>
                {errors.rating && (
                    <p className="mt-1 text-xs text-destructive">
                        {errors.rating}
                    </p>
                )}
            </div>
            <div>
                <Label
                    htmlFor="comment"
                    className="text-sm font-semibold text-muted-foreground"
                >
                    Komentar{' '}
                    <span className="text-xs font-normal text-muted-foreground/70">
                        (Opsional)
                    </span>
                </Label>
                <Textarea
                    id="comment"
                    rows={3}
                    placeholder="Tulis komentar..."
                    value={data.comment}
                    onChange={(e) => setData('comment', e.target.value)}
                    className={cn(inputCls, 'mt-1')}
                />
            </div>
            <button
                type="submit"
                disabled={processing || data.rating === 0}
                className="neo-raised active:neo-recessed inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-medium text-primary-foreground hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
            >
                {processing && <Spinner className="h-4 w-4" />}
                Kirim Feedback
            </button>
        </form>
    );
}

function StatusBadge({ status }: { status: string }) {
    const config = visitStatusConfig(status);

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

function formatDate(iso: string | null | undefined): string {
    if (!iso) {
        return '—';
    }

    const d = new Date(iso);

    if (isNaN(d.getTime())) {
        return '—';
    }

    return (
        d.toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }) +
        ' · ' +
        d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) +
        ' WIB'
    );
}

export default function VisitShow({
    visit,
    milestones,
    feedbackQr,
    feedbackSubmitted,
    transitions,
    can,
    layout_variant,
}: Props) {
    const isStaffPortal = layout_variant === 'staff';
    const isVisitorPortal = layout_variant === 'visitor';
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);
    const [letterDeleteModalOpen, setLetterDeleteModalOpen] = useState(false);
    const [isLetterDeleting, setIsLetterDeleting] = useState(false);
    const [qrModalOpen, setQrModalOpen] = useState(false);
    const [copied, setCopied] = useState(false);

    const handleCopyUrl = () => {
        if (feedbackQr?.url) {
            navigator.clipboard.writeText(feedbackQr.url);
            setCopied(true);
            toast.success('Tautan feedback disalin ke clipboard.');
            setTimeout(() => setCopied(false), 2500);
        }
    };

    // Workflow dialogs
    const [verifyOpen, setVerifyOpen] = useState(false);
    const [checkInOpen, setCheckInOpen] = useState(false);
    const [waitingOpen, setWaitingOpen] = useState(false);
    const [enqueueOpen, setEnqueueOpen] = useState(false);
    const [startOpen, setStartOpen] = useState(false);
    const [completeOpen, setCompleteOpen] = useState(false);
    const [pendingAction, setPendingAction] = useState<string | null>(null);

    const {
        data: wfData,
        setData: setWfData,
        post: wfPost,
        processing: wfProcessing,
        reset: resetWf,
    } = useForm({ remarks: '' });

    const letterForm = useForm({ letter: null as File | null });

    const workflow = (
        action: string,
        successMsg: string,
        setter: (open: boolean) => void,
    ) => {
        setPendingAction(action);
        wfPost(`/visits/${visit.id}/${action}`, {
            preserveScroll: true,
            onSuccess: () => {
                setter(false);
                resetWf();
                toast.success(successMsg);
            },
            onError: () => toast.error('Transisi tidak diizinkan.'),
            onFinish: () => setPendingAction(null),
        });
    };

    const loadingLabel = (action: string) =>
        action === 'verify' ? 'Memverifikasi...' : 'Memproses...';

    const handleUploadLetter = (e: React.FormEvent) => {
        e.preventDefault();
        letterForm.post(`/visits/${visit.id}/letter`, {
            preserveScroll: true,
            onSuccess: () => {
                letterForm.reset();
                toast.success('Surat tugas diunggah.');
            },
            onError: () => toast.error('Gagal mengunggah.'),
        });
    };

    const handleDeleteLetter = () => {
        setIsLetterDeleting(true);
        router.delete(`/visits/${visit.id}/letter`, {
            preserveScroll: true,
            onSuccess: () => {
                setLetterDeleteModalOpen(false);
                toast.success('Surat tugas dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus surat tugas.');
                setIsLetterDeleting(false);
            },
        });
    };

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/visits/${visit.id}`, {
            onSuccess: () => toast.success('Kunjungan langsung dihapus.'),
            onError: () => {
                toast.error('Gagal menghapus kunjungan langsung.');
                setIsDeleting(false);
            },
        });
    };

    // Reception-stage actions (verify/check-in/waiting) are gated by can.reception;
    // service-stage actions (start-service/complete) are separate from administrative updates.
    const receptionKeys = new Set(['verify', 'check-in', 'waiting']);
    const hasWorkflowActions =
        transitions.can_enqueue ||
        (can.reception &&
            (transitions.can_verify ||
                transitions.can_check_in ||
                transitions.can_waiting)) ||
        (can.service &&
            (transitions.can_start_service || transitions.can_complete));

    const orderedTransitions = [
        { key: 'verify', label: 'Verifikasi', open: () => setVerifyOpen(true) },
        {
            key: 'check-in',
            label: 'Check-in',
            open: () => setCheckInOpen(true),
        },
        {
            key: 'waiting',
            label: 'Masukkan ke Antrean',
            open: () => setWaitingOpen(true),
        },
        {
            key: 'start-service',
            label: 'Mulai Melayani',
            open: () => setStartOpen(true),
        },
        {
            key: 'complete',
            label: 'Selesaikan',
            open: () => setCompleteOpen(true),
        },
    ] as const;

    const transitionFlags: Record<string, boolean> = {
        verify: transitions.can_verify,
        'check-in': transitions.can_check_in,
        waiting: transitions.can_waiting,
        'start-service': transitions.can_start_service,
        complete: transitions.can_complete,
    };

    const allowedTransitions = orderedTransitions.filter(
        (t) =>
            transitionFlags[t.key] &&
            (receptionKeys.has(t.key) ? can.reception : can.service),
    );
    const primaryKey = allowedTransitions[0]?.key;
    const Layout = isVisitorPortal
        ? VisitorDashboardLayout
        : AdminDashboardLayout;

    const btnBase =
        'inline-flex h-10 items-center justify-center gap-1.5 rounded-xl px-4 text-xs font-semibold transition-all active:neo-recessed disabled:cursor-not-allowed disabled:opacity-50';
    const btnPrimary = `${btnBase} bg-primary text-primary-foreground neo-raised hover:bg-primary/90`;
    const btnNeutral = `${btnBase} border border-border bg-card text-foreground neo-raised hover:text-primary`;

    return (
        <Layout
            {...(!isVisitorPortal
                ? {
                      variant: layout_variant as
                          'admin' | 'staff' | 'front_office',
                  }
                : {})}
        >
            <Head title={`Kunjungan Langsung - ${visit.visitor?.name}`} />

            <div className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header */}
                <section className="neo-raised rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex min-w-0 flex-1 items-center gap-3">
                            <Link
                                href="/visits"
                                aria-label="Kembali ke Kunjungan Langsung"
                                className="neo-raised active:neo-recessed flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-muted-foreground hover:text-primary"
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                            <div className="min-w-0 flex-1">
                                <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                    Kunjungan Langsung
                                </p>
                                <h1 className="text-lg font-semibold break-words text-foreground">
                                    {visit.visitor?.name ??
                                        'Kunjungan Langsung'}
                                </h1>
                                <p className="text-xs break-words text-muted-foreground">
                                    {[
                                        visit.visitor?.institution_name,
                                        visit.visitor?.phone,
                                    ]
                                        .filter(Boolean)
                                        .join(' · ') || '—'}
                                </p>
                            </div>
                        </div>
                        <div className="flex shrink-0 items-center gap-2">
                            <StatusBadge status={visit.visit_status} />
                            {(can.update || can.delete) && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Aksi kunjungan"
                                            className="h-9 w-9 text-muted-foreground hover:bg-primary/10 hover:text-primary"
                                        >
                                            <MoreVertical className="h-4 w-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        className="neo-raised border-border bg-card"
                                    >
                                        {can.update && (
                                            <DropdownMenuItem
                                                asChild
                                                className="text-sm text-muted-foreground hover:bg-primary/10 hover:text-primary focus:bg-primary/10"
                                            >
                                                <Link
                                                    href={`/visits/${visit.id}/edit`}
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
                        {transitions.can_enqueue ? (
                            <button
                                type="button"
                                onClick={() => setEnqueueOpen(true)}
                                className={`${btnPrimary} min-h-11 w-full sm:w-auto`}
                            >
                                Masukkan ke Antrean
                            </button>
                        ) : (
                            <div className="flex flex-wrap items-center gap-2">
                                {allowedTransitions.map((t) => (
                                    <button
                                        key={t.key}
                                        type="button"
                                        onClick={t.open}
                                        className={
                                            t.key === primaryKey
                                                ? btnPrimary
                                                : btnNeutral
                                        }
                                    >
                                        {t.label}
                                    </button>
                                ))}
                            </div>
                        )}
                    </section>
                )}

                {isVisitorPortal &&
                    visit.queue_type === 'walk_in' &&
                    visit.queue_number != null && (
                        <section className="neo-raised rounded-xl border border-emerald-500/30 bg-card p-5 text-center">
                            <p className="flex items-center justify-center gap-2 text-sm font-semibold text-emerald-700">
                                <Check className="size-5" aria-hidden="true" />
                                Anda Sudah Masuk Antrean
                            </p>
                            <p className="mt-4 text-xs text-muted-foreground">
                                Nomor Antrean
                            </p>
                            <p className="mt-1 text-4xl font-extrabold tracking-tight text-primary">
                                A-{String(visit.queue_number).padStart(2, '0')}
                            </p>
                            <div className="mt-3">
                                <StatusBadge status={visit.visit_status} />
                            </div>
                        </section>
                    )}

                {/* Content columns */}
                <div className="grid gap-4 lg:grid-cols-2">
                    {/* Left column */}
                    <div className="flex flex-col gap-4">
                        {/* Informasi Pengunjung */}
                        <section className="neo-raised rounded-xl border border-border bg-card p-5">
                            <SectionTitle icon={User}>
                                Informasi Pengunjung
                            </SectionTitle>
                            {visit.visitor ? (
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <InfoItem
                                        label="Nama"
                                        primary
                                        value={
                                            isStaffPortal ? (
                                                visit.visitor.name
                                            ) : (
                                                <Link
                                                    href={`/visitors/${visit.visitor.id}`}
                                                    className="text-primary hover:underline"
                                                >
                                                    {visit.visitor.name}
                                                </Link>
                                            )
                                        }
                                    />
                                    <InfoItem
                                        label="Instansi"
                                        value={
                                            visit.visitor.institution_name ||
                                            '—'
                                        }
                                    />
                                    <InfoItem
                                        label="Nomor Telepon"
                                        value={visit.visitor.phone || '—'}
                                    />
                                    <InfoItem
                                        label="Alamat"
                                        value={visit.visitor.address || '—'}
                                    />
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    —
                                </p>
                            )}
                        </section>

                        {/* Informasi Kunjungan Langsung */}
                        <section className="neo-raised rounded-xl border border-border bg-card p-5">
                            <SectionTitle icon={FileText}>
                                Informasi Kunjungan Langsung
                            </SectionTitle>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <InfoItem
                                    label="Layanan"
                                    primary
                                    value={
                                        <span className="block">
                                            {visit.service?.name ?? '—'}
                                            {visit.service?.code && (
                                                <span className="ml-1 text-xs font-normal text-muted-foreground">
                                                    ({visit.service.code})
                                                </span>
                                            )}
                                        </span>
                                    }
                                />
                                <InfoItem
                                    label="Pegawai"
                                    value={
                                        visit.staff?.name ?? (
                                            <span className="text-muted-foreground/60 italic">
                                                Belum ditugaskan
                                            </span>
                                        )
                                    }
                                />
                                <InfoItem
                                    label="Sumber"
                                    value={
                                        visit.visit_source === 'Appointment'
                                            ? 'Janji Temu'
                                            : 'Walk-in'
                                    }
                                />
                                <InfoItem
                                    label="Waktu Kunjungan Langsung"
                                    value={formatDate(visit.created_at)}
                                />
                                {visit.visitor_position && (
                                    <InfoItem
                                        label="Jabatan Pengunjung"
                                        value={visit.visitor_position}
                                    />
                                )}
                                <InfoItem
                                    label="Keperluan"
                                    value={visit.notes || '—'}
                                />
                            </div>
                        </section>
                    </div>

                    <ServiceResultSection
                        record={visit}
                        canRecord={can.recordResult}
                        url={`/visits/${visit.id}/service-result`}
                    />

                    {/* Right column */}
                    <div className="flex flex-col gap-4">
                        {/* Surat Tugas */}
                        <section className="neo-raised rounded-xl border border-border bg-card p-5">
                            <SectionTitle icon={FileText}>
                                Surat Tugas
                            </SectionTitle>
                            {visit.assignment_letter ? (
                                <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card px-4 py-3">
                                    <div className="flex min-w-0 items-center gap-3">
                                        <FileText className="h-8 w-8 shrink-0 text-primary" />
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-medium text-foreground">
                                                {
                                                    visit.assignment_letter
                                                        .file_name
                                                }
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {(
                                                    visit.assignment_letter
                                                        .file_size / 1024
                                                ).toFixed(1)}{' '}
                                                KB
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:flex-wrap sm:items-center">
                                        <AssignmentLetterPreview
                                            previewUrl={`/visits/${visit.id}/letter/preview`}
                                            downloadUrl={`/visits/${visit.id}/letter`}
                                            triggerClassName="w-full sm:w-auto"
                                        />
                                        <a
                                            href={`/visits/${visit.id}/letter`}
                                            className={`${btnNeutral} min-h-11 w-full sm:w-auto`}
                                        >
                                            <Download className="h-4 w-4" />
                                            Unduh
                                        </a>
                                        {can.update && (
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setLetterDeleteModalOpen(
                                                        true,
                                                    )
                                                }
                                                className="neo-raised inline-flex h-9 items-center justify-center gap-1.5 rounded-xl border border-destructive/20 bg-destructive/10 px-4 text-xs font-semibold text-destructive hover:bg-destructive/20"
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
                                    {can.update && (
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
                                                            e.target
                                                                .files?.[0] ||
                                                            null;
                                                        letterForm.setData(
                                                            'letter',
                                                            file,
                                                        );
                                                    }}
                                                    className={inputCls}
                                                />
                                                {letterForm.errors.letter && (
                                                    <p className="mt-1 text-xs text-destructive">
                                                        {
                                                            letterForm.errors
                                                                .letter
                                                        }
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
                    </div>
                </div>

                <div className="grid items-start gap-4 md:grid-cols-2">
                    {/* Riwayat Status */}
                    <section className="neo-raised rounded-xl border border-border bg-card p-5">
                        <SectionTitle icon={History}>
                            Riwayat Status
                        </SectionTitle>
                        {milestones && milestones.length > 0 ? (
                            <ol className="relative space-y-6 before:absolute before:inset-y-1 before:left-[5px] before:w-px before:bg-[#d1d9e6]">
                                {milestones.map((log) => {
                                    const prevConfig = log.previous_status
                                        ? visitStatusConfig(log.previous_status)
                                        : null;
                                    const newConfig = visitStatusConfig(
                                        log.new_status,
                                    );

                                    return (
                                        <li
                                            key={log.id}
                                            className="relative pl-6"
                                        >
                                            <span
                                                className={cn(
                                                    'absolute top-1.5 left-0 h-[11px] w-[11px] rounded-full border border-border bg-card',
                                                    newConfig.dotColor,
                                                )}
                                            />
                                            <p className="text-sm font-medium text-foreground">
                                                {log.actor?.name ?? 'Sistem'}
                                            </p>
                                            <p className="mt-0.5 text-xs">
                                                {prevConfig ? (
                                                    <>
                                                        <span
                                                            className={
                                                                prevConfig.textColor
                                                            }
                                                        >
                                                            {visitStatusLabel(
                                                                log.previous_status ??
                                                                    '',
                                                            )}
                                                        </span>
                                                        <span className="mx-1.5 text-muted-foreground">
                                                            →
                                                        </span>
                                                    </>
                                                ) : (
                                                    <span className="text-muted-foreground">
                                                        Mulai
                                                    </span>
                                                )}
                                                <span
                                                    className={cn(
                                                        'font-medium',
                                                        newConfig.textColor,
                                                    )}
                                                >
                                                    {visitStatusLabel(
                                                        log.new_status,
                                                    )}
                                                </span>
                                            </p>
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                {formatDate(log.created_at)}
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

                    {/* Feedback */}
                    {!isVisitorPortal && (
                        <section className="neo-raised rounded-xl border border-border bg-card p-5">
                            <SectionTitle icon={MessageSquare}>
                                Feedback Pengunjung
                            </SectionTitle>

                            {visit.visit_status !== 'Completed' ? (
                                <div className="rounded-xl border border-border bg-muted/50 p-4">
                                    <p className="text-sm font-semibold text-foreground">
                                        Feedback Belum Tersedia
                                    </p>
                                    <p className="mt-1 text-xs leading-relaxed text-muted-foreground">
                                        Feedback dapat diberikan setelah
                                        pertemuan selesai.
                                    </p>
                                </div>
                            ) : feedbackSubmitted && visit.feedback ? (
                                <div className="space-y-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div
                                            className="flex items-center gap-1"
                                            aria-label={`${visit.feedback.rating} dari 5 bintang`}
                                        >
                                            {[1, 2, 3, 4, 5].map((star) => (
                                                <Star
                                                    key={star}
                                                    className={cn(
                                                        'size-5',
                                                        star <=
                                                            visit.feedback!
                                                                .rating
                                                            ? 'fill-amber-400 text-amber-400'
                                                            : 'text-muted-foreground/30',
                                                    )}
                                                    aria-hidden="true"
                                                />
                                            ))}
                                            <span className="ml-1 text-sm font-semibold">
                                                {visit.feedback.rating}/5
                                            </span>
                                        </div>
                                        <span className="inline-flex items-center gap-1 rounded-full border border-border bg-muted px-2.5 py-1 text-xs font-semibold text-foreground">
                                            <Check
                                                className="size-3.5"
                                                aria-hidden="true"
                                            />
                                            Sudah diberikan
                                        </span>
                                    </div>
                                    <div>
                                        <p className="text-xs font-medium text-muted-foreground">
                                            Komentar
                                        </p>
                                        <p className="mt-1 text-sm leading-relaxed break-words text-foreground">
                                            {visit.feedback.comment ||
                                                'Tidak ada komentar.'}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs font-medium text-muted-foreground">
                                            Tanggal
                                        </p>
                                        <p className="mt-1 text-sm text-foreground">
                                            {formatDate(
                                                visit.feedback.submitted_at,
                                            )}
                                        </p>
                                    </div>
                                </div>
                            ) : feedbackQr ? (
                                <div className="flex flex-col items-start justify-between gap-4 rounded-xl border border-border bg-muted/50 p-4 sm:flex-row sm:items-center">
                                    <div className="min-w-0 space-y-1">
                                        <h4 className="text-sm font-semibold text-foreground">
                                            Feedback Pengunjung Melalui QR Code
                                        </h4>
                                        <p className="text-xs leading-relaxed text-muted-foreground">
                                            Tunjukkan QR Code kepada pengunjung
                                            agar mereka dapat memberikan
                                            penilaian dan masukan layanan
                                            melalui smartphone mereka.
                                        </p>
                                    </div>
                                    <Button
                                        type="button"
                                        onClick={() => setQrModalOpen(true)}
                                        className="inline-flex min-h-11 w-full shrink-0 items-center gap-2 rounded-xl bg-primary px-4 text-xs font-semibold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 sm:w-auto"
                                    >
                                        <QrCode className="h-4 w-4" />
                                        Tampilkan QR Feedback
                                    </Button>
                                </div>
                            ) : (
                                <div className="rounded-xl border border-border bg-muted/50 p-4">
                                    <p className="text-sm font-semibold text-foreground">
                                        Feedback Belum Diberikan
                                    </p>
                                    <p className="mt-1 text-xs leading-relaxed text-muted-foreground">
                                        Pengunjung belum memberikan penilaian
                                        untuk pertemuan ini.
                                    </p>
                                </div>
                            )}
                        </section>
                    )}
                </div>
            </div>

            {/* Confirmation Dialogs */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Kunjungan Langsung"
                description={`Apakah Anda yakin ingin menghapus kunjungan dengan "${visit.visitor?.name}"?`}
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
                open={verifyOpen}
                onOpenChange={setVerifyOpen}
                title="Verifikasi Kunjungan Langsung?"
                description={`Apakah Anda yakin ingin memverifikasi kunjungan ini?\n\nPengunjung: ${visit.visitor?.name}\nLayanan: ${visit.service?.name}`}
                confirmText={
                    pendingAction === 'verify'
                        ? 'Memverifikasi...'
                        : 'Verifikasi'
                }
                loading={wfProcessing}
                onConfirm={() =>
                    workflow(
                        'verify',
                        'Kunjungan berhasil diverifikasi.',
                        setVerifyOpen,
                    )
                }
            >
                <div className="grid gap-2">
                    <Label
                        htmlFor="remarks-verify"
                        className="text-sm font-semibold text-muted-foreground"
                    >
                        Catatan
                    </Label>
                    <Textarea
                        id="remarks-verify"
                        rows={2}
                        placeholder="Tambahkan catatan (opsional)"
                        value={wfData.remarks}
                        onChange={(e) => setWfData('remarks', e.target.value)}
                        disabled={wfProcessing}
                        className={inputCls}
                    />
                </div>
            </ConfirmationDialog>

            <ConfirmationDialog
                open={checkInOpen}
                onOpenChange={setCheckInOpen}
                title="Check-in Pengunjung?"
                description={`Apakah Anda yakin ingin melakukan check-in untuk pengunjung ini?\n\nPengunjung: ${visit.visitor?.name}\nLayanan: ${visit.service?.name}`}
                confirmText={
                    pendingAction === 'check-in' ? 'Memproses...' : 'Check-in'
                }
                loading={wfProcessing}
                onConfirm={() =>
                    workflow(
                        'check-in',
                        'Pengunjung berhasil melakukan check-in.',
                        setCheckInOpen,
                    )
                }
            >
                <div className="grid gap-2">
                    <Label
                        htmlFor="remarks-check-in"
                        className="text-sm font-semibold text-muted-foreground"
                    >
                        Catatan
                    </Label>
                    <Textarea
                        id="remarks-check-in"
                        rows={2}
                        placeholder="Tambahkan catatan (opsional)"
                        value={wfData.remarks}
                        onChange={(e) => setWfData('remarks', e.target.value)}
                        disabled={wfProcessing}
                        className={inputCls}
                    />
                </div>
            </ConfirmationDialog>

            <ConfirmationDialog
                open={waitingOpen}
                onOpenChange={setWaitingOpen}
                title="Masukkan ke Antrean?"
                description={`Apakah Anda yakin ingin memasukkan pengunjung ini ke antrean?\n\nPengunjung: ${visit.visitor?.name}\nLayanan: ${visit.service?.name}`}
                confirmText={
                    pendingAction === 'waiting'
                        ? 'Memproses...'
                        : 'Masukkan ke Antrean'
                }
                loading={wfProcessing}
                onConfirm={() =>
                    workflow(
                        'waiting',
                        'Pengunjung berhasil dimasukkan ke antrean.',
                        setWaitingOpen,
                    )
                }
            >
                <div className="grid gap-2">
                    <Label
                        htmlFor="remarks-waiting"
                        className="text-sm font-semibold text-muted-foreground"
                    >
                        Catatan
                    </Label>
                    <Textarea
                        id="remarks-waiting"
                        rows={2}
                        placeholder="Tambahkan catatan (opsional)"
                        value={wfData.remarks}
                        onChange={(e) => setWfData('remarks', e.target.value)}
                        disabled={wfProcessing}
                        className={inputCls}
                    />
                </div>
            </ConfirmationDialog>

            <ConfirmationDialog
                open={startOpen}
                onOpenChange={setStartOpen}
                title="Mulai Melayani Pengunjung?"
                description={`Apakah Anda yakin ingin mulai melayani pengunjung ini?\n\nPengunjung: ${visit.visitor?.name}\nLayanan: ${visit.service?.name}`}
                confirmText={
                    pendingAction === 'start-service'
                        ? 'Memproses...'
                        : 'Mulai Melayani'
                }
                loading={wfProcessing}
                onConfirm={() =>
                    workflow(
                        'start-service',
                        'Pelayanan berhasil dimulai.',
                        setStartOpen,
                    )
                }
            >
                <div className="grid gap-2">
                    <Label
                        htmlFor="remarks-start"
                        className="text-sm font-semibold text-muted-foreground"
                    >
                        Catatan
                    </Label>
                    <Textarea
                        id="remarks-start"
                        rows={2}
                        placeholder="Tambahkan catatan (opsional)"
                        value={wfData.remarks}
                        onChange={(e) => setWfData('remarks', e.target.value)}
                        disabled={wfProcessing}
                        className={inputCls}
                    />
                </div>
            </ConfirmationDialog>

            <ConfirmationDialog
                open={completeOpen}
                onOpenChange={setCompleteOpen}
                title="Selesaikan Kunjungan?"
                description={`Apakah Anda yakin ingin menyelesaikan kunjungan ini?\n\nPengunjung: ${visit.visitor?.name}\nLayanan: ${visit.service?.name}`}
                confirmText={
                    pendingAction === 'complete'
                        ? 'Memproses...'
                        : 'Selesaikan Kunjungan'
                }
                variant="default"
                loading={wfProcessing}
                onConfirm={() =>
                    workflow(
                        'complete',
                        'Kunjungan berhasil diselesaikan.',
                        setCompleteOpen,
                    )
                }
            >
                <div className="grid gap-2">
                    <Label
                        htmlFor="remarks-complete"
                        className="text-sm font-semibold text-muted-foreground"
                    >
                        Catatan
                    </Label>
                    <Textarea
                        id="remarks-complete"
                        rows={2}
                        placeholder="Tambahkan catatan (opsional)"
                        value={wfData.remarks}
                        onChange={(e) => setWfData('remarks', e.target.value)}
                        disabled={wfProcessing}
                        className={inputCls}
                    />
                </div>
            </ConfirmationDialog>

            {/* QR Code Feedback Modal */}
            {feedbackQr && (
                <Dialog open={qrModalOpen} onOpenChange={setQrModalOpen}>
                    <DialogContent className="max-h-[calc(100svh-2rem)] max-w-md overflow-y-auto rounded-2xl border-border bg-card p-4 sm:p-6">
                        <DialogHeader className="px-2 text-center sm:px-4 sm:text-center">
                            <DialogTitle className="text-lg font-semibold text-foreground">
                                Berikan Feedback
                            </DialogTitle>
                            <DialogDescription className="mt-1 text-xs leading-relaxed text-muted-foreground">
                                Bagikan QR ini kepada pengunjung setelah
                                kunjungan selesai.
                            </DialogDescription>
                        </DialogHeader>

                        <div className="flex flex-col items-center rounded-xl border border-border bg-muted/50 p-3 sm:p-5">
                            <div
                                className="flex aspect-square w-full max-w-64 items-center justify-center overflow-hidden rounded-xl border border-border bg-white p-3 [&>svg]:block [&>svg]:h-full [&>svg]:w-full"
                                dangerouslySetInnerHTML={{
                                    __html: feedbackQr.svg,
                                }}
                            />

                            <p className="mt-3 max-w-xs text-center text-xs leading-relaxed font-medium text-foreground sm:mt-4">
                                Scan QR untuk memberikan penilaian dan masukan
                                layanan.
                            </p>

                            <div className="mt-4 w-full space-y-1.5 text-left">
                                <label className="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                                    Tautan Alternatif Feedback
                                </label>
                                <Input
                                    readOnly
                                    value={feedbackQr.url}
                                    className="h-11 min-w-0 truncate rounded-xl border-border bg-card text-xs text-muted-foreground"
                                />
                                <div className="grid grid-cols-[1fr_2.75rem] gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={handleCopyUrl}
                                        className="min-h-11 gap-1.5 rounded-xl border-border bg-card text-xs shadow-sm hover:text-primary"
                                    >
                                        {copied ? (
                                            <Check className="h-3.5 w-3.5 text-emerald-600" />
                                        ) : (
                                            <Copy className="h-3.5 w-3.5" />
                                        )}
                                        {copied ? 'Tersalin' : 'Salin Tautan'}
                                    </Button>
                                    <a
                                        href={feedbackQr.url}
                                        target="_blank"
                                        rel="noreferrer"
                                        className="inline-flex size-11 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground shadow-sm transition-colors hover:text-primary"
                                        aria-label="Buka tautan feedback di tab baru"
                                    >
                                        <ExternalLink className="h-4 w-4" />
                                    </a>
                                </div>
                            </div>
                        </div>

                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setQrModalOpen(false)}
                            className="min-h-11 w-full rounded-xl border-border bg-card px-5 text-xs shadow-sm hover:text-primary sm:ml-auto sm:w-auto"
                        >
                            Tutup
                        </Button>
                    </DialogContent>
                </Dialog>
            )}
            <ConfirmationDialog
                open={enqueueOpen}
                onOpenChange={setEnqueueOpen}
                title="Masukkan ke Antrean?"
                description="Anda akan mendapatkan nomor antrean untuk kunjungan ini."
                confirmText={
                    pendingAction === 'enqueue'
                        ? 'Memproses...'
                        : 'Masukkan ke Antrean'
                }
                loading={wfProcessing}
                onConfirm={() =>
                    workflow(
                        'enqueue',
                        'Kunjungan Anda berhasil masuk ke antrean.',
                        setEnqueueOpen,
                    )
                }
            />
        </Layout>
    );
}
