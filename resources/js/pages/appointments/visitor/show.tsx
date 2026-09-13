import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    CalendarDays,
    CheckCircle2,
    Clock3,
    Download,
    FileText,
    History,
    MessageSquareText,
    Pencil,
    Star,
    UserRound,
} from 'lucide-react';
import { useState } from 'react';
import { AssignmentLetterPreview } from '@/components/assignment-letter-preview';
import VisitorConfirmModal from '@/components/visitor-confirm-modal';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import type { Appointment } from '@/types';

type VisitorAppointment = Omit<Appointment, 'feedback_token' | 'logs'> & {
    has_feedback?: boolean;
    timeline?: Array<{ status: string; created_at: string }>;
};

type Props = {
    appointment: VisitorAppointment;
    transitions: { can_cancel: boolean; can_complete: boolean };
    can: { update: boolean; cancel: boolean };
};

const statusLabel: Record<string, string> = {
    Pending: 'Menunggu Verifikasi',
    Approved: 'Disetujui',
    'In Progress': 'Sedang Berlangsung',
    Completed: 'Selesai',
    Rejected: 'Ditolak',
    Rescheduled: 'Dijadwalkan Ulang',
    Cancelled: 'Dibatalkan',
    'No Show': 'Tidak Hadir',
};

const statusTone: Record<string, string> = {
    Pending: 'bg-amber-100 text-amber-800',
    Approved: 'bg-emerald-100 text-emerald-800',
    'In Progress': 'bg-blue-100 text-blue-800',
    Completed: 'bg-emerald-100 text-emerald-800',
    Rejected: 'bg-red-100 text-red-800',
    Cancelled: 'bg-slate-200 text-slate-700',
    Rescheduled: 'bg-violet-100 text-violet-800',
    'No Show': 'bg-red-100 text-red-800',
};

const formatDateTime = (value?: string | null) => {
    if (!value) {
        return '—';
    }

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return `${date.toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' })}, ${date.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })} WIB`;
};

const formatFileSize = (bytes: number) =>
    bytes < 1024 * 1024
        ? `${Math.max(1, bytes / 1024).toFixed(1)} KB`
        : `${(bytes / 1024 / 1024).toFixed(1)} MB`;

function Section({
    title,
    icon,
    children,
}: {
    title: string;
    icon: React.ReactNode;
    children: React.ReactNode;
}) {
    return (
        <section className="neo-subtle rounded-2xl bg-card p-4 sm:p-6">
            <h2 className="mb-4 flex items-center gap-2 text-base font-bold text-foreground">
                <span className="text-primary">{icon}</span>
                {title}
            </h2>
            {children}
        </section>
    );
}

function Field({ label, value }: { label: string; value?: React.ReactNode }) {
    return (
        <div className="min-w-0">
            <p className="text-xs font-medium text-muted-foreground">{label}</p>
            <div className="mt-1 text-sm font-medium break-words whitespace-pre-wrap text-foreground">
                {value || '—'}
            </div>
        </div>
    );
}

