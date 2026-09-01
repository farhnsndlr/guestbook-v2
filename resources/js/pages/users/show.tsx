import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    CheckCircle2,
    Eye,
    Hash,
    Layers,
    Mail,
    Phone,
    Shield,
    Trash2,
    UserCog,
    UserPen,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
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
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { User } from '@/types';
import { toast } from 'sonner';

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
            position?: { id: string; name: string; code?: string } | null;
            services?: Array<{ id: string; name: string; code: string }>;
        } | null;
        visitor?: { id: string; name: string; phone?: string | null } | null;
    };
    current_role: string;
    staffOptions: StaffOption[];
    roleOptions: string[];
    can: { manage: boolean; visitor_edit: boolean; delete?: boolean; update?: boolean };
    layout_variant: 'admin' | 'staff';
};

const roleLabels: Record<string, string> = {
    Administrator: 'Administrator',
    'Front Office': 'Front Office',
    Staff: 'Pegawai',
    'Registered Visitor': 'Pengunjung',
};

export default function UserShow({
    user,
    current_role,
    staffOptions = [],
    roleOptions,
    can,
    layout_variant,
}: Props) {
    const { auth } = usePage<{ auth: { user?: { id: number; name: string; email: string } } }>().props;
    const currentUserId = auth?.user?.id;

    const [role, setRole] = useState<string>(
        current_role === 'Staff' || current_role === 'Front Office' ? current_role : '',
    );
    const [staffId, setStaffId] = useState<string>(user.staff?.id ?? '');
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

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

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/users/${user.id}`, {
            onSuccess: () => {
                setDeleteModalOpen(false);
                toast.success('Pengguna berhasil dihapus.');
            },
            onError: () => {
                toast.error('Gagal menghapus pengguna.');
            },
            onFinish: () => {
                setIsDeleting(false);
            },
        });
    };

    const confirmLabel = isStaffTarget ? 'Enroll sebagai Staff' : 'Ubah Peran';

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title={`Kelola ${user.name}`} />

            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                {/* Header */}
                <section className="rounded-2xl border border-border bg-card p-5 sm:p-6 neo-raised">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex items-center gap-3.5 min-w-0 flex-1">
                            <Link
                                href="/users"
                                aria-label="Kembali ke Manajemen Pengguna"
                                className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground neo-raised active:neo-recessed hover:text-primary transition-colors"
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                            <div className="min-w-0 flex-1">
                                <h1 className="break-words text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                    {user.name}
                                </h1>
                                <p className="break-words text-xs text-muted-foreground sm:text-sm mt-0.5">
                                    {user.email}
                                </p>
                            </div>
                            <span className="inline-flex shrink-0 items-center rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold text-foreground/80 neo-sunken">
                                {roleLabels[current_role] ?? current_role}
                            </span>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            {can.manage && (
                                <Link
                                    href={`/users/${user.id}/edit`}
                                    className="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-xl bg-primary px-4 text-xs font-medium text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90 transition-colors"
                                >
                                    <UserPen className="h-4 w-4" />
                                    Ubah Data
                                </Link>
                            )}
                            {can.visitor_edit && user.visitor && (
                                <Link
                                    href={`/visitors/${user.visitor.id}/edit`}
                                    className="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-xl border border-border bg-card px-4 text-xs font-medium text-muted-foreground neo-raised active:neo-recessed hover:text-primary transition-colors"
                                >
                                    <UserCog className="h-4 w-4" />
                                    Profil Pengunjung
                                </Link>
                            )}
                            {can.delete && user.id !== currentUserId && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setDeleteModalOpen(true)}
                                    className="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-xl border border-destructive/30 bg-destructive/5 px-4 text-xs font-medium text-destructive neo-raised active:neo-recessed hover:bg-destructive hover:text-destructive-foreground transition-colors"
                                >
                                    <Trash2 className="h-4 w-4" />
                                    Hapus
                                </Button>
                            )}
                        </div>
                    </div>
                </section>

                {/* Profil Pegawai Detail (if Staff) */}
                {current_role === 'Staff' && (
                    <section className="rounded-2xl border border-border bg-card p-5 sm:p-6 neo-raised">
                        <div className="flex items-center justify-between gap-3 mb-4">
                            <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                <Building2 className="h-4 w-4 text-primary" />
                                Profil &amp; Jabatan Pegawai
                            </h2>
                            {user.staff && (
                                <Link
                                    href={`/staff/${user.staff.id}`}
                                    className="inline-flex items-center gap-1.5 text-xs font-medium text-primary hover:underline"
                                >
                                    <Eye className="h-3.5 w-3.5" />
                                    Lihat di Master Pegawai
                                </Link>
                            )}
                        </div>

                        {user.staff ? (
                            <div className="space-y-4">
                                <div className="grid gap-3.5 sm:grid-cols-2">
                                    <div className="rounded-xl border border-border bg-card p-3.5 neo-sunken">
                                        <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                            Jabatan
                                        </p>
                                        <p className="text-sm font-medium text-foreground mt-1 flex items-center gap-1.5">
                                            <Shield className="h-4 w-4 text-primary shrink-0" />
                                            {user.staff.position?.name ?? '—'}
                                        </p>
                                    </div>

                                    <div className="rounded-xl border border-border bg-card p-3.5 neo-sunken">
                                        <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                            Nomor Telepon
                                        </p>
                                        <p className="text-sm font-mono font-medium text-foreground mt-1 flex items-center gap-1.5">
                                            <Phone className="h-4 w-4 text-primary shrink-0" />
                                            {user.staff.phone ?? '—'}
                                        </p>
                                    </div>
                                </div>

                                <div className="rounded-xl border border-border bg-card p-3.5 neo-sunken">
                                    <p className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground flex items-center gap-1.5 mb-2">
                                        <Layers className="h-3.5 w-3.5 text-primary" />
                                        Layanan yang Ditangani (dari Profil Pegawai)
                                    </p>
                                    {user.staff.services && user.staff.services.length > 0 ? (
                                        <div className="flex flex-wrap gap-2">
                                            {user.staff.services.map((svc) => (
                                                <span
                                                    key={svc.id}
                                                    className="inline-flex items-center gap-1.5 rounded-lg border border-border bg-card px-2.5 py-1 text-xs font-medium text-foreground neo-raised"
                                                >
                                                    <span className="font-mono font-bold text-primary text-[10px]">
                                                        {svc.code}
                                                    </span>
                                                    <span>{svc.name}</span>
                                                </span>
                                            ))}
                                        </div>
                                    ) : (
                                        <p className="text-xs text-muted-foreground italic">
                                            Belum ada layanan yang ditugaskan ke pegawai ini. Pengaturan layanan dikelola pada master data pegawai.
                                        </p>
                                    )}
                                </div>
                            </div>
                        ) : (
                            <div className="rounded-xl border border-border bg-card p-4 text-center neo-sunken">
                                <p className="text-xs text-muted-foreground">
                                    Pengguna ini belum terhubung dengan data profil pegawai.
                                </p>
                            </div>
                        )}
                    </section>
                )}

                {/* Akses & Peran */}
                <section className="rounded-2xl border border-border bg-card p-5 sm:p-6 neo-raised">
                    <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                        <UserCog className="h-4 w-4 text-primary" />
                        Pengaturan Akses &amp; Peran
                    </h2>

                    {isAdmin ? (
                        <div className="rounded-xl border border-border bg-card px-4 py-3.5 text-xs text-muted-foreground neo-sunken flex items-center gap-2.5">
                            <CheckCircle2 className="h-4 w-4 text-primary shrink-0" />
                            <span>Akun Administrator memiliki hak akses penuh dan perannya dilindungi dari perubahan langsung.</span>
                        </div>
                    ) : (
                        <div className="flex flex-col gap-4">
                            <div className="space-y-1.5">
                                <Label className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                    Peran Saat Ini <span className="font-normal text-muted-foreground/70">— {roleLabels[current_role] ?? current_role}</span>
                                </Label>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="role" className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                        Ubah Peran
                                    </Label>
                                    <Select value={role} onValueChange={(v) => { setRole(v); clearErrors(); }}>
                                        <SelectTrigger id="role" className="h-11 w-full rounded-xl border border-border bg-card text-sm">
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
                                    {errors.role && <p className="text-xs text-destructive">{errors.role}</p>}
                                </div>

                                {isStaffTarget && (
                                    <div className="space-y-1.5">
                                        <Label htmlFor="staff_id" className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                            Hubungkan Profil Pegawai
                                        </Label>
                                        <Select value={staffId} onValueChange={(v) => { setStaffId(v); clearErrors(); }}>
                                            <SelectTrigger id="staff_id" className="h-11 w-full rounded-xl border border-border bg-card text-sm">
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
                                        {errors.staff_id && <p className="text-xs text-destructive">{errors.staff_id}</p>}
                                    </div>
                                )}
                            </div>

                            <div className="flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end mt-2">
                                <Button
                                    type="button"
                                    onClick={() => setConfirmOpen(true)}
                                    disabled={isUnchanged || (isStaffTarget && !staffId) || processing}
                                    className="h-11 rounded-xl bg-primary px-6 text-sm font-medium text-primary-foreground neo-raised hover:bg-primary/90 active:neo-recessed disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
                                >
                                    {processing ? <Spinner className="mr-2 h-4 w-4" /> : <UserCog className="mr-2 h-4 w-4" />}
                                    {processing ? 'Menyimpan...' : 'Simpan Perubahan Peran'}
                                </Button>
                            </div>
                        </div>
                    )}
                </section>

                <ConfirmationDialog
                    open={confirmOpen}
                    onOpenChange={setConfirmOpen}
                    title={isStaffTarget ? 'Enroll sebagai Staff?' : 'Ubah Peran?'}
                    description={
                        isStaffTarget
                            ? 'Pengguna ini akan mendapatkan akses operasional sebagai pegawai dan akan dihubungkan dengan data profil pegawai terpilih.'
                            : `Peran pengguna akan diubah menjadi ${roleLabels[role] ?? role}.`
                    }
                    confirmText={confirmLabel}
                    onConfirm={submit}
                    loading={processing}
                />

                <ConfirmationDialog
                    open={deleteModalOpen}
                    onOpenChange={setDeleteModalOpen}
                    title="Hapus Pengguna?"
                    description={
                        <>
                            Apakah Anda yakin ingin menghapus akun <strong>{user.name}</strong> ({user.email})?
                            <span className="mt-2 block text-xs text-muted-foreground">
                                Tindakan ini tidak dapat dibatalkan.
                            </span>
                        </>
                    }
                    confirmText="Hapus"
                    cancelText="Batal"
                    variant="destructive"
                    loading={isDeleting}
                    onConfirm={handleConfirmDelete}
                />
            </div>
        </AdminDashboardLayout>
    );
}

