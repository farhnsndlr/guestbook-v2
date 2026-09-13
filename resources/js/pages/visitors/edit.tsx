import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, BadgeCheck, Building2, Pencil, User } from 'lucide-react';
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
import type { Visitor } from '@/types';

type Props = {
    visitor: Visitor;
    layout_variant: 'admin' | 'staff';
};

export default function VisitorEdit({ visitor, layout_variant }: Props) {
    const { data, setData, put, processing, errors, setError, clearErrors } =
        useForm({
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

        if (data.phone && /[^0-9]/.test(data.phone)) {
            setError('phone', 'Nomor telepon hanya boleh berisi angka (0–9).');

            return;
        }

        put(`/visitors/${visitor.id}`, {
            onSuccess: () => {
                toast.success('Pengunjung berhasil diperbarui.');
            },
            onError: () => {
                toast.error('Periksa kembali formulir yang diisi.');
            },
        });
    };

    const inputClass =
        'h-11 w-full rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60';
    const labelClass = 'text-sm font-semibold text-muted-foreground';

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title={`Ubah ${visitor.name}`} />

            <main className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-4 p-4">
                {/* Header */}
                <section className="neo-subtle rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex items-center gap-3">
                        <Link
                            href="/visitors"
                            aria-label="Kembali ke Pengunjung"
                            className="neo-raised active:neo-recessed flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-muted-foreground hover:text-primary"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight text-foreground">
                                Ubah Pengunjung
                            </h1>
                            <p className="mt-0.5 text-sm text-muted-foreground">
                                Perbarui data pengunjung
                            </p>
                        </div>
                    </div>
                </section>

                {/* Form */}
                <form onSubmit={handleSubmit} className="flex flex-col gap-4">
                    {/* Informasi Dasar */}
                    <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                            <User className="h-4 w-4 text-primary" />
                            Informasi Dasar
                        </h2>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label htmlFor="name" className={labelClass}>
                                    Nama{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="name"
                                    type="text"
                                    placeholder="Nama lengkap"
                                    value={data.name}
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                    className={inputClass}
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="gender" className={labelClass}>
                                    Jenis Kelamin
                                </Label>
                                <Select
                                    value={data.gender}
                                    onValueChange={(val) =>
                                        setData('gender', val)
                                    }
                                >
                                    <SelectTrigger
                                        id="gender"
                                        className={inputClass}
                                    >
                                        <SelectValue placeholder="Pilih..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="L">
                                            Laki-laki
                                        </SelectItem>
                                        <SelectItem value="P">
                                            Perempuan
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.gender} />
                            </div>

                            <div className="space-y-1.5 sm:col-span-2">
                                <Label htmlFor="phone" className={labelClass}>
                                    Nomor Telepon{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="phone"
                                    type="text"
                                    inputMode="numeric"
                                    autoComplete="tel"
                                    placeholder="08xxxxxxx"
                                    value={data.phone}
                                    onChange={(e) => {
                                        const val = e.target.value;
                                        setData('phone', val);

                                        if (!val) {
                                            clearErrors('phone');
                                        } else if (/[^0-9]/.test(val)) {
                                            setError(
                                                'phone',
                                                'Nomor telepon hanya boleh berisi angka (0–9).',
                                            );
                                        } else {
                                            clearErrors('phone');
                                        }
                                    }}
                                    aria-invalid={Boolean(errors.phone)}
                                    className={`${inputClass} font-mono`}
                                />
                                <InputError message={errors.phone} />
                            </div>
                        </div>
                    </section>

                    {/* Identitas */}
                    <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                            <BadgeCheck className="h-4 w-4 text-primary" />
                            Identitas
                        </h2>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="identification_type"
                                    className={labelClass}
                                >
                                    Jenis Identitas
                                </Label>
                                <Select
                                    value={data.identification_type}
                                    onValueChange={(val) => {
                                        setData((prev) => ({
                                            ...prev,
                                            identification_type: val,
                                            identification_number: '',
                                        }));
                                    }}
                                >
                                    <SelectTrigger
                                        id="identification_type"
                                        className={inputClass}
                                    >
                                        <SelectValue placeholder="Pilih..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="NIK">NIK</SelectItem>
                                        <SelectItem value="NUPTK">
                                            NUPTK
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError
                                    message={errors.identification_type}
                                />
                            </div>

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="identification_number"
                                    className={labelClass}
                                >
                                    Nomor Identitas
                                </Label>
                                <Input
                                    id="identification_number"
                                    type="text"
                                    inputMode="numeric"
                                    pattern="[0-9]*"
                                    maxLength={16}
                                    autoComplete="off"
                                    placeholder="Nomor identitas"
                                    value={data.identification_number}
                                    disabled={!data.identification_type}
                                    onChange={(e) =>
                                        setData(
                                            'identification_number',
                                            e.target.value
                                                .replace(/\D/g, '')
                                                .slice(0, 16),
                                        )
                                    }
                                    aria-required="true"
                                    aria-describedby={
                                        data.identification_type
                                            ? 'identification_number-hint'
                                            : 'identification_number-disabled-hint'
                                    }
                                    className={`${inputClass} font-mono`}
                                />
                                <InputError
                                    message={errors.identification_number}
                                />
                                {data.identification_type ? (
                                    <p
                                        id="identification_number-hint"
                                        className="text-xs text-muted-foreground/70"
                                    >
                                        Masukkan 16 digit angka.
                                    </p>
                                ) : (
                                    <p
                                        id="identification_number-disabled-hint"
                                        className="text-xs text-muted-foreground/70"
                                    >
                                        Pilih jenis identitas terlebih dahulu.
                                    </p>
                                )}
                            </div>
                        </div>
                    </section>

                    {/* Instansi & Alamat */}
                    <section className="neo-subtle rounded-xl border border-border bg-card p-5">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                            <Building2 className="h-4 w-4 text-primary" />
                            Instansi &amp; Alamat
                        </h2>
                        <div className="space-y-4">
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="institution_name"
                                    className={labelClass}
                                >
                                    Instansi
                                </Label>
                                <Input
                                    id="institution_name"
                                    type="text"
                                    placeholder="Nama instansi"
                                    value={data.institution_name}
                                    onChange={(e) =>
                                        setData(
                                            'institution_name',
                                            e.target.value,
                                        )
                                    }
                                    className={inputClass}
                                />
                                <InputError message={errors.institution_name} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="address" className={labelClass}>
                                    Alamat
                                </Label>
                                <Textarea
                                    id="address"
                                    placeholder="Alamat lengkap"
                                    value={data.address}
                                    onChange={(e) =>
                                        setData('address', e.target.value)
                                    }
                                    rows={3}
                                    className="w-full resize-y rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60"
                                />
                                <InputError message={errors.address} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="email" className={labelClass}>
                                    Email
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    placeholder="Alamat email"
                                    value={data.email}
                                    onChange={(e) =>
                                        setData('email', e.target.value)
                                    }
                                    className={inputClass}
                                />
                                <InputError message={errors.email} />
                            </div>
                        </div>
                    </section>

                    {/* Actions */}
                    <section className="flex flex-col-reverse items-stretch gap-3 sm:flex-row sm:items-center sm:justify-end">
                        <Link
                            href="/visitors"
                            className="neo-raised active:neo-recessed inline-flex h-11 items-center justify-center rounded-xl border border-border bg-card px-5 text-sm font-medium text-muted-foreground hover:text-foreground"
                        >
                            Batal
                        </Link>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="neo-raised active:neo-recessed h-11 rounded-xl bg-primary px-5 text-sm font-medium text-primary-foreground hover:bg-primary/90 disabled:opacity-50"
                        >
                            {processing ? (
                                <Spinner className="mr-2 h-4 w-4" />
                            ) : (
                                <Pencil className="mr-2 h-4 w-4" />
                            )}
                            {processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                        </Button>
                    </section>
                </form>
            </main>
        </AdminDashboardLayout>
    );
}
