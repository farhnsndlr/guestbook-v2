import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Briefcase,
    Building2,
    Calendar,
    CheckCircle2,
    ClipboardList,
    Clock,
    Hash,
    Mail,
    Pencil,
    Phone,
    Plus,
    Trash2,
    Users,
    X,
    XCircle,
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, Service, Staff } from '@/types';

type Props = {
    staff: Staff;
    availableServices: Service[];
    can: {
        update: boolean;
        delete: boolean;
    };
};

export default function StaffShow({ staff, availableServices, can }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Pegawai',
            href: '/staff',
        },
        {
            title: staff.name,
            href: `/staff/${staff.id}`,
        },
    ];

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const assignedServiceIds = new Set(staff.services?.map((s) => s.id) ?? []);
    const unassignedServices = availableServices.filter(
        (s) => !assignedServiceIds.has(s.id),
    );

    const assignForm = useForm({ service_id: '' });

    const handleAssignService = (e: React.FormEvent) => {
        e.preventDefault();
        assignForm.post(`/staff/${staff.id}/services`, {
            onSuccess: () => {
                assignForm.reset();
                toast.success('Layanan berhasil ditambahkan.');
            },
            onError: () => {
                toast.error('Gagal menambahkan layanan.');
            },
        });
    };

    const handleRemoveService = (serviceId: string) => {
        router.delete(`/staff/${staff.id}/services/${serviceId}`, {
            onSuccess: () => {
                toast.success('Layanan berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus layanan.');
            },
        });
    };

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/staff/${staff.id}`, {
            onSuccess: () => {
                toast.success('Pegawai berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus pegawai.');
                setIsDeleting(false);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${staff.name} - Detail Pegawai`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex items-center gap-4">
                        <Button variant="outline" size="icon" asChild>
                            <Link href="/staff">
                                <ArrowLeft className="h-4 w-4" />
                                <span className="sr-only">Kembali</span>
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight">
                                {staff.name}
                            </h1>
                            <p className="text-sm text-muted-foreground font-mono">
                                {staff.employee_number
                                    ? `NIP: ${staff.employee_number}`
                                    : 'NIP: —'}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        {can.update && (
                            <Button variant="outline" asChild className="gap-2">
                                <Link href={`/staff/${staff.id}/edit`}>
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
                                Profil Pegawai
                            </CardTitle>
                            <CardDescription>
                                Data pegawai dan informasi organisasi.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Nama
                                    </span>
                                    <p className="text-base font-semibold text-foreground">
                                        {staff.name}
                                    </p>
                                </div>

                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Status Operasional
                                    </span>
                                    <div>
                                        {staff.is_active ? (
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
                                        <Mail className="h-3 w-3" /> Email
                                    </span>
                                    <p className="text-sm text-foreground">
                                        {staff.email}
                                    </p>
                                </div>

                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground flex items-center gap-1">
                                        <Phone className="h-3 w-3" /> Telepon
                                    </span>
                                    <p className="text-sm text-foreground">
                                        {staff.phone || '—'}
                                    </p>
                                </div>
                            </div>

                            {staff.work_unit && (
                                <div className="space-y-1 border-t pt-4">
                                    <span className="text-xs font-medium uppercase text-muted-foreground flex items-center gap-1">
                                        <Building2 className="h-3 w-3" /> Unit Kerja
                                    </span>
                                    <Link
                                        href={`/work-units/${staff.work_unit.id}`}
                                        className="text-base font-medium text-foreground hover:underline"
                                    >
                                        {staff.work_unit.name}
                                    </Link>
                                    <span className="font-mono text-sm text-muted-foreground ml-2">
                                        ({staff.work_unit.code})
                                    </span>
                                </div>
                            )}

                            {staff.team && (
                                <div className="space-y-1 border-t pt-4">
                                    <span className="text-xs font-medium uppercase text-muted-foreground flex items-center gap-1">
                                        <Users className="h-3 w-3" /> Tim
                                    </span>
                                    <Link
                                        href={`/teams/${staff.team.id}`}
                                        className="text-base font-medium text-foreground hover:underline"
                                    >
                                        {staff.team.name}
                                    </Link>
                                    <span className="font-mono text-sm text-muted-foreground ml-2">
                                        ({staff.team.code})
                                    </span>
                                </div>
                            )}

                            {staff.position && (
                                <div className="space-y-1 border-t pt-4">
                                    <span className="text-xs font-medium uppercase text-muted-foreground flex items-center gap-1">
                                        <Briefcase className="h-3 w-3" /> Jabatan
                                    </span>
                                    <p className="text-base font-medium text-foreground">
                                        {staff.position.name}
                                    </p>
                                    <span className="font-mono text-sm text-muted-foreground">
                                        ({staff.position.code})
                                    </span>
                                </div>
                            )}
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
                                        {staff.id}
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-start gap-3 border-t pt-3">
                                <Calendar className="mt-0.5 h-4 w-4 text-muted-foreground shrink-0" />
                                <div className="space-y-0.5">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        Dibuat
                                    </p>
                                    <p className="text-xs text-foreground">
                                        {new Date(
                                            staff.created_at,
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
                                            staff.updated_at,
                                        ).toLocaleString()}
                                    </p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Layanan yang Ditangani */}
                {staff.is_active && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg font-semibold">
                                <ClipboardList className="h-5 w-5 text-primary" />
                                Layanan yang Ditangani
                            </CardTitle>
                            <CardDescription>
                                Layanan yang dapat dilayani oleh pegawai ini.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {/* Assigned services */}
                            {staff.services && staff.services.length > 0 ? (
                                <div className="space-y-2">
                                    {staff.services.map((svc) => (
                                        <div
                                            key={svc.id}
                                            className="flex items-center justify-between rounded-md border px-4 py-2"
                                        >
                                            <div>
                                                <p className="text-sm font-medium">
                                                    {svc.name}
                                                </p>
                                                <p className="text-xs font-mono text-muted-foreground">
                                                    {svc.code}
                                                </p>
                                            </div>
                                            {can.update && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    className="h-8 w-8 text-muted-foreground hover:text-destructive"
                                                    onClick={() =>
                                                        handleRemoveService(svc.id)
                                                    }
                                                >
                                                    <X className="h-4 w-4" />
                                                    <span className="sr-only">
                                                        Hapus Layanan
                                                    </span>
                                                </Button>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-sm text-muted-foreground">
                                    Belum ada layanan yang ditugaskan.
                                </p>
                            )}

                            {/* Assign new service */}
                            {can.update && unassignedServices.length > 0 && (
                                <form
                                    onSubmit={handleAssignService}
                                    className="flex items-end gap-3 pt-2 border-t"
                                >
                                    <div className="flex-1 space-y-1">
                                        <label className="text-xs font-medium">
                                            Tambah Layanan
                                        </label>
                                        <Select
                                            value={assignForm.data.service_id}
                                            onValueChange={(val) =>
                                                assignForm.setData('service_id', val)
                                            }
                                        >
                                            <SelectTrigger>
                                                <SelectValue placeholder="Pilih layanan..." />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {unassignedServices.map((svc) => (
                                                    <SelectItem
                                                        key={svc.id}
                                                        value={svc.id}
                                                    >
                                                        {svc.name} ({svc.code})
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                    <Button
                                        type="submit"
                                        disabled={
                                            assignForm.processing ||
                                            !assignForm.data.service_id
                                        }
                                        className="gap-2"
                                    >
                                        <Plus className="h-4 w-4" />
                                        Tambah
                                    </Button>
                                </form>
                            )}
                        </CardContent>
                    </Card>
                )}
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Pegawai"
                description={`Apakah Anda yakin ingin menghapus "${staff.name}"? Data akan dihapus secara lunak (soft-delete).`}
                confirmText="Hapus"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AppLayout>
    );
}
