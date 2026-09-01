import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Calendar,
    CheckCircle2,
    Clock,
    Hash,
    Layers,
    Pencil,
    Shield,
    Trash2,
    UserCheck,
    Users,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Button } from '@/components/ui/button';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { Position, Service, Staff } from '@/types';

type StaffWithPosition = Staff & {
    position?: Position | null;
};

type ServiceWithStaff = Service & {
    staff?: StaffWithPosition[];
};

type Props = {
    service: ServiceWithStaff;
    can: {
        update: boolean;
        delete: boolean;
    };
};

export default function ServiceShow({ service, can }: Props) {
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/services/${service.id}`, {
            onSuccess: () => {
                toast.success('Layanan berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus layanan.');
                setIsDeleting(false);
            },
        });
    };

    const formatDate = (dateString?: string | null) => {
        if (!dateString) {
            return '—';
        }

        return new Date(dateString).toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    };

    const assignedStaff = service.staff || [];

    return (
        <AdminDashboardLayout variant="admin">
            <Head title={`${service.name} - Detail Layanan`} />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                {/* Header */}
                <section className="rounded-2xl border border-border bg-card p-5 sm:p-6 neo-raised">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-3.5 min-w-0 flex-1">
                            <Link
                                href="/services"
                                aria-label="Kembali ke Manajemen Layanan"
                                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground neo-raised active:neo-recessed hover:text-primary transition-colors"
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                            <div className="min-w-0 flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="break-words text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                        {service.name}
                                    </h1>
                                    {service.is_active ? (
                                        <span className="inline-flex items-center gap-1 rounded-full border border-border bg-card px-2.5 py-0.5 text-xs font-semibold text-emerald-700 neo-sunken">
                                            <CheckCircle2 className="h-3 w-3 text-emerald-500" />
                                            Aktif
                                        </span>
                                    ) : (
                                        <span className="inline-flex items-center gap-1 rounded-full border border-border bg-card px-2.5 py-0.5 text-xs font-semibold text-muted-foreground neo-sunken">
                                            <XCircle className="h-3 w-3" />
                                            Nonaktif
                                        </span>
                                    )}
                                </div>
                                <p className="mt-0.5 font-mono text-xs text-muted-foreground sm:text-sm">
                                    Kode: {service.code}
                                </p>
                            </div>
                        </div>

                        <div className="flex items-center gap-2">
                            {can.update && (
                                <Link
                                    href={`/services/${service.id}/edit`}
                                    className="inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-primary px-4 text-xs font-semibold text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90 transition-colors"
                                >
                                    <Pencil className="h-4 w-4" />
                                    Ubah Data
                                </Link>
                            )}
                            {can.delete && (
                                <Button
                                    variant="outline"
                                    onClick={() => setDeleteModalOpen(true)}
                                    className="h-10 rounded-xl border border-destructive/30 bg-destructive/5 px-4 text-xs font-semibold text-destructive neo-raised active:neo-recessed hover:bg-destructive hover:text-destructive-foreground transition-colors"
                                >
                                    <Trash2 className="h-4 w-4" />
                                    Hapus
                                </Button>
                            )}
                        </div>
                    </div>
                </section>

                <div className="grid gap-5 lg:grid-cols-3">
                    {/* Left 2 Cols: Service Information & Staff */}
                    <div className="flex flex-col gap-5 lg:col-span-2">
                        {/* Service Information */}
                        <section className="rounded-2xl border border-border bg-card p-5 sm:p-6 neo-raised">
                            <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                                <Layers className="h-4 w-4 text-primary" />
                                Informasi Layanan
                            </h2>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="rounded-xl border border-border bg-card p-4 neo-sunken">
                                    <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                        Kode Layanan
                                    </p>
                                    <p className="mt-1 font-mono text-base font-bold text-primary">
                                        {service.code}
                                    </p>
                                </div>

                                <div className="rounded-xl border border-border bg-card p-4 neo-sunken">
                                    <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                        Status Layanan
                                    </p>
                                    <p className="mt-1 text-sm font-semibold text-foreground flex items-center gap-1.5">
                                        {service.is_active ? (
                                            <>
                                                <CheckCircle2 className="h-4 w-4 text-emerald-600" />
                                                Tersedia untuk Pengunjung
                                            </>
                                        ) : (
                                            <>
                                                <XCircle className="h-4 w-4 text-muted-foreground" />
                                                Dinonaktifkan
                                            </>
                                        )}
                                    </p>
                                </div>

                                <div className="sm:col-span-2 rounded-xl border border-border bg-card p-4 neo-sunken">
                                    <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                        Nama Layanan
                                    </p>
                                    <p className="mt-1 text-base font-semibold text-foreground">
                                        {service.name}
                                    </p>
                                </div>

                                <div className="sm:col-span-2 rounded-xl border border-border bg-card p-4 neo-sunken">
                                    <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                        Deskripsi Layanan
                                    </p>
                                    <p className="mt-1 text-sm text-foreground/90 whitespace-pre-wrap">
                                        {service.description || 'Tidak ada deskripsi tambahan untuk layanan ini.'}
                                    </p>
                                </div>
                            </div>
                        </section>

                        {/* Pegawai yang Menangani Layanan */}
                        <section className="rounded-2xl border border-border bg-card p-5 sm:p-6 neo-raised">
                            <div className="mb-4 flex items-center justify-between gap-3">
                                <div>
                                    <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                        <Users className="h-4 w-4 text-primary" />
                                        Pegawai yang Menangani ({assignedStaff.length})
                                    </h2>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        Daftar pegawai yang memiliki kompetensi / tanggung jawab menangani jenis layanan ini.
                                    </p>
                                </div>
                            </div>

                            {assignedStaff.length === 0 ? (
                                <div className="rounded-xl border border-border bg-card p-6 text-center neo-sunken">
                                    <Users className="mx-auto h-8 w-8 text-muted-foreground/60" />
                                    <p className="mt-2 text-sm font-medium text-foreground">
                                        Belum Ada Pegawai Ditugaskan
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Pegawai dapat dihubungkan ke layanan ini melalui menu Master Pegawai.
                                    </p>
                                    <Link
                                        href="/staff"
                                        className="mt-3.5 inline-flex items-center gap-1.5 text-xs font-semibold text-primary hover:underline"
                                    >
                                        Buka Master Pegawai &rarr;
                                    </Link>
                                </div>
                            ) : (
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {assignedStaff.map((staffMember) => (
                                        <div
                                            key={staffMember.id}
                                            className="flex items-start justify-between gap-3 rounded-xl border border-border bg-card p-3.5 neo-sunken"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <Link
                                                    href={`/staff/${staffMember.id}`}
                                                    className="font-semibold text-sm text-foreground hover:text-primary hover:underline transition-colors block truncate"
                                                >
                                                    {staffMember.name}
                                                </Link>
                                                <p className="text-xs text-muted-foreground truncate mt-0.5">
                                                    {staffMember.position?.name ?? '—'}
                                                </p>
                                                {staffMember.email && (
                                                    <p className="text-[11px] font-mono text-muted-foreground/80 truncate mt-0.5">
                                                        {staffMember.email}
                                                    </p>
                                                )}
                                            </div>
                                            <Link
                                                href={`/staff/${staffMember.id}`}
                                                className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-muted-foreground neo-raised active:neo-recessed hover:text-primary transition-colors"
                                                title="Lihat Pegawai"
                                            >
                                                <UserCheck className="h-4 w-4" />
                                            </Link>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </section>
                    </div>

                    {/* Right Col: Metadata */}
                    <div className="flex flex-col gap-5">
                        <section className="rounded-2xl border border-border bg-card p-5 sm:p-6 neo-raised">
                            <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                                <Shield className="h-4 w-4 text-primary" />
                                Metadata Sistem
                            </h2>

                            <div className="space-y-3.5">
                                <div className="rounded-xl border border-border bg-card p-3.5 neo-sunken">
                                    <p className="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                        <Hash className="h-3.5 w-3.5 text-primary" />
                                        ID Layanan
                                    </p>
                                    <p className="mt-1 font-mono text-xs text-foreground break-all">
                                        {service.id}
                                    </p>
                                </div>

                                <div className="rounded-xl border border-border bg-card p-3.5 neo-sunken">
                                    <p className="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                        <Calendar className="h-3.5 w-3.5 text-primary" />
                                        Dibuat Pada
                                    </p>
                                    <p className="mt-1 text-xs font-medium text-foreground">
                                        {formatDate(service.created_at)}
                                    </p>
                                </div>

                                <div className="rounded-xl border border-border bg-card p-3.5 neo-sunken">
                                    <p className="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                        <Clock className="h-3.5 w-3.5 text-primary" />
                                        Terakhir Diperbarui
                                    </p>
                                    <p className="mt-1 text-xs font-medium text-foreground">
                                        {formatDate(service.updated_at)}
                                    </p>
                                </div>
                            </div>
                        </section>
                    </div>
                </div>
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Layanan?"
                description={`Apakah Anda yakin ingin menghapus layanan "${service.name}" (${service.code})? Data layanan ini akan dinonaktifkan/dihapus dari daftar master.`}
                confirmText="Hapus Layanan"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
