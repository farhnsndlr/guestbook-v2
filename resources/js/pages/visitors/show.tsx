import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    CheckCircle2,
    MapPin,
    Pencil,
    Phone,
    Star,
    Trash2,
    User,
    Users,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Button } from '@/components/ui/button';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { appointmentStatusConfig } from '@/lib/appointment-status';
import { visitStatusConfig } from '@/lib/visit-status';
import type { Appointment, BreadcrumbItem, Feedback, Visitor, Visit } from '@/types';
import { cn } from '@/lib/utils';

type Props = {
    visitor: Visitor;
    appointments: Appointment[];
    visits: Visit[];
    feedback: Feedback[];
    can: {
        update: boolean;
        delete: boolean;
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
        <span className={cn(
            'mr-1.5 inline-block h-1.5 w-1.5 shrink-0 rounded-full',
            dotColors[variant] ?? 'bg-gray-400',
        )} />
    );
}

function StatusBadge({ status, type = 'appointment' }: { status: string; type?: 'appointment' | 'visit' }) {
    const config = type === 'appointment'
        ? appointmentStatusConfig(status)
        : visitStatusConfig(status);

    return (
        <span className="inline-flex items-center rounded-full border border-white/40 bg-[#f0f2f5] px-2 py-0.5 text-xs font-medium">
            <StatusDot variant={config.variant} />
            <span className={config.textColor}>{config.label}</span>
        </span>
    );
}

function InfoItem({ icon: Icon, label, value }: { icon: React.ComponentType<{ className?: string }>; label: string; value: string | React.ReactNode }) {
    return (
        <div className="space-y-1">
            <span className="flex items-center gap-1 text-xs font-medium uppercase text-[#404751]">
                <Icon className="h-3 w-3" />
                {label}
            </span>
            <p className="text-sm font-medium text-[#0d1c2e]">{value || '—'}</p>
        </div>
    );
}

function formatDate(iso: string | null | undefined): string {
    if (!iso) return '—';
    return new Date(iso).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
}

function formatShortDate(iso: string | null | undefined): string {
    if (!iso) return '—';
    return new Date(iso).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
    });
}

