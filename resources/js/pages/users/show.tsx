import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    Trash2,
    UserCog,
    UserPen,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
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

type Props = {
    user: User & {
        visitor?: { id: string; name: string; phone?: string | null } | null;
    };
    current_role: string;
    roleOptions: string[];
    can: {
        manage: boolean;
        visitor_edit: boolean;
        delete?: boolean;
        update?: boolean;
    };
    layout_variant: 'admin' | 'staff';
};

const roleLabels: Record<string, string> = {
    Administrator: 'Administrator',
    'Front Office': 'Front Office',
    Staff: 'Pegawai',
    'Registered Visitor': 'Pengunjung',
    'Sekretaris Pimpinan': 'Sekretaris Pimpinan',
};

export default function UserShow({
    user,
    current_role,
    roleOptions,
    can,
    layout_variant,
}: Props) {
    const { auth } = usePage<{
        auth: { user?: { id: number; name: string; email: string } };
    }>().props;
    const currentUserId = auth?.user?.id;

    const [role, setRole] = useState<string>(
        current_role !== 'Administrator' ? current_role : '',
    );
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const isAdmin = current_role === 'Administrator';
    const isUnchanged = role === '' || role === current_role;

    const { setData, post, processing, errors, clearErrors } = useForm<{
        role: string;
    }>({ role: '' });

    const submit = () => {
        setData('role', role);
        post(`/users/${user.id}/role`, {
            onSuccess: () => {
                setConfirmOpen(false);
                clearErrors();
                toast.success('Peran pengguna berhasil diubah.');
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

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title={`Kelola ${user.name}`} />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                {/* Header */}
                <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex flex-col gap-4 sm:gap-5 lg:flex-row lg:items-center lg:justify-between">
                        <div className="flex min-w-0 flex-1 items-start gap-3.5 sm:gap-4">
                            <Link
                                href="/users"
                                aria-label="Kembali ke Manajemen Pengguna"
                                className="neo-raised active:neo-recessed mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-card text-muted-foreground transition-colors hover:text-primary"
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                            <div className="min-w-0 flex-1 space-y-1">
                                <div className="flex flex-wrap items-center gap-2 sm:gap-2.5">
                                    <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl break-words">
                                        {user.name}
                                    </h1>
                                    <span className="neo-sunken inline-flex shrink-0 items-center rounded-full border border-border bg-card px-3 py-0.5 text-xs font-semibold text-foreground/80">
                                        {roleLabels[current_role] ?? current_role}
                                    </span>
                                </div>
                                <p
                                    className="text-xs text-muted-foreground sm:text-sm break-words"
                                    title={user.email}
                                >
                                    {user.email}
                                </p>
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center gap-2 sm:gap-2.5 lg:shrink-0 lg:justify-end">
                            {can.manage && (
                                <Link
                                    href={`/users/${user.id}/edit`}
                                    className="neo-raised active:neo-recessed inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-xl bg-primary px-4 text-xs font-medium text-primary-foreground transition-colors hover:bg-primary/90"
                                >
                                    <UserPen className="h-4 w-4" />
                                    Ubah Data
                                </Link>
                            )}
                            {can.visitor_edit && user.visitor && (
                                <Link
                                    href={`/visitors/${user.visitor.id}/edit`}
                                    className="neo-raised active:neo-recessed inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-xl border border-border bg-card px-4 text-xs font-medium text-muted-foreground transition-colors hover:text-primary"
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
                                    className="neo-raised active:neo-recessed inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-xl border border-destructive/30 bg-destructive/5 px-4 text-xs font-medium text-destructive transition-colors hover:bg-destructive hover:text-destructive-foreground"
                                >
                                    <Trash2 className="h-4 w-4" />
                                    Hapus
                                </Button>
                            )}
                        </div>
                    </div>
                </section>

                {/* Akses & Peran */}
                <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <h2 className="mb-4 flex items-center gap-2 text-sm font-semibold text-foreground">
                        <UserCog className="h-4 w-4 text-primary" />
                        Pengaturan Akses &amp; Peran
                    </h2>

                    {isAdmin ? (
                        <div className="neo-sunken flex items-center gap-2.5 rounded-xl border border-border bg-card px-4 py-3.5 text-xs text-muted-foreground">
                            <CheckCircle2 className="h-4 w-4 shrink-0 text-primary" />
                            <span>
                                Akun Administrator memiliki hak akses penuh dan
                                perannya dilindungi dari perubahan langsung.
                            </span>
                        </div>
                    ) : (
                        <div className="flex flex-col gap-4">
                            <div className="space-y-1.5">
                                <Label className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                    Peran Saat Ini{' '}
                                    <span className="font-normal text-muted-foreground/70">
                                        —{' '}
                                        {roleLabels[current_role] ??
                                            current_role}
                                    </span>
                                </Label>
                            </div>

                            <div className="max-w-md space-y-1.5">
                                <Label
                                    htmlFor="role"
                                    className="text-xs font-semibold tracking-wider text-muted-foreground uppercase"
                                >
                                    Ubah Peran
                                </Label>
                                <Select
                                    value={role}
                                    onValueChange={(v) => {
                                        setRole(v);
                                        clearErrors();
                                    }}
                                >
                                    <SelectTrigger
                                        id="role"
                                        className="h-11 w-full rounded-xl border border-border bg-card text-sm"
                                    >
                                        <SelectValue placeholder="Pilih peran..." />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {roleOptions
                                            .filter(
                                                (r) => r !== 'Administrator',
                                            )
                                            .map((r) => (
                                                <SelectItem key={r} value={r}>
                                                    {roleLabels[r] ?? r}
                                                </SelectItem>
                                            ))}
                                    </SelectContent>
                                </Select>
                                {errors.role && (
                                    <p className="text-xs text-destructive">
                                        {errors.role}
                                    </p>
                                )}
                            </div>

                            <div className="mt-2 flex flex-col-reverse gap-3 sm:flex-row sm:items-center sm:justify-end">
                                <Button
                                    type="button"
                                    onClick={() => setConfirmOpen(true)}
                                    disabled={isUnchanged || processing}
                                    className="neo-raised active:neo-recessed h-11 rounded-xl bg-primary px-6 text-sm font-medium text-primary-foreground transition-colors hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    {processing ? (
                                        <Spinner className="mr-2 h-4 w-4" />
                                    ) : (
                                        <UserCog className="mr-2 h-4 w-4" />
                                    )}
                                    {processing
                                        ? 'Menyimpan...'
                                        : 'Simpan Perubahan Peran'}
                                </Button>
                            </div>
                        </div>
                    )}
                </section>

                <ConfirmationDialog
                    open={confirmOpen}
                    onOpenChange={setConfirmOpen}
                    title="Ubah Peran?"
                    description={`Peran pengguna "${user.name}" akan diubah menjadi ${roleLabels[role] ?? role}.`}
                    confirmText="Ubah Peran"
                    onConfirm={submit}
                    loading={processing}
                />

                <ConfirmationDialog
                    open={deleteModalOpen}
                    onOpenChange={setDeleteModalOpen}
                    title="Hapus Pengguna?"
                    description={
                        <>
                            Apakah Anda yakin ingin menghapus akun{' '}
                            <strong>{user.name}</strong> ({user.email})?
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
