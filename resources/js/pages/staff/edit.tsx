import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ClipboardList, UserPen } from 'lucide-react';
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
                toast.success('Data pegawai berhasil diperbarui.');
            },
            onError: () => {
                toast.error('Periksa kembali formulir yang diisi.');
            },
        });
    };

    return (
        <AdminDashboardLayout variant="admin">
            <Head title={`Ubah ${staff.name} - Master Data`} />

            <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                {/* Header */}
                <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex items-center gap-3.5">
                        <Link
                            href={`/staff/${staff.id}`}
                            aria-label="Kembali ke Detail Pegawai"
                            className="neo-raised active:neo-recessed flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground transition-colors hover:text-primary"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <div className="min-w-0 flex-1">
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Ubah Pegawai
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                Perbarui data profil dan jabatan untuk{' '}
                                <span className="font-semibold text-foreground">
                                    {staff.name}
                                </span>
                            </p>
                        </div>
                    </div>
                </section>

                {/* Form */}
                <form
                    onSubmit={handleSubmit}
                    className="flex flex-col gap-5"
                    noValidate
                >
                    <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                            <UserPen className="h-4 w-4 text-primary" />
                            Informasi Profil Pegawai
                        </h2>

                        <div className="flex flex-col gap-4">
                            {/* Nama Lengkap */}
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="name"
                                    className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    Nama Lengkap{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="name"
                                    type="text"
                                    placeholder="Masukkan nama lengkap pegawai"
                                    value={data.name}
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                    aria-invalid={Boolean(errors.name)}
                                    className="h-11 w-full rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60"
                                />
                                <InputError message={errors.name} />
                            </div>

                            {/* Email */}
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="email"
                                    className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    Alamat Email{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    placeholder="nama@kemdiktisaintek.go.id"
                                    value={data.email}
                                    onChange={(e) =>
                                        setData('email', e.target.value)
                                    }
                                    aria-invalid={Boolean(errors.email)}
                                    className="h-11 w-full rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60"
                                />
                                <InputError message={errors.email} />
                            </div>

                            {/* Jabatan (Mandatory) */}
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="position_id"
                                    className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    Jabatan{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <Select
                                    value={data.position_id}
                                    onValueChange={(val) => {
                                        setData('position_id', val);
                                        clearErrors('position_id');
                                    }}
                                >
                                    <SelectTrigger
                                        id="position_id"
                                        className="h-11 w-full rounded-xl border border-border bg-card text-sm"
                                    >
                                        <SelectValue placeholder="Pilih jabatan..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {positions.map((p) => (
                                            <SelectItem key={p.id} value={p.id}>
                                                {p.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.position_id} />
                            </div>

                            {/* Nomor Telepon */}
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="phone"
                                    className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    Nomor Telepon{' '}
                                    <span className="text-xs font-normal text-muted-foreground/70">
                                        (Opsional)
                                    </span>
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
                                    className="h-11 w-full rounded-xl border border-border bg-card font-mono text-sm text-foreground placeholder:text-muted-foreground/60"
                                />
                                <InputError message={errors.phone} />
                            </div>

                            {/* Status Aktif */}
                            <div className="neo-sunken flex items-center space-x-3 rounded-xl border border-border bg-card p-3.5">
                                <Checkbox
                                    id="is_active"
                                    checked={data.is_active}
                                    onCheckedChange={(checked) =>
                                        setData('is_active', Boolean(checked))
                                    }
                                />
                                <div className="space-y-0.5 leading-none">
                                    <Label
                                        htmlFor="is_active"
                                        className="cursor-pointer text-sm font-medium text-foreground"
                                    >
                                        Status Pegawai Aktif
                                    </Label>
                                    <p className="text-xs text-muted-foreground">
                                        Pegawai aktif dapat ditugaskan untuk
                                        melayani kunjungan dan janji temu.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </section>

                    {/* Layanan yang Ditangani */}
                    <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                        <div className="mb-4">
                            <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                <ClipboardList className="h-4 w-4 text-primary" />
                                Layanan yang Ditangani
                            </h2>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                Pilih satu atau beberapa layanan yang menjadi
                                tanggung jawab pegawai ini.
                            </p>
                        </div>

                        {services.length === 0 ? (
                            <div className="neo-sunken rounded-xl border border-border bg-card p-4 text-center">
                                <p className="text-xs text-muted-foreground">
                                    Belum ada master data layanan aktif.
                                    Tambahkan layanan pada menu Manajemen
                                    Layanan.
                                </p>
                            </div>
                        ) : (
                            <div className="grid gap-3 sm:grid-cols-2">
                                {services.map((svc) => {
                                    const isChecked = data.services.includes(
                                        svc.id,
                                    );

                                    return (
                                        <label
                                            key={svc.id}
                                            htmlFor={`service-${svc.id}`}
                                            className={`flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition-colors ${
                                                isChecked
                                                    ? 'neo-sunken border-primary/40 bg-primary/5'
                                                    : 'neo-subtle border-border bg-card hover:bg-muted/10'
                                            }`}
                                        >
                                            <Checkbox
                                                id={`service-${svc.id}`}
                                                checked={isChecked}
                                                onCheckedChange={(checked) =>
                                                    handleServiceToggle(
                                                        svc.id,
                                                        Boolean(checked),
                                                    )
                                                }
                                                className="mt-0.5"
                                            />
                                            <div className="space-y-0.5 leading-none">
                                                <p className="text-sm font-semibold text-foreground">
                                                    {svc.name}
                                                </p>
                                                <p className="font-mono text-xs text-muted-foreground">
                                                    {svc.code}
                                                </p>
                                            </div>
                                        </label>
                                    );
                                })}
                            </div>
                        )}
                        <InputError message={errors.services} />
                    </section>

                    {/* Submit Actions */}
                    <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                        <Link
                            href={`/staff/${staff.id}`}
                            className="neo-raised active:neo-recessed inline-flex h-11 items-center justify-center rounded-xl border border-border bg-card px-5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground"
                        >
                            Kembali
                        </Link>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="neo-raised active:neo-recessed h-11 rounded-xl bg-primary px-6 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary/90"
                        >
                            {processing ? (
                                <Spinner className="mr-2 h-4 w-4" />
                            ) : (
                                <UserPen className="mr-2 h-4 w-4" />
                            )}
                            {processing ? 'Menyimpan...' : 'Perbarui Pegawai'}
                        </Button>
                    </div>
                </form>
            </main>
        </AdminDashboardLayout>
    );
}
