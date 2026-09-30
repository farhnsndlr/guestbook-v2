import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Pencil, Trash2, Users, XCircle } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, Team } from '@/types';

type Props = {
    team: Team;
    can: { update: boolean; delete: boolean };
};

export default function TeamShow({ team, can }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Tim Kerja', href: '/teams' },
        { title: team.name, href: `/teams/${team.id}` },
    ];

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
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${team.name} - Detail Tim`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex items-center gap-4">
                        <Button variant="outline" size="icon" asChild>
                            <Link href="/teams">
                                <ArrowLeft className="h-4 w-4" />
                                <span className="sr-only">Kembali</span>
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight">{team.name}</h1>
                            <p className="font-mono text-sm text-muted-foreground">Kode: {team.code}</p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        {can.update && (
                            <Button variant="outline" asChild className="gap-2">
                                <Link href={`/teams/${team.id}/edit`}>
                                    <Pencil className="h-4 w-4" />
                                    Ubah
                                </Link>
                            </Button>
                        )}
                        {can.delete && (
                            <Button variant="destructive" onClick={() => setDeleteModalOpen(true)} className="gap-2">
                                <Trash2 className="h-4 w-4" />
                                Hapus
                            </Button>
                        )}
                    </div>
                </div>

                <div className="grid gap-6 md:grid-cols-3">
                    <Card className="md:col-span-2">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg font-semibold">
                                <Users className="h-5 w-5 text-primary" />
                                Profil Tim
                            </CardTitle>
                            <CardDescription>Detail operasional tim kerja.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <span className="text-xs font-medium text-muted-foreground uppercase">Kode Tim</span>
                                    <p className="font-mono text-base font-semibold text-foreground">{team.code}</p>
                                </div>

                                <div className="space-y-1">
                                    <span className="text-xs font-medium text-muted-foreground uppercase">Status Operasional</span>
                                    <div>
                                        {team.is_active ? (
                                            <Badge variant="default" className="gap-1 bg-emerald-600 text-white">
                                                <CheckCircle2 className="h-3 w-3" />
                                                Aktif
                                            </Badge>
                                        ) : (
                                            <Badge variant="secondary" className="gap-1 text-muted-foreground">
                                                <XCircle className="h-3 w-3" />
                                                Tidak Aktif
                                            </Badge>
                                        )}
                                    </div>
                                </div>
                            </div>

                            <div className="space-y-1 border-t pt-4">
                                <span className="text-xs font-medium text-muted-foreground uppercase">Ketua Tim</span>
                                <p className="text-base font-medium text-foreground">{team.leader?.name ?? 'Belum ditentukan'}</p>
                            </div>

                            <div className="space-y-1 border-t pt-4">
                                <span className="text-xs font-medium text-muted-foreground uppercase">Deskripsi</span>
                                <p className="text-sm leading-relaxed text-muted-foreground">{team.description || 'Tidak ada deskripsi untuk tim ini.'}</p>
                            </div>

                            <div className="space-y-2 border-t pt-4">
                                <span className="text-xs font-medium text-muted-foreground uppercase">Anggota Pegawai</span>
                                {team.memberships && team.memberships.length > 0 ? (
                                    <div className="divide-y rounded-md border text-sm">
                                        {team.memberships.map((membership) => (
                                            <div key={membership.id} className="flex items-center justify-between p-3">
                                                <span>{membership.staff.name}</span>
                                                <div className="flex items-center gap-2">
                                                    {membership.is_leader && <Badge>Ketua</Badge>}
                                                    <Badge variant={membership.is_active ? 'default' : 'secondary'}>{membership.is_active ? 'Aktif' : 'Nonaktif'}</Badge>
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="text-sm text-muted-foreground">Belum ada anggota terdaftar.</p>
                                )}
                            </div>

                            <div className="space-y-2 border-t pt-4">
                                <span className="text-xs font-medium text-muted-foreground uppercase">Layanan</span>
                                {team.services && team.services.length > 0 ? (
                                    <div className="divide-y rounded-md border text-sm">
                                        {team.services.map((service) => (
                                            <div key={service.id} className="flex items-center justify-between p-3">
                                                <span>{service.name}</span>
                                                <Badge variant={service.is_active ? 'default' : 'secondary'}>{service.is_active ? 'Aktif' : 'Nonaktif'}</Badge>
                                            </div>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="text-sm text-muted-foreground">Belum ada layanan terhubung.</p>
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">Metadata Sistem</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <div>
                                <p className="text-xs text-muted-foreground uppercase">ID Tim</p>
                                <p className="truncate font-mono text-xs text-foreground">{team.id}</p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground uppercase">Dibuat</p>
                                <p className="text-xs text-foreground">{team.created_at ? new Date(team.created_at).toLocaleString() : '-'}</p>
                            </div>
                            <div>
                                <p className="text-xs text-muted-foreground uppercase">Terakhir Diperbarui</p>
                                <p className="text-xs text-foreground">{team.updated_at ? new Date(team.updated_at).toLocaleString() : '-'}</p>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>

            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Tim"
                description={`Apakah Anda yakin ingin menghapus "${team.name}" (${team.code})? Data akan dihapus secara lunak (soft-delete).`}
                confirmText="Hapus"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AppLayout>
    );
}
