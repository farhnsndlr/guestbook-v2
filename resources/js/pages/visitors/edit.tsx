import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Pencil } from 'lucide-react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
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
import { Textarea } from '@/components/ui/textarea';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { BreadcrumbItem, Visitor } from '@/types';

type Props = {
    visitor: Visitor;
};

export default function VisitorEdit({ visitor }: Props) {
    const { data, setData, put, processing, errors } = useForm({
        name: visitor.name,
        gender: visitor.gender || '',
        phone: visitor.phone,
        email: visitor.email || '',
        address: visitor.address || '',
        institution_name: visitor.institution_name || '',
        identification_type: visitor.identification_type || '',
        identification_number: visitor.identification_number || '',
        is_active: visitor.is_active,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        put(`/visitors/${visitor.id}`, {
            onSuccess: () => {
                toast.success('Pengunjung berhasil diperbarui.');
            },
            onError: () => {
                toast.error('Periksa kembali formulir yang diisi.');
            },
        });
    };

    return (
        <AdminDashboardLayout>
            <Head title={`Ubah ${visitor.name}`} />

            <main className="flex flex-1 flex-col gap-4 p-4">
                {/* Header */}
                <section className="rounded-xl border border-white/40 bg-[#f0f2f5] px-4 py-4 neo-raised">
                    <div className="flex items-center gap-3">
                        <Link
                            href="/visitors"
                            className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-white/40 bg-[#f0f2f5] text-[#404751] neo-raised active:neo-recessed hover:text-[#067ac1]"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <div>
                            <h1 className="text-lg font-semibold text-[#0d1c2e]">Ubah Pengunjung</h1>
                            <p className="text-xs text-[#404751]">{visitor.name}</p>
                        </div>
                    </div>
                </section>

                {/* Form */}
                <form onSubmit={handleSubmit} className="flex flex-col gap-4">
                    {/* Basic Info */}
                    <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                        <h2 className="mb-4 text-sm font-semibold text-[#0d1c2e]">Informasi Dasar</h2>
                        <div className="space-y-4">
                            {/* Nama */}
                            <div className="space-y-1.5">
                                <Label htmlFor="name" className="text-sm font-medium text-[#404751]">
                                    Nama <span className="text-red-500">*</span>
                                </Label>
                                <Input
                                    id="name"
                                    type="text"
                                    placeholder="Nama lengkap"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    className="h-11 rounded-xl border border-white/40 bg-[#f0f2f5] text-sm text-[#0d1c2e] placeholder:text-[#404751]/40"
                                />
                                <InputError message={errors.name} />
                            </div>

                            {/* Jenis Kelamin */}
                            <div className="space-y-1.5">
                                <Label htmlFor="gender" className="text-sm font-medium text-[#404751]">
                                    Jenis Kelamin
                                </Label>
                                <Select value={data.gender} onValueChange={(val) => setData('gender', val)}>
                                    <SelectTrigger id="gender" className="h-11 rounded-xl border border-white/40 bg-[#f0f2f5] text-sm">
                                        <SelectValue placeholder="Pilih..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="L">Laki-laki</SelectItem>
                                        <SelectItem value="P">Perempuan</SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.gender} />
                            </div>

                            {/* Telepon */}
                            <div className="space-y-1.5">
                                <Label htmlFor="phone" className="text-sm font-medium text-[#404751]">
                                    Telepon <span className="text-red-500">*</span>
                                </Label>
                                <Input
                                    id="phone"
                                    type="text"
                                    placeholder="Nomor telepon"
                                    value={data.phone}
                                    onChange={(e) => setData('phone', e.target.value)}
                                    className="h-11 rounded-xl border border-white/40 bg-[#f0f2f5] text-sm text-[#0d1c2e] placeholder:text-[#404751]/40"
                                />
                                <InputError message={errors.phone} />
                            </div>

                            {/* Instansi */}
                            <div className="space-y-1.5">
                                <Label htmlFor="institution_name" className="text-sm font-medium text-[#404751]">
                                    Instansi
                                </Label>
                                <Input
                                    id="institution_name"
                                    type="text"
                                    placeholder="Nama instansi"
                                    value={data.institution_name}
                                    onChange={(e) => setData('institution_name', e.target.value)}
                                    className="h-11 rounded-xl border border-white/40 bg-[#f0f2f5] text-sm text-[#0d1c2e] placeholder:text-[#404751]/40"
                                />
                                <InputError message={errors.institution_name} />
                            </div>

                            {/* Email */}
                            <div className="space-y-1.5">
                                <Label htmlFor="email" className="text-sm font-medium text-[#404751]">
                                    Email
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    placeholder="Alamat email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    className="h-11 rounded-xl border border-white/40 bg-[#f0f2f5] text-sm text-[#0d1c2e] placeholder:text-[#404751]/40"
                                />
                                <InputError message={errors.email} />
                            </div>
                        </div>
                    </section>

                    {/* Identity Info */}
                    <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                        <h2 className="mb-4 text-sm font-semibold text-[#0d1c2e]">Identitas</h2>
                        <div className="space-y-4">
                            {/* Tipe Identitas */}
                            <div className="space-y-1.5">
                                <Label htmlFor="identification_type" className="text-sm font-medium text-[#404751]">
                                    Tipe Identitas
                                </Label>
                                <Select value={data.identification_type} onValueChange={(val) => setData('identification_type', val)}>
                                    <SelectTrigger id="identification_type" className="h-11 rounded-xl border border-white/40 bg-[#f0f2f5] text-sm">
                                        <SelectValue placeholder="Pilih..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="NIK">NIK</SelectItem>
                                        <SelectItem value="NUPTK">NUPTK</SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.identification_type} />
                            </div>

                            {/* Nomor Identitas */}
                            <div className="space-y-1.5">
                                <Label htmlFor="identification_number" className="text-sm font-medium text-[#404751]">
                                    Nomor Identitas
                                </Label>
                                <Input
                                    id="identification_number"
                                    type="text"
                                    placeholder="Nomor identitas"
                                    value={data.identification_number}
                                    onChange={(e) => setData('identification_number', e.target.value)}
                                    className="h-11 rounded-xl border border-white/40 bg-[#f0f2f5] text-sm text-[#0d1c2e] placeholder:text-[#404751]/40 font-mono"
                                />
                                <InputError message={errors.identification_number} />
                            </div>
                        </div>
                    </section>

                    {/* Address */}
                    <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                        <h2 className="mb-4 text-sm font-semibold text-[#0d1c2e]">Alamat</h2>
                        <div className="space-y-1.5">
                            <Textarea
                                id="address"
                                placeholder="Alamat lengkap"
                                value={data.address}
                                onChange={(e) => setData('address', e.target.value)}
                                rows={3}
                                className="rounded-xl border border-white/40 bg-[#f0f2f5] text-sm text-[#0d1c2e] placeholder:text-[#404751]/40"
                            />
                            <InputError message={errors.address} />
                        </div>
                    </section>

                    {/* Actions */}
                    <section className="flex items-center justify-end gap-3">
                        <Link
                            href="/visitors"
                            className="inline-flex h-11 items-center justify-center rounded-xl border border-white/40 bg-[#f0f2f5] px-5 text-sm font-medium text-[#404751] neo-raised active:neo-recessed"
                        >
                            Batal
                        </Link>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="h-11 rounded-xl bg-[#067ac1] px-5 text-sm font-medium text-white neo-raised hover:bg-[#067ac1]/90 active:neo-recessed disabled:opacity-50"
                        >
                            {processing ? <Spinner className="mr-2 h-4 w-4" /> : <Pencil className="mr-2 h-4 w-4" />}
                            {processing ? 'Menyimpan...' : 'Simpan'}
                        </Button>
                    </section>
                </form>
            </main>
        </AdminDashboardLayout>
    );
}
