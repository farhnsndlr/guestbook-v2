import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    Briefcase,
    Link2,
    Mail,
    Pencil,
    Phone,
    Plus,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Badge } from '@/components/ui/badge';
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
        <AdminDashboardLayout>
            <Head title={`${staff.name} - Detail Pegawai`} />

            <div className="space-y-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex items-center gap-3">
                        <Button variant="outline" size="icon" asChild className="h-9 w-9 rounded-xl shadow-sm">
                            <Link href="/staff">
                                <ArrowLeft className="h-4 w-4" />
                                <span className="sr-only">Kembali</span>
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-foreground">{staff.name}</h1>
                            <p className="text-xs text-muted-foreground flex items-center gap-1.5 mt-0.5">
                                <Briefcase className="size-3.5" />
                                {staff.position?.name ?? 'Tanpa Jabatan'}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        {can.update && (
                            <Button variant="outline" asChild className="gap-2 shadow-sm">
                                <Link href={`/staff/${staff.id}/edit`}>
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
                        <h2 className="font-semibold text-foreground text-sm border-b pb-2">Informasi Pegawai</h2>

                        <div className="space-y-3 text-xs">
                            <div>
                                <span className="text-muted-foreground block text-[11px]">Status</span>
                                <Badge
                                    variant="outline"
                                    className={`mt-1 text-[10px] ${
                                        staff.is_active
                                            ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                            : 'border-rose-300 bg-rose-50 text-rose-800'
                                    }`}
                                >
                                    {staff.is_active ? 'Aktif' : 'Non-aktif'}
                                </Badge>
                            </div>

                            <div>
                                <span className="text-muted-foreground block text-[11px]">Email Kedinasan</span>
                                <p className="font-medium text-foreground mt-0.5 flex items-center gap-1.5">
                                    <Mail className="size-3.5 text-muted-foreground" />
                                    {staff.email}
                                </p>
                            </div>

                            <div>
                                <span className="text-muted-foreground block text-[11px]">Telepon</span>
                                <p className="font-medium text-foreground mt-0.5 flex items-center gap-1.5">
                                    <Phone className="size-3.5 text-muted-foreground" />
                                    {staff.phone ?? '—'}
                                </p>
                            </div>

                            <div>
                                <span className="text-muted-foreground block text-[11px]">Akun Pengguna Sistem</span>
                                {staff.user ? (
                                    <span className="inline-flex items-center gap-1 font-medium text-sky-700 mt-1">
                                        <Link2 className="size-3.5" />
                                        Terhubung ({staff.user.email})
                                    </span>
                                ) : (
                                    <p className="text-muted-foreground mt-0.5">Belum terhubung akun login</p>
                                )}
                            </div>
                        </div>
                    </div>

                    <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-6 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)] md:col-span-2 space-y-6">
                        {/* Legacy assigned services */}
                        <div className="space-y-3">
                            <h2 className="font-semibold text-foreground text-sm flex items-center justify-between border-b pb-2">
                                <span>Penugasan Layanan Spesifik ({staff.services?.length ?? 0})</span>
                            </h2>

                            {can.update && unassignedServices.length > 0 && (
                                <form onSubmit={handleAssignService} className="flex gap-2">
                                    <Select
                                        value={assignForm.data.service_id}
                                        onValueChange={(val) => assignForm.setData('service_id', val)}
                                    >
                                        <SelectTrigger className="h-9 text-xs flex-1">
                                            <SelectValue placeholder="Pilih layanan untuk ditambahkan..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {unassignedServices.map((srv) => (
                                                <SelectItem key={srv.id} value={srv.id}>
                                                    {srv.name} ({srv.code})
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <Button
                                        type="submit"
                                        size="sm"
                                        disabled={!assignForm.data.service_id || assignForm.processing}
                                        className="h-9 text-xs gap-1"
                                    >
                                        {assignForm.processing ? (
                                            <Spinner className="size-3.5" />
                                        ) : (
                                            <Plus className="size-3.5" />
                                        )}
                                        Tambah
                                    </Button>
                                </form>
                            )}

                            {staff.services && staff.services.length > 0 ? (
                                <div className="space-y-2">
                                    {staff.services.map((srv) => (
                                        <div
                                            key={srv.id}
                                            className="flex items-center justify-between p-3 rounded-xl bg-white/50 border text-xs"
                                        >
                                            <div>
                                                <p className="font-medium text-foreground">{srv.name}</p>
                                                <p className="font-mono text-[10px] text-muted-foreground">{srv.code}</p>
                                            </div>
                                            {can.update && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    className="h-7 text-xs text-rose-600 hover:text-rose-700 hover:bg-rose-50"
                                                    onClick={() => handleRemoveService(srv.id)}
                                                >
                                                    Hapus
                                                </Button>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            ) : (
                                <p className="text-xs text-muted-foreground p-4 text-center bg-white/30 rounded-xl">
                                    Tidak ada penugasan layanan spesifik. Layanan dikelola melalui keanggotaan unit kerja (Tim).
                                </p>
                            )}
                        </div>
                    </div>
                </div>
            </div>

            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Pegawai"
                description={`Apakah Anda yakin ingin menghapus pegawai "${staff.name}"?`}
                confirmText="Hapus"
                cancelText="Batal"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AdminDashboardLayout>
    );
}
