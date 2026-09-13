import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Briefcase,
    Calendar,
    CheckCircle2,
    Clock,
    Hash,
    Pencil,
    Shield,
    Trash2,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Button } from '@/components/ui/button';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { Position } from '@/types';

type Props = {
    position: Position;
    can: {
        update: boolean;
        delete: boolean;
    };
};

export default function PositionShow({ position, can }: Props) {
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/positions/${position.id}`, {
            onSuccess: () => {
                toast.success('Jabatan berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus jabatan.');
                setIsDeleting(false);
            },
        });
    };

    return (
        <AdminDashboardLayout variant="admin">
            <Head title={`Detail Jabatan - ${position.name}`} />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                {/* Header */}
                <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-3">
                            <Link
                                href="/positions"
                                className="neo-raised active:neo-recessed inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground transition-colors hover:text-primary"
                            >
                                <ArrowLeft className="h-4 w-4" />
                                <span className="sr-only">
                                    Kembali ke daftar jabatan
                                </span>
                            </Link>
                            <div>
                                <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                    {position.name}
                                </h1>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    Detail master data jabatan pegawai
                                </p>
                            </div>
                        </div>

                        <div className="flex items-center gap-2">
                            {can.update && (
                                <Link
                                    href={`/positions/${position.id}/edit`}
                                    className="neo-raised active:neo-recessed inline-flex h-11 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary/90"
                                >
                                    <Pencil className="h-4 w-4" />
                                    Ubah Jabatan
                                </Link>
                            )}
                            {can.delete && (
                                <button
                                    type="button"
                                    onClick={() => setDeleteModalOpen(true)}
                                    className="inline-flex h-11 items-center justify-center gap-2 rounded-xl border border-destructive/20 bg-destructive/10 px-4 text-sm font-medium text-destructive transition-colors hover:bg-destructive/20"
                                >
                                    <Trash2 className="h-4 w-4" />
                                    Hapus
                                </button>
                            )}
                        </div>
                    </div>
                </section>

                {/* Details Grid */}
                <div className="grid gap-5 lg:grid-cols-3">
                    <section className="neo-raised space-y-5 rounded-2xl border border-border bg-card p-5 sm:p-6 lg:col-span-2">
                        <h2 className="flex items-center gap-2 border-b border-border/50 pb-3 text-sm font-semibold text-foreground">
                            <Briefcase className="h-4 w-4 text-primary" />
                            Informasi Detail Jabatan
                        </h2>

                        <div className="neo-sunken rounded-xl border border-border bg-card p-4">
                            <p className="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                                Nama Jabatan
                            </p>
                            <p className="mt-1 text-base font-semibold text-foreground">
                                {position.name}
                            </p>
                        </div>

                        <div className="neo-sunken rounded-xl border border-border bg-card p-4">
                            <p className="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                                Status Operasional
                            </p>
                            <div className="mt-1">
                                {position.is_active ? (
                                    <span className="neo-raised inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold text-emerald-700">
                                        <CheckCircle2 className="h-3.5 w-3.5 text-emerald-500" />
                                        Aktif (Dapat Ditugaskan)
                                    </span>
                                ) : (
                                    <span className="neo-raised inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold text-muted-foreground">
                                        <XCircle className="h-3.5 w-3.5" />
                                        Nonaktif
                                    </span>
                                )}
                            </div>
                        </div>

                        <div className="neo-sunken rounded-xl border border-border bg-card p-4">
                            <p className="text-[11px] font-semibold tracking-wider text-muted-foreground uppercase">
                                Deskripsi &amp; Cakupan Tugas
                            </p>
                            <p className="mt-1 text-sm leading-relaxed text-muted-foreground">
                                {position.description ||
                                    'Tidak ada deskripsi tambahan untuk jabatan ini.'}
                            </p>
                        </div>
                    </section>

                    {/* Metadata Card */}
                    <section className="neo-raised space-y-4 rounded-2xl border border-border bg-card p-5 sm:p-6">
                        <h2 className="flex items-center gap-2 border-b border-border/50 pb-3 text-sm font-semibold text-foreground">
                            <Shield className="h-4 w-4 text-primary" />
                            Informasi Sistem
                        </h2>

                        <div className="flex items-start gap-3">
                            <Hash className="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground" />
                            <div className="min-w-0 flex-1 space-y-0.5">
                                <p className="text-xs font-medium text-muted-foreground">
                                    ID Unik (UUID)
                                </p>
                                <p className="truncate font-mono text-xs text-foreground">
                                    {position.id}
                                </p>
                            </div>
                        </div>

                        <div className="flex items-start gap-3 border-t border-border/50 pt-3">
                            <Calendar className="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground" />
                            <div className="min-w-0 flex-1 space-y-0.5">
                                <p className="text-xs font-medium text-muted-foreground">
                                    Tanggal Dibuat
                                </p>
                                <p className="text-xs text-foreground">
                                    {new Date(
                                        position.created_at,
                                    ).toLocaleString('id-ID', {
                                        dateStyle: 'medium',
                                        timeStyle: 'short',
                                    })}
                                </p>
                            </div>
                        </div>

                        <div className="flex items-start gap-3 border-t border-border/50 pt-3">
                            <Clock className="mt-0.5 h-4 w-4 shrink-0 text-muted-foreground" />
                            <div className="min-w-0 flex-1 space-y-0.5">
                                <p className="text-xs font-medium text-muted-foreground">
                                    Terakhir Diperbarui
                                </p>
                                <p className="text-xs text-foreground">
                                    {new Date(
                                        position.updated_at,
                                    ).toLocaleString('id-ID', {
                                        dateStyle: 'medium',
                                        timeStyle: 'short',
                                    })}
                                </p>
                            </div>
                        </div>
                    </section>
                </div>
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Jabatan?"
                description={`Apakah Anda yakin ingin menghapus jabatan "${position.name}"? Data jabatan ini akan dinonaktifkan/dihapus dari daftar.`}
                confirmText="Hapus Jabatan"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
