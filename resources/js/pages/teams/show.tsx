import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { Team } from '@/types';

type Props = {
    team: Team;
    can: { update: boolean; delete: boolean };
};

export default function TeamShow({ team, can }: Props) {
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/teams/${team.id}`, {
            onSuccess: () => {
                toast.success('Tim berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus tim.');
                setIsDeleting(false);
            },
        });
    };

    return (
        <AdminDashboardLayout>
            <Head title={`${team.name} - Detail Tim`} />

            <div className="space-y-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex items-center gap-3">
                        <Button variant="outline" size="icon" asChild className="h-9 w-9 rounded-xl shadow-sm">
                            <Link href="/teams">
                                <ArrowLeft className="h-4 w-4" />
                                <span className="sr-only">Kembali</span>
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-foreground">{team.name}</h1>
                            <p className="font-mono text-xs text-muted-foreground">Kode: {team.code}</p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        {can.update && (
                            <Button variant="outline" asChild className="gap-2 shadow-sm">
                                <Link href={`/teams/${team.id}/edit`}>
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
                        <h2 className="font-semibold text-foreground text-sm border-b pb-2">Informasi Tim</h2>

                        <div className="space-y-3 text-xs">
                            <div>
                                <span className="text-muted-foreground block text-[11px]">Status</span>
                                <Badge
                                    variant="outline"
                                    className={`mt-1 text-[10px] ${
                                        team.is_active
                                            ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                            : 'border-rose-300 bg-rose-50 text-rose-800'
                                    }`}
                                >
                                    {team.is_active ? 'Aktif' : 'Non-aktif'}
                                </Badge>
                            </div>

                            <div>
                                <span className="text-muted-foreground block text-[11px]">Ketua Tim</span>
                                <p className="font-medium text-foreground mt-0.5">{team.leader?.name ?? 'Belum ditentukan'}</p>
                            </div>

                            <div>
                                <span className="text-muted-foreground block text-[11px]">Deskripsi</span>
                                <p className="text-muted-foreground mt-0.5">{team.description ?? 'Tidak ada deskripsi.'}</p>
                            </div>
                        </div>
                    </div>

                    <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-6 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)] md:col-span-2 space-y-6">
                        {/* Memberships */}
                        <div className="space-y-3">
                            <h2 className="font-semibold text-foreground text-sm flex items-center justify-between border-b pb-2">
                                <span>Anggota Tim ({team.memberships?.length ?? 0})</span>
                            </h2>

                            {team.memberships && team.memberships.length > 0 ? (
                                <div className="space-y-2">
                                    {team.memberships.map((m) => (
                                        <div key={m.id} className="flex items-center justify-between p-3 rounded-xl bg-white/50 border text-xs">
                                            <div>
                                                <p className="font-medium text-foreground">{m.staff?.name}</p>
                                                {m.is_leader && (
                                                    <span className="text-[10px] text-primary font-semibold">Ketua Tim</span>
                                                )}
                                            </div>
                                            <Badge variant="outline" className={m.is_active ? 'border-emerald-300 text-emerald-800' : 'text-muted-foreground'}>
                                                {m.is_active ? 'Aktif' : 'Non-aktif'}
                                            </Badge>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-xs text-muted-foreground p-4 text-center bg-white/30 rounded-xl">
                                    Belum ada anggota terdaftar di tim ini.
                                </p>
                            )}
                        </div>

                        {/* Services */}
                        <div className="space-y-3">
                            <h2 className="font-semibold text-foreground text-sm flex items-center justify-between border-b pb-2">
                                <span>Layanan Ditangani ({team.services?.length ?? 0})</span>
                            </h2>

                            {team.services && team.services.length > 0 ? (
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {team.services.map((s) => (
                                        <div key={s.id} className="p-3 rounded-xl bg-white/50 border text-xs">
                                            <p className="font-medium text-foreground">{s.name}</p>
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-xs text-muted-foreground p-4 text-center bg-white/30 rounded-xl">
                                    Belum ada layanan yang ditugaskan ke unit kerja ini.
                                </p>
                            )}
                        </div>
                    </div>
                </div>
            </div>

            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Tim Kerja"
                description={`Apakah Anda yakin ingin menghapus tim "${team.name}"?`}
                confirmText="Hapus"
                cancelText="Batal"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
