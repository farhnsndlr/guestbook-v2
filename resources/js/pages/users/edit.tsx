import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Building2, UserPen } from 'lucide-react';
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
import type { User } from '@/types';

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
            name: string;
            email?: string;
            phone?: string | null;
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
    roleOptions: string[];
    layout_variant: 'admin' | 'staff';
};

const roleLabels: Record<string, string> = {
    Administrator: 'Administrator',
    'Front Office': 'Front Office',
    Staff: 'Pegawai',
    'Registered Visitor': 'Pengunjung',
};

export default function UserEdit({
    user,
    current_role,
    staffOptions,
    roleOptions,
    layout_variant,
}: Props) {
    const { data, setData, put, processing, errors, setError, clearErrors } = useForm({
        name: user.name,
        email: user.email,
        role: current_role,
        staff_id: user.staff?.id ?? '',
        password: '',
        password_confirmation: '',
        phone: user.staff?.phone ?? user.visitor?.phone ?? '',
        address: user.visitor?.address ?? '',
        institution_name: user.visitor?.institution_name ?? '',
        gender: user.visitor?.gender ?? '',
    });

    const isStaff = data.role === 'Staff';
    const hasProfile = user.staff != null || user.visitor != null;
    const genderLabel = (g: string | null) =>
        g === 'L' ? 'Laki-laki' : g === 'P' ? 'Perempuan' : '';
    const isAdminTarget = current_role === 'Administrator';

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        clearErrors();

        if (data.phone && /[^0-9]/.test(data.phone)) {
            setError('phone', 'Nomor telepon hanya boleh berisi angka (0–9).');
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
            <Head title={`Ubah ${user.name}`} />

            <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <section className="neo-raised rounded-xl border border-border bg-card px-4 py-4">
                    <div className="flex items-center gap-3">
                        <Link
                            href={`/users/${user.id}`}
                            aria-label="Kembali ke Detail Pengguna"
                            className="neo-raised active:neo-recessed flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-border bg-card text-muted-foreground hover:text-primary"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <div className="min-w-0 flex-1">
                            <h1 className="truncate text-lg font-semibold text-foreground">
                                Ubah Pengguna
                            </h1>
                            <p className="truncate text-xs text-muted-foreground">
                                {user.email}
                            </p>
                        </div>
                    </div>
                </section>

                <form
                    onSubmit={handleSubmit}
                    className="flex flex-col gap-4"
                    noValidate
                >
                    <section className="neo-raised rounded-xl border border-border bg-card p-5">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                            <UserPen className="h-4 w-4 text-primary" />
                            Informasi Akun
                        </h2>

                        <div className="flex flex-col gap-4">
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="name"
                                    className="text-sm font-semibold text-muted-foreground"
                                >
                                    Nama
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
                                    className="text-sm font-semibold text-muted-foreground"
                                >
                                    Email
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
                                    className="text-sm font-semibold text-muted-foreground"
                                >
                                    Role
                                </Label>
                                <Select
                                    value={data.role}
                                    onValueChange={(v) => setData('role', v)}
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
                                        Role Administrator tidak dapat diubah.
                                    </p>
                                )}
                                <InputError message={errors.role} />
                            </div>

                            {isStaff && (
                                <div className="space-y-1.5">
                                    <Label
                                        htmlFor="staff_id"
                                        className="text-sm font-semibold text-muted-foreground"
                                    >
                                        Profil Pegawai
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
                            )}

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="password"
                                    className="text-sm font-semibold text-muted-foreground"
                                >
                                    Password Baru{' '}
                                    <span className="font-normal text-muted-foreground/70">
                                        (Opsional)
                                    </span>
                                </Label>
                                <div className="rounded-xl border border-border bg-card">
                                    <PasswordInput
                                        id="password"
                                        value={data.password}
                                        onChange={(e) =>
                                            setData('password', e.target.value)
                                        }
                                        autoComplete="new-password"
                                        placeholder="Biarkan kosong untuk mempertahankan password"
                                        aria-invalid={Boolean(errors.password)}
                                        className="w-full"
                                    />
                                </div>
                                <InputError message={errors.password} />
                            </div>

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="password_confirmation"
                                    className="text-sm font-semibold text-muted-foreground"
                                >
                                    Konfirmasi Password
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
                                        placeholder="Konfirmasi password baru"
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
                    </section>

                    {hasProfile && (
                        <section className="neo-raised rounded-xl border border-border bg-card p-5">
                            <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                                <Building2 className="h-4 w-4 text-primary" />
                                Informasi Pribadi
                            </h2>

                            <div className="flex flex-col gap-4">
                                {isStaff ? (
                                    <>
                                        <p className="text-xs text-muted-foreground/70">
                                            Data pegawai (nama, email, nomor telepon)
                                            merupakan data master dan dikelola pada menu{' '}
                                            <Link
                                                href={`/staff/${user.staff?.id}/edit`}
                                                className="font-medium text-primary hover:underline"
                                            >
                                                Master Data Pegawai
                                            </Link>
                                            .
                                        </p>
                                        <div className="rounded-lg border border-border bg-card px-4 py-3 text-sm text-muted-foreground neo-sunken">
                                            {user.staff?.name}
                                            {user.staff?.email ? ` — ${user.staff.email}` : ''}
                                        </div>
                                    </>
                                ) : (
                                    <>
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="space-y-1.5">
                                                <Label
                                                    htmlFor="phone"
                                                    className="text-sm font-semibold text-muted-foreground"
                                                >
                                                    Nomor Telepon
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
                                                    className="text-sm font-semibold text-muted-foreground"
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
                                                        <SelectValue
                                                            placeholder={
                                                                genderLabel(
                                                                    user.visitor
                                                                        ?.gender ??
                                                                        null,
                                                                ) || 'Pilih...'
                                                            }
                                                        />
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
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label
                                                htmlFor="institution_name"
                                                className="text-sm font-semibold text-muted-foreground"
                                            >
                                                Instansi / Institusi
                                            </Label>
                                            <Input
                                                id="institution_name"
                                                type="text"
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

                                        <div className="space-y-1.5">
                                            <Label
                                                htmlFor="address"
                                                className="text-sm font-semibold text-muted-foreground"
                                            >
                                                Alamat
                                            </Label>
                                            <textarea
                                                id="address"
                                                rows={3}
                                                value={data.address}
                                                onChange={(e) =>
                                                    setData('address', e.target.value)
                                                }
                                                aria-invalid={Boolean(errors.address)}
                                                className="h-auto w-full resize-none rounded-xl border border-border bg-card px-4 py-3 text-sm text-foreground placeholder:text-muted-foreground/60 focus:outline-none focus:ring-2 focus:ring-ring"
                                            />
                                            <InputError message={errors.address} />
                                        </div>
                                    </>
                                )}

                                <div className="rounded-lg border border-border bg-card px-4 py-3 text-xs text-muted-foreground/70 neo-sunken">
                                    Nomor identitas dan foto profil tidak dapat diubah
                                    melalui Manajemen Pengguna.
                                </div>
                            </div>
                        </section>
                    )}

                    <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                        <Link
                            href={`/users/${user.id}`}
                            className="neo-raised active:neo-recessed inline-flex h-11 items-center justify-center rounded-xl border border-border bg-card px-5 text-sm font-medium text-muted-foreground hover:text-foreground"
                        >
                            Batal
                        </Link>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="neo-raised active:neo-recessed h-11 rounded-xl bg-primary px-5 text-sm font-medium text-primary-foreground hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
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
