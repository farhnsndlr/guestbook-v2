import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Briefcase,
    Calendar,
    CheckCircle2,
    ClipboardList,
    Clock,
    Hash,
    Mail,
    Pencil,
    Phone,
    Plus,
    Shield,
    Trash2,
    User,
    X,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { Service, Staff } from '@/types';

type Props = {
    staff: Staff;
    availableServices: Service[];
    can: {
        update: boolean;
        delete: boolean;
    };
};

export default function StaffShow({ staff, availableServices, can }: Props) {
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
                toast.success('Layanan berhasil ditugaskan ke pegawai.');
            },
            onError: () => {
                toast.error('Gagal menambahkan penugasan layanan.');
            },
        });
    };

    const handleRemoveService = (serviceId: string) => {
        router.delete(`/staff/${staff.id}/services/${serviceId}`, {
            onSuccess: () => {
                toast.success('Penugasan layanan berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus penugasan layanan.');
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
                toast.error('Gagal menghapus data pegawai.');
                setIsDeleting(false);
            },
        });
    };

    return (
        <AdminDashboardLayout variant="admin">
            <Head title={`${staff.name} - Detail Pegawai`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                {/* Header */}
                <section className="rounded-2xl border border-border bg-card p-5 sm:p-6 neo-raised">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-3.5 min-w-0 flex-1">
                            <Link
                                href="/staff"
                                aria-label="Kembali ke Daftar Pegawai"
                                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground neo-raised active:neo-recessed hover:text-primary transition-colors"
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                            <div className="min-w-0 flex-1">
                                <h1 className="break-words text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                    {staff.name}
                                </h1>
                                <p className="break-words text-xs text-muted-foreground sm:text-sm mt-0.5">
                                    {staff.email}
                                </p>
                            </div>
                            {staff.is_active ? (
                                <span className="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold text-emerald-700 neo-raised">
                                    <CheckCircle2 className="h-3.5 w-3.5 text-emerald-500" />
                                    Aktif
                                </span>
                            ) : (
                                <span className="inline-flex shrink-0 items-center gap-1.5 rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold text-muted-foreground neo-raised">
                                    <XCircle className="h-3.5 w-3.5" />
                                    Tidak Aktif
                                </span>
                            )}
                        </div>

                        <div className="flex items-center gap-2">
                            {can.update && (
                                <Link
                                    href={`/staff/${staff.id}/edit`}
                                    className="inline-flex h-10 items-center gap-2 rounded-xl bg-primary px-4 text-xs font-semibold text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90 transition-colors"
                                >
                                    <Pencil className="h-4 w-4" />
                                    Ubah Data
                                </Link>
                            )}
                            {can.delete && (
                                <button
                                    type="button"
                                    onClick={() => setDeleteModalOpen(true)}
                                    className="inline-flex h-10 items-center gap-2 rounded-xl border border-destructive/20 bg-destructive/10 px-4 text-xs font-semibold text-destructive hover:bg-destructive/20 transition-colors"
                                >
                                    <Trash2 className="h-4 w-4" />
                                    Hapus
                                </button>
                            )}
                        </div>
                    </div>
                </section>

                {/* Details Grid */}
                <div className="grid gap-5 md:grid-cols-3">
                    {/* Profil Pegawai */}
                    <section className="rounded-2xl border border-border bg-card p-5 sm:p-6 neo-raised md:col-span-2 space-y-4">
                        <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                            <User className="h-4 w-4 text-primary" />
                            Informasi Profil Pegawai
                        </h2>

                        <div className="grid gap-3.5 sm:grid-cols-2">
                            <div className="rounded-xl border border-border bg-card p-3.5 neo-sunken">
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                    Jabatan
                                </p>
                                <p className="text-sm font-medium text-foreground mt-1 flex items-center gap-1.5">
                                    <Briefcase className="h-4 w-4 text-primary shrink-0" />
                                    {staff.position?.name ?? '—'}
                                </p>
                            </div>

                            <div className="rounded-xl border border-border bg-card p-3.5 neo-sunken">
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                    Nomor Telepon
                                </p>
                                <p className="text-sm font-mono font-medium text-foreground mt-1 flex items-center gap-1.5">
                                    <Phone className="h-4 w-4 text-primary shrink-0" />
                                    {staff.phone || '—'}
                                </p>
                            </div>

                            <div className="rounded-xl border border-border bg-card p-3.5 neo-sunken sm:col-span-2">
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                    Alamat Email
                                </p>
                                <p className="text-sm font-medium text-foreground mt-1 flex items-center gap-1.5">
                                    <Mail className="h-4 w-4 text-primary shrink-0" />
                                    {staff.email}
                                </p>
                            </div>
                        </div>
                    </section>

                    {/* Metadata Card */}
                    <section className="rounded-2xl border border-border bg-card p-5 sm:p-6 neo-raised space-y-4">
                        <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                            <Shield className="h-4 w-4 text-primary" />
                            Metadata Sistem
                        </h2>

                        <div className="space-y-3.5 text-xs">
                            <div className="rounded-xl border border-border bg-card p-3 neo-sunken">
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                    ID Pegawai
                                </p>
                                <p className="font-mono text-xs text-foreground mt-1 truncate">
                                    {staff.id}
                                </p>
                            </div>

                            <div className="rounded-xl border border-border bg-card p-3 neo-sunken">
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                    Dibuat Pada
                                </p>
                                <p className="text-xs text-foreground mt-1 flex items-center gap-1.5">
                                    <Calendar className="h-3.5 w-3.5 text-muted-foreground" />
                                    {new Date(staff.created_at).toLocaleString('id-ID')}
                                </p>
                            </div>

                            <div className="rounded-xl border border-border bg-card p-3 neo-sunken">
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                    Terakhir Diperbarui
                                </p>
                                <p className="text-xs text-foreground mt-1 flex items-center gap-1.5">
                                    <Clock className="h-3.5 w-3.5 text-muted-foreground" />
                                    {new Date(staff.updated_at).toLocaleString('id-ID')}
                                </p>
                            </div>
                        </div>
                    </section>
                </div>

                {/* Layanan yang Ditangani */}
                {staff.is_active && (
                    <section className="rounded-2xl border border-border bg-card p-5 sm:p-6 neo-raised space-y-4">
                        <div className="flex items-center justify-between">
                            <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                <ClipboardList className="h-4 w-4 text-primary" />
                                Layanan yang Ditangani ({staff.services?.length ?? 0})
                            </h2>
                        </div>

                        {staff.services && staff.services.length > 0 ? (
                            <div className="grid gap-2.5 sm:grid-cols-2">
                                {staff.services.map((svc) => (
                                    <div
                                        key={svc.id}
                                        className="flex items-center justify-between rounded-xl border border-border bg-card p-3.5 neo-sunken"
                                    >
                                        <div>
                                            <p className="text-sm font-semibold text-foreground">
                                                {svc.name}
                                            </p>
                                            <p className="font-mono text-xs text-muted-foreground mt-0.5">
                                                {svc.code}
                                            </p>
                                        </div>
                                        {can.update && (
                                            <button
                                                type="button"
                                                onClick={() => handleRemoveService(svc.id)}
                                                className="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-destructive/20 bg-destructive/10 text-destructive hover:bg-destructive/20 transition-colors"
                                                title="Hapus Layanan"
                                            >
                                                <X className="h-4 w-4" />
                                            </button>
                                        )}
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <div className="rounded-xl border border-border bg-card p-6 text-center neo-sunken">
                                <p className="text-xs text-muted-foreground">
                                    Belum ada penugasan layanan untuk pegawai ini.
                                </p>
                            </div>
                        )}

                        {can.update && unassignedServices.length > 0 && (
                            <form
                                onSubmit={handleAssignService}
                                className="flex flex-col gap-3 pt-3 border-t border-border sm:flex-row sm:items-end"
                            >
                                <div className="flex-1 space-y-1.5">
                                    <label className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                        Tambah Penugasan Layanan
                                    </label>
                                    <Select
                                        value={assignForm.data.service_id}
                                        onValueChange={(val) =>
                                            assignForm.setData('service_id', val)
                                        }
                                    >
                                        <SelectTrigger className="h-11 w-full rounded-xl border border-border bg-card text-sm">
                                            <SelectValue placeholder="Pilih layanan yang akan ditugaskan..." />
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
                                    className="h-11 rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90 transition-colors"
                                >
                                    {assignForm.processing ? (
                                        <Spinner className="mr-2 h-4 w-4" />
                                    ) : (
                                        <Plus className="mr-2 h-4 w-4" />
                                    )}
                                    Tugaskan Layanan
                                </Button>
                            </form>
                        )}
                    </section>
                )}
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Pegawai"
                description={`Apakah Anda yakin ingin menghapus "${staff.name}"? Data pegawai akan dinonaktifkan dari sistem.`}
                confirmText="Hapus Pegawai"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}

