import { Form, Head, Link, usePage } from '@inertiajs/react';
import { Mail, ShieldAlert, UserPen } from 'lucide-react';
import ProfileController from '@/actions/App/Http/Controllers/Settings/ProfileController';
import DeleteUser from '@/components/delete-user';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { send } from '@/routes/verification';
import type { Auth } from '@/types';

type Props = {
    mustVerifyEmail: boolean;
    status?: string;
    layout_variant: 'admin' | 'staff';
};

export default function Profile({ mustVerifyEmail, status, layout_variant }: Props) {
    const { auth } = usePage<{ auth: Auth }>().props;
    const user = auth.user;
    const initials = (user.name ?? '')
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0]?.toUpperCase() ?? '')
        .join('');

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Profil" />

            <main className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-4">
                <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                    <div className="flex flex-col gap-3">
                        <h1 className="text-2xl font-bold tracking-tight text-[#0d1c2e]">
                            Profil
                        </h1>
                        <p className="text-sm text-[#404751]">
                            Kelola informasi akun dan keamanan Anda.
                        </p>
                        <div className="mt-2 flex flex-col gap-3 sm:flex-row sm:items-center sm:gap-4">
                            <div className="flex h-14 w-14 shrink-0 items-center justify-center rounded-full border border-white/40 bg-[#f0f2f5] text-lg font-semibold text-[#067ac1] neo-sunken">
                                {initials || 'U'}
                            </div>
                            <div className="min-w-0">
                                <p className="truncate font-semibold text-[#0d1c2e]">
                                    {user.name}
                                </p>
                                <p className="truncate text-sm text-[#404751]">
                                    {user.email}
                                </p>
                                {user.roles?.[0] && (
                                    <span className="mt-1 inline-flex shrink-0 items-center rounded-full border border-white/40 bg-[#f0f2f5] px-2.5 py-1 text-xs font-medium text-[#404751]">
                                        {user.roles[0]}
                                    </span>
                                )}
                            </div>
                        </div>
                    </div>
                </section>

                <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                    <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-[#0d1c2e]">
                        <UserPen className="h-4 w-4 text-[#067ac1]" />
                        Informasi Pribadi
                    </h2>

                    <Form
                        {...ProfileController.update.form()}
                        options={{ preserveScroll: true }}
                        className="flex flex-col gap-4"
                    >
                        {({ processing, errors }) => (
                            <>
                                <div className="space-y-1.5">
                                    <Label
                                        htmlFor="name"
                                        className="text-sm font-semibold text-[#404751]"
                                    >
                                        Nama Lengkap{' '}
                                        <span className="text-red-500">*</span>
                                    </Label>
                                    <Input
                                        id="name"
                                        name="name"
                                        defaultValue={user.name}
                                        autoComplete="name"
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
                                        name="email"
                                        defaultValue={user.email}
                                        autoComplete="username"
                                        aria-invalid={Boolean(errors.email)}
                                        className="h-11 w-full rounded-xl border border-white/40 bg-[#f0f2f5] text-sm text-[#0d1c2e] placeholder:text-[#404751]/50"
                                    />
                                    <InputError message={errors.email} />
                                </div>

                                {mustVerifyEmail && user.email_verified_at === null && (
                                    <div className="rounded-lg border border-white/40 bg-[#f0f2f5] px-4 py-3 text-sm neo-sunken">
                                        <div className="flex items-start gap-2">
                                            <ShieldAlert className="mt-0.5 h-4 w-4 shrink-0 text-amber-600" />
                                            <div>
                                                <p className="text-amber-800">
                                                    Alamat email Anda belum
                                                    diverifikasi.
                                                </p>
                                                <Link
                                                    href={send()}
                                                    method="post"
                                                    as="button"
                                                    className="mt-1 font-semibold text-[#067ac1] underline underline-offset-2 hover:text-[#067ac1]/80"
                                                >
                                                    Kirim ulang email verifikasi
                                                </Link>
                                                {status ===
                                                    'verification-link-sent' && (
                                                    <p className="mt-2 font-medium text-green-700">
                                                        Tautan verifikasi baru
                                                        telah dikirim ke alamat
                                                        email Anda.
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                )}

                                <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                        className="neo-raised active:neo-recessed h-11 rounded-xl bg-[#067ac1] px-5 text-sm font-medium text-white hover:bg-[#067ac1]/90 disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        {processing ? (
                                            <Spinner className="mr-2 h-4 w-4" />
                                        ) : (
                                            <UserPen className="mr-2 h-4 w-4" />
                                        )}
                                        {processing
                                            ? 'Menyimpan...'
                                            : 'Simpan Perubahan'}
                                    </Button>
                                </div>
                            </>
                        )}
                    </Form>
                </section>

                <DeleteUser />
            </main>
        </AdminDashboardLayout>
    );
}
