import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Pencil,
    Shield,
    Trash2,
} from 'lucide-react';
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

    const isLeadership = Boolean(service.is_leadership || service.workflow_type === 'leadership_correspondence');
    const primaryTeam = service.active_teams?.[0];

    return (
        <AdminDashboardLayout>
            <Head title={`${service.name} - Detail Layanan`} />

            <div className="space-y-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex items-center gap-3">
                        <Button variant="outline" size="icon" asChild className="h-9 w-9 rounded-xl shadow-sm">
                            <Link href="/services">
                                <ArrowLeft className="h-4 w-4" />
                                <span className="sr-only">Kembali</span>
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-foreground">{service.name}</h1>
                            <p className="font-mono text-xs text-muted-foreground">Kode: {service.code}</p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        {can.update && (
                            <Button variant="outline" asChild className="gap-2 shadow-sm">
                                <Link href={`/services/${service.id}/edit`}>
                                    <Pencil className="h-4 w-4" />
                                    Ubah
                                </Link>
                            </Button>
                        )}
                        {can.delete && (
                            <Button variant="destructive" onClick={() => setDeleteModalOpen(true)} className="gap-2 shadow-sm">
                                <Trash2 className="h-4 w-4" />
                                Hapus
                            </Button>
                        )}
                    </div>
                </div>

                <div className="grid gap-6 md:grid-cols-3">
                    <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-6 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)] md:col-span-1 space-y-4">
                        <h2 className="font-semibold text-foreground text-sm border-b pb-2">Informasi Layanan</h2>

                        <div className="space-y-3 text-xs">
                            <div>
                                <span className="text-muted-foreground block text-[11px]">Status Operasional</span>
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
                                <span className="text-muted-foreground block text-[11px]">Prefix Tiket Antrean</span>
                                <span className="font-mono font-semibold text-foreground mt-0.5 block">
                                    {service.queue_prefix ?? '—'}
                                </span>
                            </div>

                            <div>
                                <span className="text-muted-foreground block text-[11px]">Tipe Alur Kerja</span>
                                <Badge variant="outline" className="mt-1 text-[10px]">
                                    {isLeadership ? 'Leadership Correspondence' : 'General Workflow'}
                                </Badge>
                            </div>

                            <div>
                                <span className="text-muted-foreground block text-[11px]">Durasi Rencana Janji Temu</span>
                                <p className="font-medium text-foreground mt-0.5">
                                    {service.default_duration_minutes
                                        ? `${service.default_duration_minutes} menit`
                                        : 'Standar (30 menit)'}
                                </p>
                            </div>

                            <div>
                                <span className="text-muted-foreground block text-[11px]">Deskripsi</span>
                                <p className="text-muted-foreground mt-0.5">{service.description ?? 'Tidak ada deskripsi.'}</p>
                            </div>
                        </div>
                    </div>

                    <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-6 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)] md:col-span-2 space-y-6">
                        {/* Unit Penanggung Jawab */}
                        <div className="space-y-3">
                            <div className="flex items-center justify-between border-b pb-2">
                                <h2 className="font-semibold text-foreground text-sm">
                                    Unit Penanggung Jawab (Team Governance)
                                </h2>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    asChild
                                    className="h-7 text-xs text-primary px-2"
                                >
                                    <Link href={`/service-ownership?search=${service.code}`}>
                                        Kelola Penanggung Jawab
                                        <ArrowRight className="ml-1 size-3" />
                                    </Link>
                                </Button>
                            </div>

                            {primaryTeam ? (
                                <div className="rounded-xl border bg-white/50 p-4 space-y-3">
                                    <div className="flex items-center justify-between">
                                        <div>
                                            <p className="font-semibold text-foreground text-sm">
                                                [{primaryTeam.code}] {primaryTeam.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground mt-0.5">
                                                Unit kerja utama penanggung jawab operasional layanan.
                                            </p>
                                        </div>
                                        <Badge variant="outline" className="border-emerald-300 bg-emerald-50 text-emerald-800 text-[10px]">
                                            Unit Utama
                                        </Badge>
                                    </div>

                                    <div className="space-y-2 pt-2 border-t">
                                        <span className="text-xs font-semibold text-muted-foreground uppercase tracking-wider block">
                                            Daftar Pegawai yang Ditugaskan ({primaryTeam.active_staff?.length ?? 0})
                                        </span>

                                        {primaryTeam.active_staff && primaryTeam.active_staff.length > 0 ? (
                                            <div className="grid gap-2 sm:grid-cols-2">
                                                {primaryTeam.active_staff.map((st) => (
                                                    <div
                                                        key={st.id}
                                                        className="rounded-lg border bg-white/70 p-2.5 text-xs shadow-2xs"
                                                    >
                                                        <p className="font-medium text-foreground">{st.name}</p>
                                                        <p className="text-[11px] text-muted-foreground truncate">{st.email}</p>
                                                        {st.position && (
                                                            <span className="text-[10px] text-primary block mt-0.5">
                                                                {st.position.name}
                                                            </span>
                                                        )}
                                                    </div>
                                                ))}
                                            </div>
                                        ) : (
                                            <p className="text-xs text-amber-700 italic">
                                                Unit kerja ini belum memiliki anggota aktif.
                                            </p>
                                        )}
                                    </div>
                                </div>
                            ) : (
                                <div className="rounded-xl border border-dashed border-amber-300 bg-amber-50/50 p-6 text-center space-y-3">
                                    <Shield className="mx-auto size-6 text-amber-600" />
                                    <div>
                                        <p className="text-sm font-semibold text-amber-900">
                                            Belum memiliki unit kerja penanggung jawab
                                        </p>
                                        <p className="text-xs text-amber-700 mt-1 max-w-md mx-auto">
                                            Layanan ini tidak dapat ditugaskan ke pegawai sebelum dihubungkan dengan unit kerja penanggung jawab.
                                        </p>
                                    </div>
                                    <Button asChild size="sm" variant="outline" className="h-8 text-xs">
                                        <Link href={`/service-ownership?search=${service.code}`}>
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
