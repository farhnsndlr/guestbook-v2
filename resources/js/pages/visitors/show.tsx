import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Calendar,
    CheckCircle2,
    Clock,
    Hash,
    Mail,
    Pencil,
    Phone,
    Trash2,
    Users,
    XCircle,
    Star,
    MapPin,
    User,
    ArrowRight
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, Visitor, Appointment, Visit, Feedback } from '@/types';
import { appointmentStatusLabel, appointmentStatusVariant } from '@/lib/appointment-status';
import { visitStatusLabel, visitStatusVariant } from '@/lib/visit-status';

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

export default function VisitorShow({ visitor, appointments, visits, feedback, can }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Pengunjung',
            href: '/visitors',
        },
        {
            title: visitor.name,
            href: `/visitors/${visitor.id}`,
        },
    ];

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
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${visitor.name} - Detail Pengunjung`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex items-center gap-4">
                        <Button variant="outline" size="icon" asChild>
                            <Link href="/visitors">
                                <ArrowLeft className="h-4 w-4" />
                                <span className="sr-only">Kembali</span>
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight">
                                {visitor.name}
                            </h1>
                            <p className="text-sm text-muted-foreground">
                                {visitor.identification_type
                                    ? `${visitor.identification_type}: ${visitor.identification_number}`
                                    : 'Tanpa identitas'}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        {can.update && (
                            <Button variant="outline" asChild className="gap-2">
                                <Link href={`/visitors/${visitor.id}/edit`}>
                                    <Pencil className="h-4 w-4" />
                                    Ubah
                                </Link>
                            </Button>
                        )}
                        {can.delete && (
                            <Button
                                variant="destructive"
                                onClick={() => setDeleteModalOpen(true)}
                                className="gap-2"
                            >
                                <Trash2 className="h-4 w-4" />
                                Hapus
                            </Button>
                        )}
                    </div>
                </div>

                {/* Details Grid */}
                <div className="grid gap-6 md:grid-cols-3">
                    <Card className="md:col-span-2">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg font-semibold">
                                <Users className="h-5 w-5 text-primary" />
                                Profil Pengunjung
                            </CardTitle>
                            <CardDescription>
                                Data identitas dan kontak pengunjung.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Nama
                                    </span>
                                    <p className="text-base font-semibold text-foreground">
                                        {visitor.name}
                                    </p>
                                </div>

                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Status
                                    </span>
                                    <div>
                                        {visitor.is_active ? (
                                            <Badge
                                                variant="default"
                                                className="gap-1 bg-emerald-600 text-white"
                                            >
                                                <CheckCircle2 className="h-3 w-3" />
                                                Aktif
                                            </Badge>
                                        ) : (
                                            <Badge
                                                variant="secondary"
                                                className="gap-1 text-muted-foreground"
                                            >
                                                <XCircle className="h-3 w-3" />
                                                Tidak Aktif
                                            </Badge>
                                        )}
                                    </div>
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2 border-t pt-4">
                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground flex items-center gap-1">
                                        <Phone className="h-3 w-3" /> Telepon
                                    </span>
                                    <p className="text-sm text-foreground">
                                        {visitor.phone}
                                    </p>
                                </div>

                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground flex items-center gap-1">
                                        <Mail className="h-3 w-3" /> Email
                                    </span>
                                    <p className="text-sm text-foreground">
                                        {visitor.email || '—'}
                                    </p>
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2 border-t pt-4">
                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground flex items-center gap-1">
                                        <User className="h-3 w-3" /> Jenis Kelamin
                                    </span>
                                    <p className="text-sm text-foreground">
                                        {visitor.gender === 'L' ? 'Laki-laki' : visitor.gender === 'P' ? 'Perempuan' : 'Tidak tersedia'}
                                    </p>
                                </div>
                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground flex items-center gap-1">
                                        <MapPin className="h-3 w-3" /> Alamat
                                    </span>
                                    <p className="text-sm text-foreground">
                                        {visitor.address || 'Tidak tersedia'}
                                    </p>
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2 border-t pt-4">
                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Tipe Identitas
                                    </span>
                                    <p className="text-sm font-medium text-foreground">
                                        {visitor.identification_type || '—'}
                                    </p>
                                </div>

                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Nomor Identitas
                                    </span>
                                    <p className="font-mono text-sm text-foreground">
                                        {visitor.identification_number || '—'}
                                    </p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Metadata Card */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                Metadata Sistem
                            </CardTitle>
                            <CardDescription>
                                Identitas dan jejak audit
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4 text-sm">
                            <div className="flex items-start gap-3">
                                <Hash className="mt-0.5 h-4 w-4 text-muted-foreground shrink-0" />
                                <div className="space-y-0.5 overflow-hidden">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        UUID
                                    </p>
                                    <p className="font-mono text-xs text-foreground truncate">
                                        {visitor.id}
                                    </p>
                                </div>
                            </div>

                            {visitor.user && (
                                <div className="flex items-start gap-3 border-t pt-3">
                                    <Users className="mt-0.5 h-4 w-4 text-muted-foreground shrink-0" />
                                    <div className="space-y-0.5">
                                        <p className="text-xs font-medium text-muted-foreground">
                                            Akun Pengguna
                                        </p>
                                        <p className="text-xs text-foreground">
                                            {visitor.user.name} ({visitor.user.email})
                                        </p>
                                    </div>
                                </div>
                            )}

                            <div className="flex items-start gap-3 border-t pt-3">
                                <Calendar className="mt-0.5 h-4 w-4 text-muted-foreground shrink-0" />
                                <div className="space-y-0.5">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        Dibuat
                                    </p>
                                    <p className="text-xs text-foreground">
                                        {new Date(
                                            visitor.created_at,
                                        ).toLocaleString()}
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-start gap-3 border-t pt-3">
                                <Clock className="mt-0.5 h-4 w-4 text-muted-foreground shrink-0" />
                                <div className="space-y-0.5">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        Terakhir Diperbarui
                                    </p>
                                    <p className="text-xs text-foreground">
                                        {new Date(
                                            visitor.updated_at,
                                        ).toLocaleString()}
                                    </p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                    <Card className="xl:col-span-1">
                        <CardHeader>
                            <CardTitle className="text-lg font-semibold">Riwayat Janji Temu</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {appointments.length === 0 ? (
                                <div className="flex flex-col items-center justify-center p-6 text-center">
                                    <p className="font-medium">Belum Ada Riwayat Janji Temu</p>
                                    <p className="text-sm text-muted-foreground">Pengunjung ini belum memiliki riwayat janji temu.</p>
                                </div>
                            ) : (
                                <div className="space-y-4">
                                    {appointments.map((appointment) => (
                                        <div key={appointment.id} className="flex flex-col gap-2 rounded-lg border p-3">
                                            <div className="flex items-center justify-between">
                                                <Badge variant={appointmentStatusVariant(appointment.status)}>
                                                    {appointmentStatusLabel(appointment.status)}
                                                </Badge>
                                                <span className="text-xs text-muted-foreground">
                                                    {new Date(appointment.scheduled_at).toLocaleDateString()}
                                                </span>
                                            </div>
                                            <div>
                                                <p className="font-medium text-sm">{appointment.service?.name}</p>
                                                <p className="text-xs text-muted-foreground">{appointment.staff?.name}</p>
                                            </div>
                                            <Button variant="ghost" size="sm" asChild className="mt-2 w-full text-xs">
                                                <Link href={`/appointments/${appointment.id}`}>Lihat Detail</Link>
                                            </Button>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="xl:col-span-1">
                        <CardHeader>
                            <CardTitle className="text-lg font-semibold">Riwayat Kunjungan</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {visits.length === 0 ? (
                                <div className="flex flex-col items-center justify-center p-6 text-center">
                                    <p className="font-medium">Belum Ada Riwayat Kunjungan</p>
                                    <p className="text-sm text-muted-foreground">Pengunjung ini belum memiliki riwayat kunjungan.</p>
                                </div>
                            ) : (
                                <div className="space-y-4">
                                    {visits.map((visit) => (
                                        <div key={visit.id} className="flex flex-col gap-2 rounded-lg border p-3">
                                            <div className="flex items-center justify-between">
                                                <Badge variant={visitStatusVariant(visit.visit_status)}>
                                                    {visitStatusLabel(visit.visit_status)}
                                                </Badge>
                                                <span className="text-xs text-muted-foreground">
                                                    {new Date(visit.created_at).toLocaleDateString()}
                                                </span>
                                            </div>
                                            <div>
                                                <p className="font-medium text-sm">{visit.service?.name}</p>
                                                <p className="text-xs text-muted-foreground">{visit.staff?.name}</p>
                                            </div>
                                            <Button variant="ghost" size="sm" asChild className="mt-2 w-full text-xs">
                                                <Link href={`/visits/${visit.id}`}>Lihat Detail</Link>
                                            </Button>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="xl:col-span-1 md:col-span-2 xl:col-start-3">
                        <CardHeader>
                            <CardTitle className="text-lg font-semibold">Feedback</CardTitle>
                        </CardHeader>
                        <CardContent>
                            {feedback.length === 0 ? (
                                <div className="flex flex-col items-center justify-center p-6 text-center">
                                    <p className="font-medium">Belum Ada Feedback</p>
                                    <p className="text-sm text-muted-foreground">Pengunjung ini belum memberikan feedback.</p>
                                </div>
                            ) : (
                                <div className="space-y-4">
                                    {feedback.map((item) => (
                                        <div key={item.id} className="flex flex-col gap-2 rounded-lg border p-3">
                                            <div className="flex items-center justify-between">
                                                <div className="flex gap-0.5">
                                                    {Array.from({ length: 5 }).map((_, i) => (
                                                        <Star
                                                            key={i}
                                                            className={`h-4 w-4 ${
                                                                i < item.rating
                                                                    ? 'fill-yellow-400 text-yellow-400'
                                                                    : 'fill-muted text-muted-foreground'
                                                            }`}
                                                        />
                                                    ))}
                                                    <span className="ml-1 text-xs text-muted-foreground">({item.rating})</span>
                                                </div>
                                                <span className="text-xs text-muted-foreground">
                                                    {new Date(item.submitted_at).toLocaleDateString()}
                                                </span>
                                            </div>
                                            <p className="text-sm line-clamp-3">
                                                {item.comment || <span className="text-muted-foreground italic">Tanpa komentar</span>}
                                            </p>
                                            <div className="text-xs text-muted-foreground border-t pt-2 mt-1">
                                                {item.visit?.service?.name} • {item.visit?.staff?.name}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Pengunjung"
                description={`Apakah Anda yakin ingin menghapus "${visitor.name}"? Data akan dihapus secara lunak (soft-delete).`}
                confirmText="Hapus"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AppLayout>
    );
}
