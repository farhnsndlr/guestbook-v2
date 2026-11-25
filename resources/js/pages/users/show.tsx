import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    CheckCircle2,
    Plus,
    Trash2,
    UserCog,
    UserPen,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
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
        staff?: {
            id: string;
            name: string;
            email: string;
            position?: { id: string; name: string } | null;
            active_teams?: Array<{ id: string; code: string; name: string }>;
        } | null;
    };
    current_role: string;
    roleOptions: string[];
    availableTeams?: Array<{ id: string; code: string; name: string }>;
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
    availableTeams = [],
    can,
    layout_variant,
}: Props) {
    const pageProps = usePage<{
        auth: { user?: { id: number; name: string; email: string } };
        flash?: {
            requires_team_assignment?: boolean;
            provisioned_staff_id?: string;
            provisioned_staff_name?: string;
        };
    }>().props;
    const currentUserId = pageProps.auth?.user?.id;

    const [role, setRole] = useState<string>(
        current_role !== 'Administrator' ? current_role : '',
    );
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const [teamModalOpen, setTeamModalOpen] = useState(
        Boolean(pageProps.flash?.requires_team_assignment),
    );
    const [selectedTeamIds, setSelectedTeamIds] = useState<string[]>([]);
    const [isSavingTeams, setIsSavingTeams] = useState(false);

    const isAdmin = current_role === 'Administrator';
    const isUnchanged = role === '' || role === current_role;

    const { setData, post, processing, errors, clearErrors } = useForm<{
        role: string;
    }>({ role: '' });

    const submit = () => {
        setData('role', role);
        post(`/users/${user.id}/role`, {
            onSuccess: (page) => {
                setConfirmOpen(false);
                clearErrors();
                toast.success('Peran pengguna berhasil diubah.');

                if (
                    (page.props as typeof pageProps).flash
                        ?.requires_team_assignment
                ) {
                    setTeamModalOpen(true);
                }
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

    const handleSaveTeams = () => {
        if (selectedTeamIds.length === 0) {
            toast.error('Pilih minimal 1 unit kerja.');

            return;
        }

        const targetStaffId =
            pageProps.flash?.provisioned_staff_id || user.staff?.id;

        if (!targetStaffId) {
            toast.error('ID Pegawai tidak ditemukan.');

            return;
        }

        setIsSavingTeams(true);
        router.post(
            `/staff/${targetStaffId}/teams`,
            { team_ids: selectedTeamIds },
            {
                onSuccess: () => {
                    setTeamModalOpen(false);
                    setSelectedTeamIds([]);
                    toast.success('Unit kerja pegawai berhasil disimpan.');
                },
                onError: () => {
                    toast.error('Gagal menyimpan unit kerja pegawai.');
                },
                onFinish: () => {
                    setIsSavingTeams(false);
                },
            },
        );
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
                                    <h1 className="text-xl font-bold tracking-tight break-words text-foreground sm:text-2xl">
                                        {user.name}
                                    </h1>
                                    <span className="neo-sunken inline-flex shrink-0 items-center rounded-full border border-border bg-card px-3 py-0.5 text-xs font-semibold text-foreground/80">
                                        {roleLabels[current_role] ??
                                            current_role}
                                    </span>
                                </div>
                                <p
                                    className="text-xs break-words text-muted-foreground sm:text-sm"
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

                {/* Unit Kerja Pegawai (Untuk peran Staff dan Sekretaris Pimpinan) */}
                {(current_role === 'Staff' ||
                    current_role === 'Sekretaris Pimpinan') && (
                    <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                        <div className="mb-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground">
                                <Building2 className="h-4 w-4 text-primary" />
                                Unit Kerja Pegawai
                            </h2>
                            {can.manage && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => {
                                        const currentIds =
                                            user.staff?.active_teams?.map(
                                                (t) => t.id,
                                            ) ?? [];
                                        setSelectedTeamIds(currentIds);
                                        setTeamModalOpen(true);
                                    }}
                                    className="neo-raised active:neo-recessed inline-flex h-9 items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-3.5 text-xs font-medium text-foreground hover:text-primary"
                                >
                                    <Plus className="h-3.5 w-3.5" />
                                    Atur Unit Kerja
                                </Button>
                            )}
                        </div>

                        {user.staff?.active_teams &&
                        user.staff.active_teams.length > 0 ? (
                            <div className="flex flex-wrap gap-2">
                                {user.staff.active_teams.map((t) => (
                                    <span
                                        key={t.id}
                                        className="inline-flex items-center rounded-lg border border-primary/20 bg-primary/10 px-3 py-1 text-xs font-medium text-primary"
                                    >
                                        [{t.code}] {t.name}
                                    </span>
                                ))}
                            </div>
                        ) : (
                            <div className="flex items-center gap-2">
                                <span className="inline-flex items-center rounded-md border border-amber-500/30 bg-amber-500/10 px-2.5 py-1 text-xs font-medium text-amber-800 dark:text-amber-300">
                                    Belum memiliki unit kerja
                                </span>
                            </div>
                        )}
                    </section>
                )}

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

                {/* Dialog Atur Unit Kerja Pegawai */}
                <Dialog open={teamModalOpen} onOpenChange={setTeamModalOpen}>
                    <DialogContent className="sm:max-w-md">
                        <DialogHeader>
                            <DialogTitle>Atur Unit Kerja Pegawai</DialogTitle>
                            <DialogDescription>
                                Pilih minimal 1 unit kerja aktif untuk{' '}
                                <strong>
                                    {pageProps.flash?.provisioned_staff_name ||
                                        user.staff?.name ||
                                        user.name}
                                </strong>
                                .
                            </DialogDescription>
                        </DialogHeader>

                        <div className="max-h-[300px] space-y-3 overflow-y-auto py-3">
                            {availableTeams.length > 0 ? (
                                availableTeams.map((team) => {
                                    const isChecked = selectedTeamIds.includes(
                                        team.id,
                                    );

                                    return (
                                        <label
                                            key={team.id}
                                            className="flex cursor-pointer items-start gap-3 rounded-xl border border-border p-3 transition-colors hover:bg-muted/50"
                                        >
                                            <Checkbox
                                                checked={isChecked}
                                                onCheckedChange={(checked) => {
                                                    if (checked) {
                                                        setSelectedTeamIds(
                                                            (prev) => [
                                                                ...prev,
                                                                team.id,
                                                            ],
                                                        );
                                                    } else {
                                                        setSelectedTeamIds(
                                                            (prev) =>
                                                                prev.filter(
                                                                    (id) =>
                                                                        id !==
                                                                        team.id,
                                                                ),
                                                        );
                                                    }
                                                }}
                                            />
                                            <div className="space-y-0.5 text-xs">
                                                <div className="font-semibold text-foreground">
                                                    [{team.code}] {team.name}
                                                </div>
                                            </div>
                                        </label>
                                    );
                                })
                            ) : (
                                <p className="py-4 text-center text-xs text-muted-foreground">
                                    Tidak ada unit kerja aktif tersedia.
                                </p>
                            )}
                        </div>

                        <DialogFooter className="gap-2 sm:gap-0">
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setTeamModalOpen(false)}
                                disabled={isSavingTeams}
                            >
                                Batal
                            </Button>
                            <Button
                                type="button"
                                onClick={handleSaveTeams}
                                disabled={
                                    isSavingTeams ||
                                    selectedTeamIds.length === 0
                                }
                            >
                                {isSavingTeams && (
                                    <Spinner className="mr-2 h-4 w-4" />
                                )}
                                Simpan Unit Kerja
                            </Button>
                        </DialogFooter>
                    </DialogContent>
                </Dialog>
            </div>
        </AdminDashboardLayout>
    );
}
