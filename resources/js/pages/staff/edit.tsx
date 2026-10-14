import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, UserPen } from 'lucide-react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { Position, Service, Staff } from '@/types';

type StaffWithServices = Staff & {
    services?: Service[];
};

type Props = {
    staff: StaffWithServices;
    positions: Position[];
    services?: Service[];
};

export default function StaffEdit({
    staff,
    positions = [],
    services = [],
}: Props) {
    const { data, setData, put, processing, errors, setError, clearErrors } =
        useForm({
            position_id: staff.position_id || '',
            name: staff.name,
            email: staff.email,
            phone: staff.phone || '',
            is_active: staff.is_active,
            services: (staff.services?.map((s) => s.id) ?? []) as string[],
        });

    const handleServiceToggle = (serviceId: string, checked: boolean) => {
        if (checked) {
            setData('services', [...data.services, serviceId]);
        } else {
            setData(
                'services',
                data.services.filter((id) => id !== serviceId),
            );
        }
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        clearErrors();

        if (!data.position_id) {
            setError('position_id', 'Jabatan wajib dipilih.');

            return;
        }

        if (data.phone && /[^0-9]/.test(data.phone)) {
            setError('phone', 'Nomor telepon hanya boleh berisi angka (0–9).');

            return;
        }

        put(`/staff/${staff.id}`, {
            onSuccess: () => {
                toast.success('Pegawai berhasil diperbarui.');
            },
            onError: () => {
                toast.error('Periksa kembali formulir yang diisi.');
            },
        });
    };

    return (
        <AdminDashboardLayout>
            <Head title={`Ubah ${staff.name} - Manajemen Pegawai`} />

            <div className="space-y-6">
                <div className="flex items-center gap-3">
                    <Button variant="outline" size="icon" asChild className="h-9 w-9 rounded-xl shadow-sm">
                        <Link href="/staff">
                            <ArrowLeft className="h-4 w-4" />
                            <span className="sr-only">Kembali</span>
                        </Link>
                    </Button>
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground">
                            Ubah Data Pegawai
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Perbarui identitas, kontak, jabatan, dan penugasan untuk {staff.name}.
                        </p>
                    </div>
                </div>

                <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-6 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)]">
                    <form onSubmit={handleSubmit} className="space-y-6 max-w-2xl">
                        <div className="space-y-4">
                            <div>
                                <Label htmlFor="name" className="text-xs font-semibold">
                                    Nama Lengkap <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="name"
                                    type="text"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    placeholder="Contoh: Anis Apriliawati"
                                    className="mt-1.5 h-10 text-sm"
                                    disabled={processing}
                                />
                                <InputError message={errors.name} className="mt-1" />
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <Label htmlFor="email" className="text-xs font-semibold">
                                        Email Kedinasan <span className="text-destructive">*</span>
                                    </Label>
                                    <Input
                                        id="email"
                                        type="email"
                                        value={data.email}
                                        onChange={(e) => setData('email', e.target.value)}
                                        placeholder="nama@ditdaya.kemdiktisaintek.go.id"
                                        className="mt-1.5 h-10 text-sm"
                                        disabled={processing}
                                    />
                                    <InputError message={errors.email} className="mt-1" />
                                </div>

                                <div>
                                    <Label htmlFor="phone" className="text-xs font-semibold">
                                        Nomor Telepon
                                    </Label>
                                    <Input
                                        id="phone"
                                        type="tel"
                                        value={data.phone}
                                        onChange={(e) => setData('phone', e.target.value)}
                                        placeholder="081234567890"
                                        className="mt-1.5 h-10 text-sm"
                                        disabled={processing}
                                    />
                                    <InputError message={errors.phone} className="mt-1" />
                                </div>
                            </div>

                            <div>
                                <Label htmlFor="position" className="text-xs font-semibold">
                                    Jabatan <span className="text-destructive">*</span>
                                </Label>
                                <Select
                                    value={data.position_id}
                                    onValueChange={(value) => setData('position_id', value)}
                                    disabled={processing}
                                >
                                    <SelectTrigger id="position" className="mt-1.5 h-10 text-sm">
                                        <SelectValue placeholder="Pilih jabatan pegawai" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {positions.map((position) => (
                                            <SelectItem key={position.id} value={position.id}>
                                                {position.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.position_id} className="mt-1" />
                            </div>

                            <div className="rounded-xl border bg-white/40 p-4 space-y-2">
                                <div className="flex items-center space-x-2">
                                    <Checkbox
                                        id="is_active"
                                        checked={data.is_active}
                                        onCheckedChange={(checked) =>
                                            setData('is_active', Boolean(checked))
                                        }
                                        disabled={processing}
                                    />
                                    <Label htmlFor="is_active" className="text-xs font-medium cursor-pointer">
                                        Pegawai aktif bertugas
                                    </Label>
                                </div>
                                <p className="text-[11px] text-muted-foreground ml-6">
                                    Pegawai yang non-aktif tidak akan muncul di daftar pilihan penugasan rapat/kunjungan baru.
                                </p>
                            </div>

                            {services.length > 0 && (
                                <div className="space-y-3 pt-2">
                                    <div>
                                        <Label className="text-xs font-semibold">
                                            Layanan Khusus (Opsional)
                                        </Label>
                                        <p className="text-xs text-muted-foreground mt-0.5">
                                            Penugasan utama layanan direkomendasikan melalui Unit Kerja (Tim).
                                        </p>
                                    </div>

                                    <div className="max-h-48 overflow-y-auto rounded-xl border bg-white/40 p-3 space-y-2">
                                        {services.map((service) => (
                                            <div
                                                key={service.id}
                                                className="flex items-center space-x-2 text-xs"
                                            >
                                                <Checkbox
                                                    id={`srv-${service.id}`}
                                                    checked={data.services.includes(service.id)}
                                                    onCheckedChange={(checked) =>
                                                        handleServiceToggle(service.id, Boolean(checked))
                                                    }
                                                    disabled={processing}
                                                />
                                                <Label
                                                    htmlFor={`srv-${service.id}`}
                                                    className="font-normal cursor-pointer flex-1"
                                                >
                                                    <span className="font-medium text-foreground">
                                                        {service.name}
                                                    </span>{' '}
                                                    <span className="text-muted-foreground">
                                                        ({service.code})
                                                    </span>
                                                </Label>
                                            </div>
                                        ))}
                                    </div>
                                </div>
                            )}
                        </div>

                        <div className="flex items-center gap-3 pt-4 border-t">
                            <Button
                                type="submit"
                                disabled={processing}
                                className="gap-2 shadow-sm"
                            >
                                {processing ? (
                                    <>
                                        <Spinner className="size-4" />
                                        Menyimpan...
                                    </>
                                ) : (
                                    <>
                                        <UserPen className="size-4" />
                                        Perbarui Pegawai
                                    </>
                                )}
                            </Button>
                            <Button
                                type="button"
                                variant="outline"
                                asChild
                                disabled={processing}
                            >
                                <Link href="/staff">Batal</Link>
                            </Button>
                        </div>
                    </form>
                </div>
            </div>
        </AdminDashboardLayout>
    );
}
