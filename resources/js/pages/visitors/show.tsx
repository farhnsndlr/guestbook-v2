import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    CalendarDays,
    CheckCircle2,
    ClipboardCheck,
    MapPin,
    MessageSquare,
    Pencil,
    Phone,
    Star,
    Trash2,
    XCircle,
    MoreVertical,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { ServiceResultSection } from '@/components/service-result-section';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { appointmentStatusConfig } from '@/lib/appointment-status';
import { cn } from '@/lib/utils';
import { visitStatusConfig } from '@/lib/visit-status';
import type { Appointment, Feedback, Visitor, Visit } from '@/types';

type Props = {
    visitor: Visitor;
    appointments: Appointment[];
    visits: Visit[];
    feedback: Feedback[];
    can: {
        update: boolean;
        delete: boolean;
        viewIdentity: boolean;
    };
};

function StatusDot({ variant }: { variant: string }) {
    const dotColors: Record<string, string> = {
        default: 'bg-blue-500',
        destructive: 'bg-red-500',
        secondary: 'bg-gray-400',
        warning: 'bg-amber-500',
        success: 'bg-green-500',
        info: 'bg-blue-500',
    };

    return (
        <span
            className={cn(
                'mr-1.5 inline-block h-1.5 w-1.5 shrink-0 rounded-full',
                dotColors[variant] ?? 'bg-gray-400',
            )}
        />
    );
}

