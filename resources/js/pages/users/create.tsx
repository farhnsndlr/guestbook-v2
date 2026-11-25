import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, UserPlus, Building2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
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
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { Position } from '@/types';

type StaffOption = {
    id: string;
    name: string;
    email?: string;
    position?: { id: string; name: string } | null;
};

type Props = {
    staffOptions: StaffOption[];
    positions?: Position[];
    roleOptions: string[];
    layout_variant: 'admin' | 'staff';
};

const roleLabels: Record<string, string> = {
    Administrator: 'Administrator',
    'Front Office': 'Front Office',
    Staff: 'Pegawai',
    'Registered Visitor': 'Pengunjung',
    'Sekretaris Pimpinan': 'Sekretaris Pimpinan',
};

export default function UserCreate({
    staffOptions = [],
    positions = [],
    roleOptions,
    layout_variant,
}: Props) {
    const [staffInputMode, setStaffInputMode] = useState<'manual' | 'existing'>(
        'manual',
    );

    const { data, setData, post, processing, errors, setError, clearErrors } =
        useForm({
            name: '',
            email: '',
            password: '',
            password_confirmation: '',
            role: 'Registered Visitor',
            staff_id: '',
            position_id: '',
            phone: '',
        });

    const isStaff =
        data.role === 'Staff' || data.role === 'Sekretaris Pimpinan';

    const defaultSecretaryPositionId =
        positions.find((p) => p.name === 'Sekretaris Pimpinan')?.id ?? '';

    const handleRoleChange = (v: string) => {
        setData((d) => ({
            ...d,
            role: v,
            staff_id: '',
            position_id:
                v === 'Sekretaris Pimpinan' ? defaultSecretaryPositionId : '',
            phone: '',
        }));
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        clearErrors();

        if (data.phone && /[^0-9]/.test(data.phone)) {
            setError('phone', 'Nomor telepon hanya boleh berisi angka (0–9).');

            return;
        }

        if (isStaff && staffInputMode === 'existing' && !data.staff_id) {
            setError('staff_id', 'Pilih profil pegawai yang akan dihubungkan.');

            return;
        }

        if (isStaff && staffInputMode === 'manual' && !data.position_id) {
            setError('position_id', 'Jabatan wajib dipilih.');

            return;
        }

        post('/users', {
            onSuccess: () => {
                toast.success('Pengguna berhasil dibuat.');
            },
            onError: () => {
                toast.error('Periksa kembali formulir yang diisi.');
            },
        });
    };

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Tambah Pengguna" />

            <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex items-center gap-3.5">
                        <Link
                            href="/users"
                            aria-label="Kembali ke Manajemen Pengguna"
                            className="neo-raised active:neo-recessed flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground transition-colors hover:text-primary"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <div className="min-w-0 flex-1">
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Tambah Pengguna
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                Tambahkan akun pengguna dan tentukan hak akses
                                sistem Ditdaya.
                            </p>
                        </div>
                    </div>
                </section>

                <form
                    onSubmit={handleSubmit}
                    className="flex flex-col gap-5"
                    noValidate
                >
                    <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                            <UserPlus className="h-4 w-4 text-primary" />
                            Informasi Akun
                        </h2>

                        <div className="flex flex-col gap-4">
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
                                    placeholder="Masukkan nama lengkap pengguna"
                                    value={data.name}
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                    aria-invalid={Boolean(errors.name)}
                                    className="h-11 w-full rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60"
                                />
                                <InputError message={errors.name} />
                            </div>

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

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="role"
                                    className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    Peran / Hak Akses{' '}
                                    <span className="text-destructive">*</span>
                                </Label>
                                <Select
                                    value={data.role}
                                    onValueChange={handleRoleChange}
                                >
                                    <SelectTrigger
                                        id="role"
                                        className="h-11 w-full rounded-xl border border-border bg-card text-sm"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {roleOptions.map((r) => (
                                            <SelectItem key={r} value={r}>
                                                {roleLabels[r] ?? r}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.role} />
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label
                                        htmlFor="password"
                                        className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                    >
                                        Kata Sandi{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <div className="rounded-xl border border-border bg-card">
                                        <PasswordInput
                                            id="password"
                                            value={data.password}
                                            onChange={(e) =>
                                                setData(
                                                    'password',
                                                    e.target.value,
                                                )
                                            }
                                            autoComplete="new-password"
                                            placeholder="Minimal 8 karakter"
                                            aria-invalid={Boolean(
                                                errors.password,
                                            )}
                                            className="w-full"
                                        />
                                    </div>
                                    <InputError message={errors.password} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label
                                        htmlFor="password_confirmation"
                                        className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                    >
                                        Konfirmasi Kata Sandi{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <div className="rounded-xl border border-border bg-card">
                                        <PasswordInput
                                            id="password_confirmation"
                                            value={data.password_confirmation}
                                            onChange={(e) =>
                                                setData(
                                                    'password_confirmation',
                                                    e.target.value,
                                                )
                                            }
                                            autoComplete="new-password"
                                            placeholder="Ulangi kata sandi"
                                            aria-invalid={Boolean(
                                                errors.password_confirmation,
                                            )}
                                            className="w-full"
                                        />
                                    </div>
                                    <InputError
                                        message={errors.password_confirmation}
                                    />
                                </div>
                            </div>
                        </div>
                    </section>

                    {isStaff && (
                        <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                            <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                    <Building2 className="h-4 w-4 text-primary" />
                                    Profil Pegawai
                                </h2>

                                {staffOptions.length > 0 && (
                                    <div className="neo-sunken flex items-center gap-2 rounded-lg bg-muted/40 p-1">
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setStaffInputMode('manual');
                                                setData('staff_id', '');
                                            }}
                                            className={`rounded-md px-2.5 py-1 text-xs font-medium transition-colors ${
                                                staffInputMode === 'manual'
                                                    ? 'bg-card font-semibold text-primary shadow-xs'
                                                    : 'text-muted-foreground hover:text-foreground'
                                            }`}
                                        >
                                            Input Manual
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setStaffInputMode('existing');
                                            }}
                                            className={`rounded-md px-2.5 py-1 text-xs font-medium transition-colors ${
                                                staffInputMode === 'existing'
                                                    ? 'bg-card font-semibold text-primary shadow-xs'
                                                    : 'text-muted-foreground hover:text-foreground'
                                            }`}
                                        >
                                            Pilih Profil Tersedia
                                        </button>
                                    </div>
                                )}
                            </div>

                            {staffInputMode === 'existing' &&
                            staffOptions.length > 0 ? (
                                <div className="space-y-1.5">
                                    <Label
                                        htmlFor="staff_id"
                                        className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                    >
                                        Pilih Profil Pegawai{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <Select
                                        value={data.staff_id}
                                        onValueChange={(v) =>
                                            setData('staff_id', v)
                                        }
                                    >
                                        <SelectTrigger
                                            id="staff_id"
                                            className="h-11 w-full rounded-xl border border-border bg-card text-sm"
                                        >
                                            <SelectValue placeholder="Pilih profil pegawai..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {staffOptions.map((s) => (
                                                <SelectItem
                                                    key={s.id}
                                                    value={s.id}
                                                >
                                                    {s.name}
                                                    {s.position?.name
                                                        ? ` — ${s.position.name}`
                                                        : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.staff_id} />
                                </div>
                            ) : (
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-1.5 sm:col-span-2">
                                        <Label
                                            htmlFor="position_id"
                                            className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                        >
                                            Jabatan{' '}
                                            <span className="text-destructive">
                                                *
                                            </span>
                                        </Label>
                                        <Select
                                            value={data.position_id}
                                            onValueChange={(v) => {
                                                setData('position_id', v);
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
                                                    <SelectItem
                                                        key={p.id}
                                                        value={p.id}
                                                    >
                                                        {p.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.position_id}
                                        />
                                    </div>

                                    <div className="space-y-1.5 sm:col-span-2">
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
                                </div>
                            )}
                        </section>
                    )}

                    <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                        <Link
                            href="/users"
                            className="neo-raised active:neo-recessed inline-flex h-11 items-center justify-center rounded-xl border border-border bg-card px-5 text-sm font-medium text-muted-foreground transition-colors hover:text-foreground"
                        >
                            Kembali
                        </Link>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="neo-raised active:neo-recessed h-11 rounded-xl bg-primary px-6 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90"
                        >
                            {processing ? (
                                <Spinner className="mr-2 h-4 w-4" />
                            ) : (
                                <UserPlus className="mr-2 h-4 w-4" />
                            )}
                            {processing ? 'Menyimpan...' : 'Tambah Pengguna'}
                        </Button>
                    </div>
                </form>
            </main>
        </AdminDashboardLayout>
    );
}
