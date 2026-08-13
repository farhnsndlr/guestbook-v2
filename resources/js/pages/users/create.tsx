import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, UserPlus } from 'lucide-react';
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

type StaffOption = {
    id: string;
    name: string;
    email?: string;
    position?: { id: string; name: string } | null;
};

type Props = {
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

export default function UserCreate({
    staffOptions,
    roleOptions,
    layout_variant,
}: Props) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
        role: 'Registered Visitor',
        staff_id: '',
    });

    const isStaff = data.role === 'Staff';

    const handleRoleChange = (v: string) => {
        setData((d) => ({ ...d, role: v, staff_id: '' }));
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (isStaff && !data.staff_id) {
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

            <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <section className="rounded-xl border border-white/40 bg-[#f0f2f5] px-4 py-4 neo-raised">
                    <div className="flex items-center gap-3">
                        <Link
                            href="/users"
                            aria-label="Kembali ke Manajemen Pengguna"
                            className="neo-raised active:neo-recessed flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-white/40 bg-[#f0f2f5] text-[#404751] hover:text-[#067ac1]"
                        >
                            <ArrowLeft className="h-4 w-4" />
                        </Link>
                        <div className="min-w-0 flex-1">
                            <h1 className="text-2xl font-bold tracking-tight text-[#0d1c2e]">
                                Tambah Pengguna
                            </h1>
                            <p className="mt-0.5 text-sm text-[#404751]">
                                Tambahkan akun pengguna dan tentukan aksesnya.
                            </p>
                        </div>
                    </div>
                </section>

                <form
                    onSubmit={handleSubmit}
                    className="flex flex-col gap-4"
                    noValidate
                >
                    <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-[#0d1c2e]">
                            <UserPlus className="h-4 w-4 text-[#067ac1]" />
                            Informasi Akun
                        </h2>

                        <div className="flex flex-col gap-4">
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="name"
                                    className="text-sm font-semibold text-[#404751]"
                                >
                                    Nama Lengkap <span className="text-red-500">*</span>
                                </Label>
                                <Input
                                    id="name"
                                    type="text"
                                    value={data.name}
                                    onChange={(e) => setData('name', e.target.value)}
                                    aria-invalid={Boolean(errors.name)}
                                    className="h-11 w-full rounded-xl border border-white/40 bg-[#f0f2f5] text-sm text-[#0d1c2e] placeholder:text-[#404751]/50"
                                />
                                <InputError message={errors.name} />
                            </div>

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="email"
                                    className="text-sm font-semibold text-[#404751]"
                                >
                                    Email <span className="text-red-500">*</span>
                                </Label>
                                <Input
                                    id="email"
                                    type="email"
                                    value={data.email}
                                    onChange={(e) => setData('email', e.target.value)}
                                    aria-invalid={Boolean(errors.email)}
                                    className="h-11 w-full rounded-xl border border-white/40 bg-[#f0f2f5] text-sm text-[#0d1c2e] placeholder:text-[#404751]/50"
                                />
                                <InputError message={errors.email} />
                            </div>

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="password"
                                    className="text-sm font-semibold text-[#404751]"
                                >
                                    Password <span className="text-red-500">*</span>
                                </Label>
                                <div className="rounded-xl border border-white/40 bg-[#f0f2f5]">
                                    <PasswordInput
                                        id="password"
                                        value={data.password}
                                        onChange={(e) =>
                                            setData('password', e.target.value)
                                        }
                                        autoComplete="new-password"
                                        aria-invalid={Boolean(errors.password)}
                                        className="w-full"
                                    />
                                </div>
                                <InputError message={errors.password} />
                            </div>

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="password_confirmation"
                                    className="text-sm font-semibold text-[#404751]"
                                >
                                    Konfirmasi Password <span className="text-red-500">*</span>
                                </Label>
                                <div className="rounded-xl border border-white/40 bg-[#f0f2f5]">
                                    <PasswordInput
                                        id="password_confirmation"
                                        value={data.password_confirmation}
                                        onChange={(e) =>
                                            setData('password_confirmation', e.target.value)
                                        }
                                        autoComplete="new-password"
                                        aria-invalid={Boolean(errors.password_confirmation)}
                                        className="w-full"
                                    />
                                </div>
                                <InputError message={errors.password_confirmation} />
                            </div>

                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="role"
                                    className="text-sm font-semibold text-[#404751]"
                                >
                                    Peran <span className="text-red-500">*</span>
                                </Label>
                                <Select
                                    value={data.role}
                                    onValueChange={handleRoleChange}
                                >
                                    <SelectTrigger
                                        id="role"
                                        className="h-11 w-full rounded-xl border border-white/40 bg-[#f0f2f5] text-sm"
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
                        </div>
                    </section>

                    {isStaff && (
                        <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                            <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-[#0d1c2e]">
                                <UserPlus className="h-4 w-4 text-[#067ac1]" />
                                Profil Pegawai
                            </h2>
                            <div className="space-y-1.5">
                                <Label
                                    htmlFor="staff_id"
                                    className="text-sm font-semibold text-[#404751]"
                                >
                                    Pilih Profil Pegawai <span className="text-red-500">*</span>
                                </Label>
                                <Select
                                    value={data.staff_id}
                                    onValueChange={(v) => setData('staff_id', v)}
                                >
                                    <SelectTrigger
                                        id="staff_id"
                                        className="h-11 w-full rounded-xl border border-white/40 bg-[#f0f2f5] text-sm"
                                    >
                                        <SelectValue placeholder="Pilih profil pegawai..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {staffOptions.map((s) => (
                                            <SelectItem key={s.id} value={s.id}>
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
                        </section>
                    )}

                    <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                        <Link
                            href="/users"
                            className="neo-raised active:neo-recessed inline-flex h-11 items-center justify-center rounded-xl border border-white/40 bg-[#f0f2f5] px-5 text-sm font-medium text-[#404751]"
                        >
                            Kembali
                        </Link>
                        <Button
                            type="submit"
                            disabled={processing || (isStaff && !data.staff_id)}
                            className="neo-raised active:neo-recessed h-11 rounded-xl bg-[#067ac1] px-5 text-sm font-medium text-white hover:bg-[#067ac1]/90 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {processing ? (
                                <Spinner className="mr-2 h-4 w-4" />
                            ) : (
                                <UserPlus className="mr-2 h-4 w-4" />
                            )}
                            {processing ? 'Menambahkan...' : 'Tambah Pengguna'}
                        </Button>
                    </div>
                </form>
            </main>
        </AdminDashboardLayout>
    );
}