export default function VisitorShow({ visitor, appointments, visits, feedback, can }: Props) {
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

    return (
        <AdminDashboardLayout>
            <Head title={visitor.name} />

            <main className="flex flex-1 flex-col gap-4 p-4">
                {/* Header */}
                <section className="rounded-xl border border-white/40 bg-[#f0f2f5] px-4 py-4 neo-raised">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-3">
                            <Link
                                href="/visitors"
                                className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-white/40 bg-[#f0f2f5] text-[#404751] neo-raised active:neo-recessed hover:text-[#067ac1]"
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                            <div className="min-w-0">
                                <h1 className="truncate text-lg font-semibold text-[#0d1c2e]">{visitor.name}</h1>
                                <p className="truncate text-xs text-[#404751]">
                                    {visitor.identification_type
                                        ? `${visitor.identification_type}: ${visitor.identification_number}`
                                        : 'Tanpa identitas'}
                                </p>
                            </div>
                        </div>

                        <div className="flex items-center gap-2">
                            {can.update && (
                                <Link
                                    href={`/visitors/${visitor.id}/edit`}
                                    className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-[#067ac1] px-3 text-xs font-medium text-white neo-raised active:neo-recessed"
                                >
                                    <Pencil className="h-3.5 w-3.5" />
                                    Ubah
                                </Link>
                            )}
                            {can.delete && (
                                <Button
                                    onClick={() => setDeleteModalOpen(true)}
                                    className="h-9 rounded-lg bg-red-500 px-3 text-xs font-medium text-white neo-raised active:neo-recessed hover:bg-red-600"
                                >
                                    <Trash2 className="mr-1.5 h-3.5 w-3.5" />
                                    Hapus
                                </Button>
                            )}
                        </div>
                    </div>
                </section>

                {/* Profile */}
                <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                    <div className="mb-4 flex items-center justify-between">
                        <h2 className="text-sm font-semibold text-[#0d1c2e]">Profil</h2>
                        {visitor.is_active ? (
                            <span className="inline-flex items-center gap-1 rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700">
                                <CheckCircle2 className="h-3 w-3" />
                                Aktif
                            </span>
                        ) : (
                            <span className="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-[#404751]">
                                <XCircle className="h-3 w-3" />
                                Tidak Aktif
                            </span>
                        )}
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <InfoItem icon={User} label="Nama" value={visitor.name} />
                        <InfoItem icon={Phone} label="Telepon" value={visitor.phone} />
                        <InfoItem
                            icon={User}
                            label="Jenis Kelamin"
                            value={visitor.gender === 'L' ? 'Laki-laki' : visitor.gender === 'P' ? 'Perempuan' : '—'}
                        />
                        <InfoItem icon={Building2} label="Instansi" value={visitor.institution_name || '—'} />
                        <InfoItem icon={MapPin} label="Alamat" value={visitor.address || '—'} />
                    </div>

                    <div className="mt-4 border-t border-white/40 pt-4">
                        <p className="mb-2 text-xs font-medium uppercase tracking-wide text-[#404751]">Identitas</p>
                        <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            <InfoItem icon={Users} label="Tipe Identitas" value={visitor.identification_type || '—'} />
                            <InfoItem icon={Users} label="Nomor Identitas" value={visitor.identification_number || '—'} />
                        </div>
                    </div>
                </section>

                {/* History */}
                <div className="grid gap-4 lg:grid-cols-3">
                    {/* Appointments */}
                    <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-4 neo-raised">
                        <h2 className="mb-3 text-sm font-semibold text-[#0d1c2e]">Janji Temu</h2>
                        {appointments.length === 0 ? (
                            <p className="text-xs text-[#404751]">Belum ada janji temu</p>
                        ) : (
                            <div className="space-y-2">
                                {appointments.map((apt) => (
                                    <div key={apt.id} className="rounded-lg border border-white/40 bg-[#f0f2f5] p-3">
                                        <div className="mb-2 flex items-center justify-between">
                                            <StatusBadge status={apt.status} type="appointment" />
                                            <span className="text-[10px] text-[#404751]">{formatShortDate(apt.scheduled_at)}</span>
                                        </div>
                                        <p className="truncate text-xs font-medium text-[#0d1c2e]">{apt.service?.name}</p>
                                        <p className="truncate text-[10px] text-[#404751]">{apt.staff?.name || '—'}</p>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>

                    {/* Visits */}
                    <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-4 neo-raised">
                        <h2 className="mb-3 text-sm font-semibold text-[#0d1c2e]">Kunjungan</h2>
                        {visits.length === 0 ? (
                            <p className="text-xs text-[#404751]">Belum ada kunjungan</p>
                        ) : (
                            <div className="space-y-2">
                                {visits.map((visit) => (
                                    <div key={visit.id} className="rounded-lg border border-white/40 bg-[#f0f2f5] p-3">
                                        <div className="mb-2 flex items-center justify-between">
                                            <StatusBadge status={visit.visit_status} type="visit" />
                                            <span className="text-[10px] text-[#404751]">{formatShortDate(visit.created_at)}</span>
                                        </div>
                                        <p className="truncate text-xs font-medium text-[#0d1c2e]">{visit.service?.name}</p>
                                        <p className="truncate text-[10px] text-[#404751]">{visit.staff?.name || '—'}</p>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>

                    {/* Feedback */}
                    <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-4 neo-raised">
                        <h2 className="mb-3 text-sm font-semibold text-[#0d1c2e]">Feedback</h2>
                        {feedback.length === 0 ? (
                            <p className="text-xs text-[#404751]">Belum ada feedback</p>
                        ) : (
                            <div className="space-y-2">
                                {feedback.map((fb) => (
                                    <div key={fb.id} className="rounded-lg border border-white/40 bg-[#f0f2f5] p-3">
                                        <div className="mb-1 flex items-center gap-1 text-amber-400">
                                            {Array.from({ length: 5 }, (_, i) => (
                                                <Star
                                                    key={i}
                                                    className={cn(
                                                        'h-2.5 w-2.5',
                                                        i < fb.rating ? 'fill-current' : 'text-[#404751]/20',
                                                    )}
                                                />
                                            ))}
                                            <span className="ml-1 text-[10px] text-[#404751]">({fb.rating})</span>
                                        </div>
                                        <p className="line-clamp-2 text-[10px] text-[#404751]">
                                            {fb.comment || 'Tanpa komentar'}
                                        </p>
                                        <p className="mt-1 text-[10px] text-[#404751]">{formatShortDate(fb.submitted_at)}</p>
                                    </div>
                                ))}
                            </div>
                        )}
                    </section>
                </div>
            </main>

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
