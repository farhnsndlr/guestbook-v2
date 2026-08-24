import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Building2, UserCog, UserPen } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { User } from '@/types';
import { cn } from '@/lib/utils';

type StaffOption = {
    id: string;
    name: string;
    email?: string;
    position?: { id: string; name: string } | null;
    user_id?: number | null;
};

type Props = {
    user: User & {
        staff?: { id: string; name: string; email?: string } | null;
        visitor?: { id: string; name: string } | null;
    };
    current_role: string;
    staffOptions: StaffOption[];
    roleOptions: string[];
    can: { manage: boolean; visitor_edit: boolean };
    layout_variant: 'admin' | 'staff';
};

const roleLabels: Record<string, string> = {
    Administrator: 'Administrator',
    'Front Office': 'Front Office',
    Staff: 'Pegawai',
    'Registered Visitor': 'Pengunjung',
};

export default function UserShow({ user, current_role, staffOptions, roleOptions, can, layout_variant }: Props) {
    const [role, setRole] = useState<string>(current_role === 'Staff' || current_role === 'Front Office' ? current_role : '');
    const [staffId, setStaffId] = useState<string>(user.staff?.id ?? '');
    const [confirmOpen, setConfirmOpen] = useState(false);

    const isAdmin = current_role === 'Administrator';
    const isStaffTarget = role === 'Staff';
    const isUnchanged = role === '' || role === current_role;

    const { data, setData, post, processing, errors, clearErrors } = useForm<{
        role: string;
        staff_id?: string;
    }>({ role: '', staff_id: '' });

    const submit = () => {
        setData('role', role);
        setData('staff_id', isStaffTarget ? staffId : '');
        post(`/users/${user.id}/role`, {
            onSuccess: () => {
                setConfirmOpen(false);
                clearErrors();
            },
        });
    };

    const confirmLabel = isStaffTarget ? 'Enroll sebagai Staff' : 'Ubah Peran';

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title={`Kelola ${user.name}`} />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                <section className="rounded-xl border border-white/40 bg-[#f0f2f5] px-4 py-4 neo-raised">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-3 min-w-0 flex-1">
                            <Link
                                href="/users"
                                aria-label="Kembali ke Manajemen Pengguna"
                                className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-white/40 bg-[#f0f2f5] text-[#404751] neo-raised active:neo-recessed hover:text-[#067ac1]"
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                            <div className="min-w-0 flex-1">
                                <h1 className="break-words text-lg font-semibold text-[#0d1c2e]">{user.name}</h1>
                                <p className="break-words text-xs text-[#404751]">{user.email}</p>
                            </div>
                            <span className="inline-flex shrink-0 items-center rounded-full border border-white/40 bg-[#f0f2f5] px-2.5 py-1 text-xs font-medium text-[#404751]">
                                {roleLabels[current_role] ?? current_role}
                            </span>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {can.manage && (
                                <Link
                                    href={`/users/${user.id}/edit`}
                                    className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-lg bg-[#067ac1] px-3 text-xs font-medium text-white neo-raised active:neo-recessed"
                                >
                                    <UserPen className="h-3.5 w-3.5" />
                                    Ubah Data
                                </Link>
                            )}
                            {can.visitor_edit && user.visitor && (
                                <Link
                                    href={`/visitors/${user.visitor.id}/edit`}
                                    className="inline-flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-lg border border-white/40 bg-[#f0f2f5] px-3 text-xs font-medium text-[#404751] neo-raised active:neo-recessed"
                                >
                                    <UserCog className="h-3.5 w-3.5" />
                                    Profil Pengunjung
                                </Link>
                            )}
                        </div>
                    </div>
                </section>

                <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                    <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-[#0d1c2e]">
                        <UserCog className="h-4 w-4 text-[#067ac1]" />
                        Akses &amp; Peran
                    </h2>

                    {isAdmin ? (
                        <div className="rounded-lg border border-white/40 bg-[#f0f2f5] px-4 py-3 text-sm text-[#404751] neo-sunken">
                            Akun Administrator tidak dapat diubah perannya untuk menjaga ketersediaan akses administratif.
                        </div>
                    ) : (
                        <div className="flex flex-col gap-4">
                            <div className="space-y-1.5">
                                <Label className="text-sm font-semibold text-[#404751]">
                                    Role Saat Ini <span className="font-normal text-[#404751]/70">— {roleLabels[current_role] ?? current_role}</span>
                                </Label>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="role" className="text-sm font-semibold text-[#404751]">
                                        Ubah Peran
                                    </Label>
                                    <Select value={role} onValueChange={(v) => { setRole(v); clearErrors(); }}>
                                        <SelectTrigger id="role" className="h-11 w-full rounded-xl border border-white/40 bg-[#f0f2f5] text-sm">
                                            <SelectValue placeholder="Pilih peran..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {roleOptions
                                                .filter((r) => r !== 'Administrator')
                                                .map((r) => (
                                                    <SelectItem key={r} value={r}>{roleLabels[r] ?? r}</SelectItem>
                                                ))}
                                        </SelectContent>
                                    </Select>
                                    {errors.role && <p className="text-xs text-red-600">{errors.role}</p>}
                                </div>

                                {isStaffTarget && (
                                    <div className="space-y-1.5">
                                        <Label htmlFor="staff_id" className="text-sm font-semibold text-[#404751]">
                                            Profil Pegawai
                                        </Label>
                                        <Select value={staffId} onValueChange={(v) => { setStaffId(v); clearErrors(); }}>
                                            <SelectTrigger id="staff_id" className="h-11 w-full rounded-xl border border-white/40 bg-[#f0f2f5] text-sm">
                                                <SelectValue placeholder="Pilih profil pegawai..." />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {staffOptions.map((s) => (
                                                    <SelectItem key={s.id} value={s.id}>
                                                        {s.name}
                                                        {s.user_id && s.user_id !== user.id ? ' (terhubung)' : ''}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        {errors.staff_id && <p className="text-xs text-red-600">{errors.staff_id}</p>}
                                    </div>
                                )}
                            </div>

                            <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                                <Link
                                    href="/users"
                                    className="inline-flex h-11 items-center justify-center rounded-xl border border-white/40 bg-[#f0f2f5] px-5 text-sm font-medium text-[#404751] neo-raised active:neo-recessed"
                                >
                                    Batal
                                </Link>
                                <Button
                                    type="button"
                                    onClick={() => setConfirmOpen(true)}
                                    disabled={isUnchanged || (isStaffTarget && !staffId) || processing}
                                    className="h-11 rounded-xl bg-[#067ac1] px-5 text-sm font-medium text-white neo-raised hover:bg-[#067ac1]/90 active:neo-recessed disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    {processing ? <Spinner className="mr-2 h-4 w-4" /> : <UserCog className="mr-2 h-4 w-4" />}
                                    {processing ? 'Menyimpan...' : 'Simpan Perubahan'}
                                </Button>
                            </div>
                        </div>
                    )}
                </section>

                {current_role === 'Staff' && (
                    <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-5 neo-raised">
                        <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-[#0d1c2e]">
                            <Building2 className="h-4 w-4 text-[#067ac1]" />
                            Profil Pegawai
                        </h2>
                        {user.staff ? (
                            <div className="flex items-center gap-3 rounded-lg border border-white/40 bg-[#f0f2f5] px-4 py-3 neo-sunken">
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-medium text-[#0d1c2e]">{user.staff.name}</p>
                                    {user.staff.email && <p className="truncate text-xs text-[#404751]">{user.staff.email}</p>}
                                </div>
                            </div>
                        ) : (
                            <p className="text-sm text-[#404751]/60">Belum terhubung dengan profil pegawai.</p>
                        )}
                    </section>
                )}

                <ConfirmationDialog
                    open={confirmOpen}
                    onOpenChange={setConfirmOpen}
                    title={isStaffTarget ? 'Enroll sebagai Staff?' : 'Ubah Peran?'}
                    description={
                        isStaffTarget
                            ? 'Pengguna ini akan mendapatkan akses operasional sebagai pegawai dan harus terhubung dengan profil pegawai.'
                            : `Peran pengguna akan diubah menjadi ${roleLabels[role] ?? role}.`
                    }
                    confirmText={confirmLabel}
                    onConfirm={submit}
                    loading={processing}
                />
            </div>
        </AdminDashboardLayout>
    );
}