function StatusBadge({
    status,
    type = 'appointment',
}: {
    status: string;
    type?: 'appointment' | 'visit';
}) {
    const config =
        type === 'appointment'
            ? appointmentStatusConfig(status)
            : visitStatusConfig(status);

    return (
        <span className="inline-flex items-center rounded-full border border-border bg-card px-2 py-0.5 text-xs font-medium">
            <StatusDot variant={config.variant} />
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

function formatDate(iso: string | null | undefined): string {
    if (!iso) {
return '—';
}

    return new Date(iso).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function EmptyHistory({
    icon: Icon,
    title,
    description,
}: {
    icon: React.ComponentType<{ className?: string }>;
    title: string;
    description: string;
}) {
    return (
        <div className="neo-sunken flex flex-col items-center justify-center rounded-xl border border-border bg-card px-6 py-8 text-center">
            <div className="neo-raised mb-3 flex h-11 w-11 items-center justify-center rounded-full border border-border bg-card text-muted-foreground/50">
                <Icon className="h-5 w-5" />
            </div>
            <h3 className="text-sm font-semibold text-foreground">{title}</h3>
            <p className="mt-1 text-xs text-muted-foreground">{description}</p>
        </div>
    );
}

export default function VisitorShow({
    visitor,
    appointments,
    visits,
    feedback,
    can,
}: Props) {
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/visitors/${visitor.id}`, {
            onSuccess: () => {
                toast.success('Pengunjung berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus pengunjung.');
                setIsDeleting(false);
            },
        });
    };

    const genderLabel =
        visitor.gender === 'L'
            ? 'Laki-laki'
            : visitor.gender === 'P'
              ? 'Perempuan'
              : '—';

    return (
        <AdminDashboardLayout>
            <Head title={visitor.name} />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header */}
                <section className="neo-subtle rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex min-w-0 flex-1 items-center gap-3">
                            <Link
                                href="/visitors"
                                aria-label="Kembali ke Pengunjung"
                                className="neo-raised active:neo-recessed flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-muted-foreground hover:text-primary"
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                            <div className="min-w-0 flex-1">
                                <h1 className="text-lg font-semibold break-words text-foreground">
                                    {visitor.name}
                                </h1>
                                <p className="text-xs break-words text-muted-foreground">
                                    {[visitor.institution_name, visitor.phone]
                                        .filter(Boolean)
                                        .join(' · ') || '—'}
                                </p>
                            </div>
                        </div>

                        <div className="flex shrink-0 items-center gap-2">
                            {can.update && (
                                <Link
                                    href={`/visitors/${visitor.id}/edit`}
                                    className="neo-raised active:neo-recessed inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-primary px-3 text-xs font-medium text-primary-foreground hover:bg-primary/90"
                                >
                                    <Pencil className="h-3.5 w-3.5" />
                                    Ubah
                                </Link>
                            )}
                            {can.delete && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Aksi pengunjung"
                                            className="h-9 w-9 text-muted-foreground hover:bg-primary/10 hover:text-primary"
                                        >
                                            <MoreVertical className="h-4 w-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        className="neo-subtle border-border bg-card"
                                    >
                                        <DropdownMenuItem
                                            onClick={() =>
                                                setDeleteModalOpen(true)
                                            }
                                            className="flex cursor-pointer items-center gap-2 text-sm text-destructive hover:bg-destructive/10 focus:bg-destructive/10"
                                        >
                                            <Trash2 className="h-4 w-4" />
                                            Hapus
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                        </div>
                    </div>
                </section>

                {/* Informasi Pengunjung */}
                <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                    <div className="mb-4 flex items-center justify-between">
                        <h2 className="text-sm font-semibold text-foreground">
                            Informasi Pengunjung
                        </h2>
                        {visitor.is_active ? (
                            <span className="inline-flex items-center gap-1 rounded-full border border-border bg-card px-2 py-0.5 text-xs font-medium text-emerald-600">
                                <CheckCircle2 className="h-3 w-3" />
                                Aktif
                            </span>
                        ) : (
                            <span className="inline-flex items-center gap-1 rounded-full border border-border bg-card px-2 py-0.5 text-xs font-medium text-muted-foreground">
                                <XCircle className="h-3 w-3" />
                                Tidak Aktif
                            </span>
                        )}
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <InfoItem label="Nama" value={visitor.name} primary />
                        <InfoItem label="Jenis Kelamin" value={genderLabel} />
                        <InfoItem label="Nomor Telepon" value={visitor.phone} />
                        <InfoItem
                            label="Instansi"
                            value={visitor.institution_name}
                        />
                        <InfoItem label="Alamat" value={visitor.address} />
                    </div>
                </section>

                {/* Identitas */}
                {can.viewIdentity && (
                    <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                        <h2 className="mb-4 text-sm font-semibold text-foreground">
                            Identitas
                        </h2>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <InfoItem
                                label="Jenis Identitas"
                                value={visitor.identification_type}
                            />
                            <InfoItem
                                label="Nomor Identitas"
                                value={visitor.identification_number}
                            />
                        </div>
                    </section>
                )}

                {/* Riwayat Janji Temu */}
                <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                    <h2 className="mb-4 text-sm font-semibold text-foreground">
                        Riwayat Janji Temu
                    </h2>
                    {appointments.length === 0 ? (
                        <EmptyHistory
                            icon={CalendarDays}
                            title="Belum Ada Janji Temu"
                            description="Pengunjung ini belum memiliki riwayat janji temu."
                        />
                    ) : (
                        <div className="space-y-2">
                            {appointments.map((apt) => (
                                <div
                                    key={apt.id}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-card px-3 py-2.5"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium text-foreground">
                                            {apt.service?.name ?? '-'}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {apt.staff?.name ?? '—'} ·{' '}
                                            {formatDate(apt.scheduled_at)}
                                        </p>
                                    </div>
                                    <StatusBadge
                                        status={apt.status}
                                        type="appointment"
                                    />
                                    {apt.status === 'Completed' && (
                                        <div className="w-full pt-2">
                                            <ServiceResultSection record={apt} canRecord={false} url="" />
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                {/* Riwayat Kunjungan */}
                <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                    <h2 className="mb-4 text-sm font-semibold text-foreground">
                        Riwayat Kunjungan
                    </h2>
                    {visits.length === 0 ? (
                        <EmptyHistory
                            icon={ClipboardCheck}
                            title="Belum Ada Kunjungan"
                            description="Pengunjung ini belum memiliki riwayat kunjungan."
                        />
                    ) : (
                        <div className="space-y-2">
                            {visits.map((visit) => (
                                <div
                                    key={visit.id}
                                    className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-border bg-card px-3 py-2.5"
                                >
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium text-foreground">
                                            {visit.service?.name ?? '-'}
                                        </p>
                                        <p className="truncate text-xs text-muted-foreground">
                                            {visit.staff?.name ?? '—'} ·{' '}
                                            {formatDate(visit.created_at)}
                                        </p>
                                    </div>
                                    <StatusBadge
                                        status={visit.visit_status}
                                        type="visit"
                                    />
                                    {visit.visit_status === 'Completed' && (
                                        <div className="w-full pt-2">
                                            <ServiceResultSection record={visit} canRecord={false} url="" />
                                        </div>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </section>

                {/* Feedback */}
                <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                    <h2 className="mb-4 text-sm font-semibold text-foreground">
                        Feedback
                    </h2>
                    {feedback.length === 0 ? (
                        <EmptyHistory
                            icon={MessageSquare}
                            title="Belum Ada Feedback"
                            description="Pengunjung ini belum memberikan feedback."
                        />
                    ) : (
                        <div className="space-y-2">
                            {feedback.map((fb) => (
                                <div
                                    key={fb.id}
                                    className="rounded-lg border border-border bg-card px-3 py-2.5"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <div
                                            className="flex items-center gap-1 text-amber-400"
                                            aria-label={`Rating ${fb.rating} dari 5`}
                                        >
                                            <span
                                                className="flex gap-0.5"
                                                aria-hidden="true"
                                            >
                                                {Array.from(
                                                    { length: 5 },
                                                    (_, i) => (
                                                        <Star
                                                            key={i}
                                                            className={cn(
                                                                'h-3.5 w-3.5',
                                                                i < fb.rating
                                                                    ? 'fill-current'
                                                                    : 'text-muted-foreground/20',
                                                            )}
                                                        />
                                                    ),
                                                )}
                                            </span>
                                            <span className="ml-1 text-xs text-muted-foreground">
                                                ({fb.rating})
                                            </span>
                                        </div>
                                        <span className="shrink-0 text-xs text-muted-foreground">
                                            {formatDate(fb.submitted_at)}
                                        </span>
                                    </div>
                                    <p className="mt-1.5 text-xs leading-relaxed text-muted-foreground">
                                        {fb.comment ? (
                                            fb.comment
                                        ) : (
                                            <span className="text-muted-foreground/60 italic">
                                                Tanpa komentar
                                            </span>
                                        )}
                                    </p>
                                    {fb.visit?.service?.name && (
                                        <p className="mt-1 text-xs text-muted-foreground/70">
                                            {fb.visit.service.name}
                                        </p>
                                    )}
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Pengunjung"
                description={`Apakah Anda yakin ingin menghapus "${visitor.name}"?`}
                confirmText="Hapus"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
