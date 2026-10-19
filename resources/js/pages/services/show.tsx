import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Pencil, Shield, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { Service } from '@/types';

type Props = {
    service: Service;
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

    const isLeadership = Boolean(
        service.is_leadership ||
        service.workflow_type === 'leadership_correspondence',
    );
    const primaryTeam = service.active_teams?.[0];

    return (
        <AdminDashboardLayout>
            <Head title={`${service.name} - Detail Layanan`} />

            <div className="mx-auto flex w-full max-w-7xl min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 lg:p-8">
                <header className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                        <div className="flex items-center gap-3">
                            <Button
                                variant="outline"
                                size="icon"
                                asChild
                                className="h-9 w-9 shrink-0 rounded-xl shadow-sm"
                            >
                                <Link href="/services">
                                    <ArrowLeft className="h-4 w-4" />
                                    <span className="sr-only">Kembali</span>
                                </Link>
                            </Button>
                            <div>
                                <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                    {service.name}
                                </h1>
                                <p className="font-mono text-xs text-muted-foreground">
                                    Kode: {service.code}
                                </p>
                            </div>
                        </div>

                        <div className="flex w-full items-center gap-2 sm:w-auto">
                            {can.update && (
                                <Button
                                    variant="outline"
                                    asChild
                                    className="flex-1 gap-2 shadow-sm sm:flex-none"
                                >
                                    <Link href={`/services/${service.id}/edit`}>
                                        <Pencil className="h-4 w-4" />
                                        Ubah
                                    </Link>
                                </Button>
                            )}
                            {can.delete && (
                                <Button
                                    variant="destructive"
                                    onClick={() => setDeleteModalOpen(true)}
                                    className="flex-1 gap-2 shadow-sm sm:flex-none"
                                >
                                    <Trash2 className="h-4 w-4" />
                                    Hapus
                                </Button>
                            )}
                        </div>
                    </div>
                </header>

                <div className="grid gap-6 md:grid-cols-3">
                    <div className="space-y-4 rounded-2xl border border-white/60 bg-[#f0f2f5] p-6 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)] md:col-span-1">
                        <h2 className="border-b pb-2 text-sm font-semibold text-foreground">
                            Informasi Layanan
                        </h2>

                        <div className="space-y-3 text-xs">
                            <div>
                                <span className="block text-[11px] text-muted-foreground">
                                    Status Operasional
                                </span>
                                <Badge
                                    variant="outline"
                                    className={`mt-1 text-[10px] ${
                                        service.is_active
                                            ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                            : 'border-rose-300 bg-rose-50 text-rose-800'
                                    }`}
                                >
                                    {service.is_active ? 'Aktif' : 'Non-aktif'}
                                </Badge>
                            </div>

                            <div>
                                <span className="block text-[11px] text-muted-foreground">
                                    Prefix Tiket Antrean
                                </span>
                                <span className="mt-0.5 block font-mono font-semibold text-foreground">
                                    {service.queue_prefix ?? '—'}
                                </span>
                            </div>

                            <div>
                                <span className="block text-[11px] text-muted-foreground">
                                    Tipe Alur Kerja
                                </span>
                                <Badge
                                    variant="outline"
                                    className="mt-1 text-[10px]"
                                >
                                    {isLeadership
                                        ? 'Leadership Correspondence'
                                        : 'General Workflow'}
                                </Badge>
                            </div>

                            <div>
                                <span className="block text-[11px] text-muted-foreground">
                                    Durasi Rencana Janji Temu
                                </span>
                                <p className="mt-0.5 font-medium text-foreground">
                                    {service.default_duration_minutes
                                        ? `${service.default_duration_minutes} menit`
                                        : 'Standar (30 menit)'}
                                </p>
                            </div>

                            <div>
                                <span className="block text-[11px] text-muted-foreground">
                                    Deskripsi
                                </span>
                                <p className="mt-0.5 text-muted-foreground">
                                    {service.description ??
                                        'Tidak ada deskripsi.'}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="space-y-6 rounded-2xl border border-white/60 bg-[#f0f2f5] p-6 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)] md:col-span-2">
                        {/* Unit Penanggung Jawab */}
                        <div className="space-y-3">
                            <div className="flex items-center justify-between border-b pb-2">
                                <h2 className="text-sm font-semibold text-foreground">
                                    Unit Penanggung Jawab (Team Governance)
                                </h2>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    asChild
                                    className="h-7 px-2 text-xs text-primary"
                                >
                                    <Link
                                        href={`/service-ownership?search=${service.code}`}
                                    >
                                        Kelola Penanggung Jawab
                                        <ArrowRight className="ml-1 size-3" />
                                    </Link>
                                </Button>
                            </div>

                            {primaryTeam ? (
                                <div className="space-y-3 rounded-xl border bg-white/50 p-4">
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <p className="text-sm font-semibold text-foreground">
                                                [{primaryTeam.code}]{' '}
                                                {primaryTeam.name}
                                            </p>
                                            <p className="mt-0.5 text-xs text-muted-foreground">
                                                Unit kerja utama penanggung
                                                jawab operasional layanan.
                                            </p>
                                        </div>
                                        <Badge
                                            variant="outline"
                                            className="border-emerald-300 bg-emerald-50 text-[10px] text-emerald-800"
                                        >
                                            Unit Utama
                                        </Badge>
                                    </div>

                                    <div className="space-y-2 border-t pt-2">
                                        <span className="block text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                            Daftar Pegawai yang Ditugaskan (
                                            {primaryTeam.active_staff?.length ??
                                                0}
                                            )
                                        </span>

                                        {primaryTeam.active_staff &&
                                        primaryTeam.active_staff.length > 0 ? (
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                {primaryTeam.active_staff.map(
                                                    (st) => (
                                                        <div
                                                            key={st.id}
                                                            className="rounded-lg border bg-white/70 p-2.5 text-xs shadow-2xs"
                                                        >
                                                            <p className="font-medium text-foreground">
                                                                {st.name}
                                                            </p>
                                                            <p className="truncate text-[11px] text-muted-foreground">
                                                                {st.email}
                                                            </p>
                                                            {st.position && (
                                                                <span className="mt-0.5 block text-[10px] text-primary">
                                                                    {
                                                                        st
                                                                            .position
                                                                            .name
                                                                    }
                                                                </span>
                                                            )}
                                                        </div>
                                                    ),
                                                )}
                                            </div>
                                        ) : (
                                            <p className="text-xs text-amber-700 italic">
                                                Unit kerja ini belum memiliki
                                                anggota aktif.
                                            </p>
                                        )}
                                    </div>
                                </div>
                            ) : (
                                <div className="space-y-3 rounded-xl border border-dashed border-amber-300 bg-amber-50/50 p-6 text-center">
                                    <Shield className="mx-auto size-6 text-amber-600" />
                                    <div>
                                        <p className="text-sm font-semibold text-amber-900">
                                            Belum memiliki unit kerja penanggung
                                            jawab
                                        </p>
                                        <p className="mx-auto mt-1 max-w-md text-xs text-amber-700">
                                            Layanan ini tidak dapat ditugaskan
                                            ke pegawai sebelum dihubungkan
                                            dengan unit kerja penanggung jawab.
                                        </p>
                                    </div>
                                    <Button
                                        asChild
                                        size="sm"
                                        variant="outline"
                                        className="h-8 text-xs"
                                    >
                                        <Link
                                            href={`/service-ownership?search=${service.code}`}
                                        >
                                            Konfigurasi Penanggung Jawab
                                        </Link>
                                    </Button>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </div>

            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Layanan"
                description={`Apakah Anda yakin ingin menghapus layanan "${service.name}"?`}
                confirmText="Hapus"
                cancelText="Batal"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
