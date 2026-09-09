import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    MessageSquare,
    MoreVertical,
    Star,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { cn } from '@/lib/utils';
import type { Feedback } from '@/types';

type Props = {
    feedback: Feedback;
    can: { delete: boolean };
    layout_variant: 'admin' | 'staff';
};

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
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        }) +
        ' · ' +
        d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) +
        ' WIB'
    );
}

export default function FeedbackShow({ feedback, can, layout_variant }: Props) {
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/feedback/${feedback.id}`, {
            onSuccess: () => toast.success('Feedback dihapus.'),
            onError: () => {
                toast.error('Gagal menghapus feedback.');
                setIsDeleting(false);
            },
        });
    };

    const visit = feedback.visit;

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head
                title={`Feedback - ${feedback.visit?.visitor?.name ?? 'Detail'}`}
            />

            <main className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                {/* Header */}
                <section className="neo-raised rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex flex-wrap items-center gap-3">
                        <Link
                            href="/feedback"
                            aria-label="Kembali ke Feedback"
                            className="neo-raised active:neo-recessed flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-muted-foreground hover:text-primary"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <div className="min-w-0 flex-1">
                            <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                                Feedback
                            </p>
                            <h1 className="truncate text-lg font-semibold text-foreground">
                                {feedback.visit?.visitor?.name ??
                                    'Detail Masukan'}
                            </h1>
                            <p className="truncate text-xs text-muted-foreground">
                                {[
                                    feedback.visit?.visitor?.institution_name,
                                    feedback.visit?.service?.name,
                                ]
                                    .filter(Boolean)
                                    .join(' · ') || '—'}
                            </p>
                        </div>
                        {can.delete && (
                            <div className="flex shrink-0 items-center gap-2">
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Aksi feedback"
                                            className="h-9 w-9 text-muted-foreground hover:bg-primary/10 hover:text-primary"
                                        >
                                            <MoreVertical className="h-4 w-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent
                                        align="end"
                                        className="neo-raised border-border bg-card"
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
                            </div>
                        )}
                    </div>
                </section>

                {/* Summary columns */}
                <div className="grid gap-4 lg:grid-cols-2">
                    {/* Informasi Pengunjung */}
                    <section className="neo-raised rounded-xl border border-border bg-card p-5">
                        <SectionTitle icon={MessageSquare}>
                            Informasi Pengunjung
                        </SectionTitle>
                        {feedback.visit?.visitor ? (
                            <div className="grid gap-4 sm:grid-cols-1">
                                <InfoItem
                                    label="Nama"
                                    primary
                                    value={
                                        <Link
                                            href={`/visitors/${feedback.visit.visitor.id}`}
                                            className="text-primary hover:underline"
                                        >
                                            {feedback.visit.visitor.name}
                                        </Link>
                                    }
                                />
                                <InfoItem
                                    label="Instansi"
                                    value={
                                        feedback.visit.visitor
                                            .institution_name || '—'
                                    }
                                />
                                <InfoItem
                                    label="Nomor Telepon"
                                    value={feedback.visit.visitor.phone || '—'}
                                />
                            </div>
                        ) : (
                            <p className="text-sm text-muted-foreground">—</p>
                        )}
                    </section>

                    {/* Feedback */}
                    <section className="neo-raised rounded-xl border border-border bg-card p-5">
                        <SectionTitle icon={Star}>Feedback</SectionTitle>
                        <div className="grid gap-4 sm:grid-cols-1">
                            <div className="space-y-1">
                                <span className="text-xs font-medium text-muted-foreground">
                                    Rating
                                </span>
                                <div className="flex items-center gap-2">
                                    <span
                                        className="flex gap-0.5"
                                        aria-hidden="true"
                                    >
                                        {Array.from({ length: 5 }, (_, i) => (
                                            <Star
                                                key={i}
                                                className={cn(
                                                    'h-5 w-5',
                                                    i < feedback.rating
                                                        ? 'fill-amber-400 text-amber-400'
                                                        : 'text-muted-foreground/25',
                                                )}
                                            />
                                        ))}
                                    </span>
                                    <span
                                        className="text-sm font-medium text-foreground"
                                        aria-label={`Rating ${feedback.rating} dari 5`}
                                    >
                                        {feedback.rating} dari 5
                                    </span>
                                </div>
                            </div>
                            <InfoItem
                                label="Layanan"
                                value={visit?.service?.name ?? '—'}
                            />
                            <InfoItem
                                label="Kode Layanan"
                                value={visit?.service?.code || '—'}
                            />
                            <InfoItem
                                label="Pegawai"
                                value={visit?.staff?.name ?? '—'}
                            />
                            <InfoItem
                                label="Tanggal Feedback"
                                value={formatDate(feedback.submitted_at)}
                            />
                        </div>
                    </section>
                </div>

                {/* Komentar */}
                <section className="neo-raised rounded-xl border border-border bg-card p-5">
                    <h2 className="mb-4 text-sm font-semibold text-foreground">
                        Komentar
                    </h2>
                    <div className="neo-sunken rounded-xl border border-border bg-card px-4 py-3 break-words whitespace-pre-wrap">
                        {feedback.comment ? (
                            <p className="text-sm leading-relaxed text-foreground">
                                {feedback.comment}
                            </p>
                        ) : (
                            <p className="text-sm text-muted-foreground/60 italic">
                                Tanpa komentar
                            </p>
                        )}
                    </div>
                </section>

                {/* Konteks Kunjungan */}
                {visit && (
                    <section className="neo-raised rounded-xl border border-border bg-card p-5">
                        <h2 className="mb-4 text-sm font-semibold text-foreground">
                            Konteks Kunjungan
                        </h2>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <InfoItem
                                label="Tanggal Kunjungan"
                                value={formatDate(visit.created_at)}
                            />
                            <InfoItem
                                label="Kunjungan"
                                value={
                                    <Link
                                        href={`/visits/${visit.id}`}
                                        className="text-primary hover:underline"
                                    >
                                        Lihat Detail Kunjungan
                                    </Link>
                                }
                            />
                        </div>
                    </section>
                )}
            </main>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Feedback?"
                description={`Feedback dari "${feedback.visit?.visitor?.name}" akan dihapus.`}
                confirmText={isDeleting ? 'Menghapus...' : 'Hapus Feedback'}
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