export default function VisitorAppointmentShow({
    appointment,
    transitions,
    can,
}: Props) {
    const [cancelOpen, setCancelOpen] = useState(false);
    const [completeOpen, setCompleteOpen] = useState(false);
    const cancelForm = useForm({});
    const completeForm = useForm({});
    const status = appointment.status;
    const resultAvailable = Boolean(
        appointment.meeting_result || appointment.result_recorded_at,
    );
    const followUpStatus = appointment.follow_up_status ?? 'Tidak Ada';
    const followUpRequired = followUpStatus !== 'Tidak Ada';
    const timeline = [
        { label: 'Diajukan', at: appointment.created_at, done: true },
        ...(appointment.timeline ?? []).map((item) => ({
            label: statusLabel[item.status] ?? item.status,
            at: item.created_at,
            done: true,
        })),
        {
            label: 'Pertemuan dimulai',
            at: appointment.started_at,
            done: Boolean(appointment.started_at),
        },
        {
            label: 'Pertemuan selesai',
            at: appointment.completed_at,
            done: Boolean(appointment.completed_at),
        },
        ...(followUpRequired
            ? [
                  {
                      label:
                          followUpStatus === 'Selesai'
                              ? 'Tindak lanjut selesai'
                              : 'Tindak lanjut diproses',
                      at: appointment.result_recorded_at,
                      done: Boolean(appointment.result_recorded_at),
                  },
              ]
            : []),
    ];

    return (
        <VisitorDashboardLayout>
            <Head title="Detail Janji Temu" />
            <VisitorConfirmModal
                open={cancelOpen}
                onClose={() => !cancelForm.processing && setCancelOpen(false)}
                title="Batalkan Janji Temu?"
                description="Janji temu yang dibatalkan tidak dapat diproses kembali."
                confirmLabel="Ya, Batalkan"
                processing={cancelForm.processing}
                onConfirm={() =>
                    cancelForm.post(`/appointments/${appointment.id}/cancel`, {
                        onSuccess: () => setCancelOpen(false),
                    })
                }
                icon={<AlertCircle className="h-9 w-9" />}
                iconClassName="text-destructive"
                confirmClassName="bg-destructive text-destructive-foreground"
            />
            <VisitorConfirmModal
                open={completeOpen}
                onClose={() =>
                    !completeForm.processing && setCompleteOpen(false)
                }
                title="Selesaikan Pertemuan?"
                description="Pastikan pertemuan telah selesai."
                confirmLabel="Ya, Selesaikan"
                processing={completeForm.processing}
                onConfirm={() =>
                    completeForm.post(
                        `/appointments/${appointment.id}/complete`,
                        { onSuccess: () => setCompleteOpen(false) },
                    )
                }
                icon={<CheckCircle2 className="h-9 w-9" />}
            />

            <main className="mx-auto w-full max-w-7xl min-w-0 space-y-4 p-3 sm:space-y-6 sm:p-6 lg:p-8">
                <header className="neo-subtle rounded-2xl bg-card p-4 sm:p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                        <div className="flex min-w-0 gap-3">
                            <Link
                                href="/appointments"
                                aria-label="Kembali ke Janji Temu Saya"
                                className="neo-raised flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <ArrowLeft className="h-5 w-5" />
                            </Link>
                            <div className="min-w-0">
                                <p className="text-xs font-semibold text-muted-foreground">
                                    {appointment.service?.code ??
                                        `Janji ${appointment.id.slice(0, 8)}`}
                                </p>
                                <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                    Detail Janji Temu
                                </h1>
                                <p className="mt-1 text-base font-semibold break-words text-primary">
                                    {appointment.service?.name ??
                                        'Layanan tidak tersedia'}
                                </p>
                                <p className="mt-2 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                                    <CalendarDays className="h-4 w-4" />
                                    {formatDateTime(appointment.scheduled_at)}
                                </p>
                            </div>
                        </div>
                        <span
                            className={`neo-raised inline-flex w-fit max-w-full items-center rounded-full px-3 py-2 text-xs font-bold ${statusTone[status] ?? 'bg-muted text-foreground'}`}
                        >
                            {statusLabel[status] ?? status}
                        </span>
                    </div>
                </header>

                <div className="grid min-w-0 gap-4 sm:gap-6 lg:grid-cols-[minmax(0,1.85fr)_minmax(280px,1fr)]">
                    <div className="min-w-0 space-y-4 sm:space-y-6">
                        <Section
                            title="Informasi Pertemuan"
                            icon={<CalendarDays className="h-5 w-5" />}
                        >
                            <div className="neo-recessed grid gap-5 rounded-xl p-4 sm:grid-cols-2">
                                <Field
                                    label="Layanan"
                                    value={appointment.service?.name}
                                />
                                <Field
                                    label="Pegawai yang dituju"
                                    value={appointment.staff?.name}
                                />
                                <Field
                                    label="Jadwal pertemuan"
                                    value={formatDateTime(
                                        appointment.scheduled_at,
                                    )}
                                />
                                <Field
                                    label="Tanggal pengajuan"
                                    value={formatDateTime(
                                        appointment.created_at,
                                    )}
                                />
                                <Field
                                    label="Waktu mulai aktual"
                                    value={formatDateTime(
                                        appointment.started_at,
                                    )}
                                />
                                <Field
                                    label="Waktu selesai"
                                    value={formatDateTime(
                                        appointment.completed_at,
                                    )}
                                />
                                <div className="sm:col-span-2">
                                    <Field
                                        label="Tujuan / keperluan"
                                        value={appointment.purpose}
                                    />
                                </div>
                                {appointment.description && (
                                    <div className="sm:col-span-2">
                                        <Field
                                            label="Keterangan"
                                            value={appointment.description}
                                        />
                                    </div>
                                )}
                            </div>
                            {appointment.schedule_changed &&
                                appointment.original_scheduled_at && (
                                    <div className="neo-sunken mt-4 rounded-xl bg-amber-50/70 p-4 text-sm text-amber-900">
                                        <History className="mr-2 inline h-4 w-4" />
                                        Jadwal sebelumnya:{' '}
                                        {formatDateTime(
                                            appointment.original_scheduled_at,
                                        )}
                                    </div>
                                )}
                            {status === 'Rejected' &&
                                appointment.rejection_reason && (
                                    <div className="neo-sunken mt-4 rounded-xl border border-red-200/60 bg-red-50/60 p-4">
                                        <p className="font-semibold text-red-800">
                                            Alasan penolakan
                                        </p>
                                        <p className="mt-1 text-sm whitespace-pre-wrap text-red-700">
                                            {appointment.rejection_reason}
                                        </p>
                                    </div>
                                )}
                        </Section>

                        <Section
                            title="Hasil Pelayanan"
                            icon={<MessageSquareText className="h-5 w-5" />}
                        >
                            {resultAvailable &&
                            !['Rejected', 'Cancelled'].includes(status) ? (
                                <div className="neo-recessed space-y-4 rounded-xl p-4">
                                    <Field
                                        label="Hasil pertemuan / jawaban Pegawai"
                                        value={appointment.meeting_result}
                                    />
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <Field
                                            label="Dicatat oleh"
                                            value={
                                                appointment.result_recorder
                                                    ?.name
                                            }
                                        />
                                        <Field
                                            label="Waktu pencatatan"
                                            value={formatDateTime(
                                                appointment.result_recorded_at,
                                            )}
                                        />
                                    </div>
                                </div>
                            ) : (
                                <div className="neo-recessed rounded-xl p-4">
                                    <p className="font-semibold text-foreground">
                                        Hasil pelayanan belum tersedia.
                                    </p>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        Informasi akan tampil setelah pertemuan
                                        selesai diproses oleh Pegawai.
                                    </p>
                                </div>
                            )}
                        </Section>

                        <Section
                            title="Tindak Lanjut"
                            icon={<History className="h-5 w-5" />}
                        >
                            <div className="neo-recessed rounded-xl p-4">
                                <span
                                    className={`inline-flex rounded-full px-3 py-1.5 text-xs font-bold ${followUpRequired ? 'bg-blue-100 text-blue-800' : 'bg-emerald-100 text-emerald-800'}`}
                                >
                                    {followUpRequired
                                        ? 'Perlu tindak lanjut'
                                        : 'Tidak perlu tindak lanjut'}
                                </span>
                                <h3 className="mt-3 font-bold text-foreground">
                                    {followUpStatus === 'Dalam Proses'
                                        ? 'Tindak Lanjut Sedang Diproses'
                                        : followUpStatus === 'Selesai'
                                          ? 'Tindak Lanjut Selesai'
                                          : followUpRequired
                                            ? 'Perlu Tindak Lanjut'
                                            : 'Tidak Ada Tindak Lanjut'}
                                </h3>
                                <p className="mt-2 text-sm whitespace-pre-wrap text-muted-foreground">
                                    {appointment.follow_up ||
                                        (followUpRequired
                                            ? 'Instruksi lanjutan belum tersedia.'
                                            : 'Permohonan telah selesai diproses dan tidak memerlukan tindakan tambahan.')}
                                </p>
                            </div>
                        </Section>

                        <Section
                            title="Surat Tugas atau Dokumen"
                            icon={<FileText className="h-5 w-5" />}
                        >
                            {appointment.assignment_letter ? (
                                <div className="neo-recessed flex min-w-0 flex-col gap-3 rounded-xl p-4 sm:flex-row sm:items-center sm:justify-between">
                                    <div className="min-w-0">
                                        <p className="truncate font-semibold text-foreground">
                                            {
                                                appointment.assignment_letter
                                                    .file_name
                                            }
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            PDF ·{' '}
                                            {formatFileSize(
                                                appointment.assignment_letter
                                                    .file_size,
                                            )}
                                        </p>
                                    </div>
                                    <div className="flex flex-col gap-2 sm:flex-row">
                                        <AssignmentLetterPreview
                                            previewUrl={`/appointments/${appointment.id}/letter/preview`}
                                            downloadUrl={`/appointments/${appointment.id}/letter`}
                                            triggerClassName="min-h-11"
                                        />
                                        <a
                                            href={`/appointments/${appointment.id}/letter`}
                                            className="neo-raised inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 text-sm font-semibold text-primary"
                                        >
                                            <Download className="h-4 w-4" />
                                            Unduh
                                        </a>
                                    </div>
                                </div>
                            ) : (
                                <div className="neo-recessed rounded-xl p-4 text-sm text-muted-foreground">
                                    Belum ada surat tugas atau dokumen.
                                </div>
                            )}
                        </Section>
                    </div>

                    <aside className="min-w-0 space-y-4 sm:space-y-6">
                        <Section
                            title="Pegawai yang Dituju"
                            icon={<UserRound className="h-5 w-5" />}
                        >
                            <div className="neo-recessed rounded-xl p-4">
                                <p className="font-bold break-words text-foreground">
                                    {appointment.staff?.name ??
                                        'Belum ditentukan'}
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {appointment.service?.name ?? '—'}
                                </p>
                            </div>
                        </Section>
                        <Section
                            title="Ringkasan Status"
                            icon={<CheckCircle2 className="h-5 w-5" />}
                        >
                            <div className="neo-recessed space-y-3 rounded-xl p-4">
                                <Field
                                    label="Status janji temu"
                                    value={statusLabel[status] ?? status}
                                />
                                <Field
                                    label="Jadwal"
                                    value={formatDateTime(
                                        appointment.scheduled_at,
                                    )}
                                />
                                <Field
                                    label="Status tindak lanjut"
                                    value={followUpStatus}
                                />
                            </div>
                        </Section>
                        <Section
                            title="Perjalanan Janji Temu"
                            icon={<Clock3 className="h-5 w-5" />}
                        >
                            <ol className="space-y-3">
                                {timeline.map((item, index) => (
                                    <li
                                        key={`${item.label}-${index}`}
                                        className="flex gap-3"
                                    >
                                        <span
                                            className={`mt-1 h-3 w-3 shrink-0 rounded-full ${item.done ? 'neo-raised bg-primary' : 'neo-recessed bg-muted'}`}
                                        />
                                        <div>
                                            <p
                                                className={`text-sm font-semibold ${item.done ? 'text-foreground' : 'text-muted-foreground'}`}
                                            >
                                                {item.label}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {item.done
                                                    ? formatDateTime(item.at)
                                                    : 'Belum terjadi'}
                                            </p>
                                        </div>
                                    </li>
                                ))}
                            </ol>
                        </Section>
                        <Section
                            title="Butuh Bantuan?"
                            icon={<MessageSquareText className="h-5 w-5" />}
                        >
                            <p className="text-sm text-muted-foreground">
                                Hubungi petugas Front Office bila jadwal atau
                                informasi layanan perlu dikonfirmasi.
                            </p>
                        </Section>

                        {(can.update ||
                            (can.cancel && transitions.can_cancel) ||
                            transitions.can_complete) && (
                            <div className="neo-subtle flex flex-col gap-3 rounded-2xl bg-card p-4">
                                {can.update && (
                                    <Link
                                        href={`/appointments/${appointment.id}/edit`}
                                        className="neo-raised inline-flex min-h-11 items-center justify-center gap-2 rounded-xl px-4 text-sm font-semibold"
                                    >
                                        <Pencil className="h-4 w-4" />
                                        Ubah Janji Temu
                                    </Link>
                                )}
                                {can.cancel && transitions.can_cancel && (
                                    <button
                                        type="button"
                                        onClick={() => setCancelOpen(true)}
                                        className="neo-raised min-h-11 rounded-xl px-4 text-sm font-semibold text-destructive"
                                    >
                                        Batalkan Janji Temu
                                    </button>
                                )}
                                {transitions.can_complete && (
                                    <button
                                        type="button"
                                        onClick={() => setCompleteOpen(true)}
                                        className="neo-raised min-h-11 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground"
                                    >
                                        Selesaikan Pertemuan
                                    </button>
                                )}
                            </div>
                        )}
                        {status === 'Completed' &&
                            !appointment.has_feedback && (
                                <Link
                                    href="/feedback"
                                    className="neo-raised flex min-h-11 items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 text-sm font-bold text-white"
                                >
                                    <Star className="h-4 w-4" />
                                    Berikan Feedback
                                </Link>
                            )}
                    </aside>
                </div>
            </main>
        </VisitorDashboardLayout>
    );
}
