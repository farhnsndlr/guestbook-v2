import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Building2, UserPen } from 'lucide-react';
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
import { Textarea } from '@/components/ui/textarea';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { Position, User } from '@/types';

type StaffOption = {
    id: string;
    name: string;
    email?: string;
    position?: { id: string; name: string } | null;
    user_id?: number | null;
};

type Props = {
    user: User & {
        staff?: {
            id: string;
            position_id?: string | null;
            name: string;
            email?: string;
            phone?: string | null;
            position?: { id: string; name: string; code?: string } | null;
        } | null;
        visitor?: {
            id: string;
            name: string;
            phone?: string | null;
            email?: string | null;
            address?: string | null;
            institution_name?: string | null;
            gender?: string | null;
        } | null;
    };
    current_role: string;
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

export default function UserEdit({
    user,
    current_role,
    staffOptions = [],
    positions = [],
    roleOptions,
    layout_variant,
}: Props) {
    const [staffInputMode, setStaffInputMode] = useState<'manual' | 'existing'>(
        'manual',
    );

    const { data, setData, put, processing, errors, setError, clearErrors } =
        useForm({
            name: user.name,
            email: user.email,
            role: current_role,
            staff_id: user.staff?.id ?? '',
            password: '',
            password_confirmation: '',
            position_id: user.staff?.position_id ?? '',
            phone: user.staff?.phone ?? user.visitor?.phone ?? '',
            address: user.visitor?.address ?? '',
            institution_name: user.visitor?.institution_name ?? '',
            gender: user.visitor?.gender ?? '',
        });

    const isStaff =
        data.role === 'Staff' || data.role === 'Sekretaris Pimpinan';
    const isVisitor = data.role === 'Registered Visitor';
    const isAdminTarget = current_role === 'Administrator';
    const defaultSecretaryPositionId =
        positions.find((p) => p.name === 'Sekretaris Pimpinan')?.id ?? '';

    const handleRoleChange = (v: string) => {
        setData((d) => ({
            ...d,
            role: v,
            position_id:
                v === 'Sekretaris Pimpinan' && !d.position_id
                    ? defaultSecretaryPositionId
                    : d.position_id,
        }));
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        clearErrors();

        if (data.phone && /[^0-9]/.test(data.phone)) {
            setError('phone', 'Nomor telepon hanya boleh berisi angka (0–9).');

            return;
        }

        if (
            isStaff &&
            !user.staff &&
            staffInputMode === 'existing' &&
            !data.staff_id
        ) {
            setError('staff_id', 'Pilih profil pegawai yang akan dihubungkan.');

            return;
        }

        if (
            isStaff &&
            (Boolean(user.staff) || staffInputMode === 'manual') &&
            !data.position_id
        ) {
            setError('position_id', 'Jabatan wajib dipilih.');

            return;
        }

        put(`/users/${user.id}`, {
            onSuccess: () => {
                toast.success('Data pengguna berhasil diperbarui.');
            },
            onError: () => {
                toast.error('Periksa kembali formulir yang diisi.');
            },
        });
    };

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title={`Ubah Pengguna - ${user.name}`} />

            <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex items-center gap-3.5">
                        <Link
                            href={`/users/${user.id}`}
                            aria-label="Kembali ke Detail Pengguna"
                            className="neo-raised active:neo-recessed flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground transition-colors hover:text-primary"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <div className="min-w-0 flex-1">
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Ubah Pengguna
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                Perbarui data akun, hak akses, dan profil{' '}
                                {user.name}.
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
                            <UserPen className="h-4 w-4 text-primary" />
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
                                    disabled={isAdminTarget}
                                >
                                    <SelectTrigger
                                        id="role"
                                        className="h-11 w-full rounded-xl border border-border bg-card text-sm disabled:cursor-not-allowed disabled:opacity-60"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {roleOptions
                                            .filter(
                                                (r) =>
                                                    !isAdminTarget ||
                                                    r === 'Administrator',
                                            )
                                            .map((r) => (
                                                <SelectItem key={r} value={r}>
                                                    {roleLabels[r] ?? r}
                                                </SelectItem>
                                            ))}
                                    </SelectContent>
                                </Select>
                                {isAdminTarget && (
                                    <p className="text-xs text-muted-foreground/70">
                                        Peran Administrator tidak dapat diubah
                                        demi menjaga integritas sistem.
                                    </p>
                                )}
                                <InputError message={errors.role} />
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label
                                        htmlFor="password"
                                        className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                    >
                                        Kata Sandi Baru{' '}
                                        <span className="text-xs font-normal text-muted-foreground/70">
                                            (Opsional)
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
                                            placeholder="Kosongkan jika tidak diubah"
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
                                        Konfirmasi Kata Sandi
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
                                            placeholder="Ulangi kata sandi baru"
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
                                    Profil &amp; Tim Pegawai
                                </h2>

                                {!user.staff && staffOptions.length > 0 && (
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
                                            Buat Profil Baru
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                setStaffInputMode('existing')
                                            }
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

                            {!user.staff &&
                            staffInputMode === 'existing' &&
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
                                        onValueChange={(v) => {
                                            setData('staff_id', v);
                                            clearErrors('staff_id');
                                        }}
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

                    {isVisitor && (
                        <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                            <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                                <Building2 className="h-4 w-4 text-primary" />
                                Profil Pengunjung
                            </h2>

                            <div className="grid gap-4 sm:grid-cols-2">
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

                                <div className="space-y-1.5">
                                    <Label
                                        htmlFor="gender"
                                        className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                    >
                                        Jenis Kelamin
                                    </Label>
                                    <Select
                                        value={data.gender}
                                        onValueChange={(v) =>
                                            setData('gender', v)
                                        }
                                    >
                                        <SelectTrigger
                                            id="gender"
                                            className="h-11 w-full rounded-xl border border-border bg-card text-sm"
                                        >
                                            <SelectValue placeholder="Pilih Jenis Kelamin..." />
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
                                    <Label
                                        htmlFor="institution_name"
                                        className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                    >
                                        Instansi / Lembaga
                                    </Label>
                                    <Input
                                        id="institution_name"
                                        type="text"
                                        placeholder="Nama instansi atau institusi"
                                        value={data.institution_name}
                                        onChange={(e) =>
                                            setData(
                                                'institution_name',
                                                e.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.institution_name,
                                        )}
                                        className="h-11 w-full rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60"
                                    />
                                    <InputError
                                        message={errors.institution_name}
                                    />
                                </div>

                                <div className="space-y-1.5 sm:col-span-2">
                                    <Label
                                        htmlFor="address"
                                        className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                    >
                                        Alamat
                                    </Label>
                                    <Textarea
                                        id="address"
                                        placeholder="Alamat domisili atau instansi"
                                        value={data.address}
                                        onChange={(e) =>
                                            setData('address', e.target.value)
                                        }
                                        aria-invalid={Boolean(errors.address)}
                                        className="min-h-[80px] w-full rounded-xl border border-border bg-card text-sm text-foreground placeholder:text-muted-foreground/60"
                                    />
                                    <InputError message={errors.address} />
                                </div>
                            </div>
                        </section>
                    )}

                    <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                        <Link
                            href={`/users/${user.id}`}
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
                                <UserPen className="mr-2 h-4 w-4" />
                            )}
                            {processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                        </Button>
                    </div>
                </form>
            </main>
        </AdminDashboardLayout>
    );
}
