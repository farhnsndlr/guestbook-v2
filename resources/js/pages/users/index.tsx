import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Search,
    SearchX,
    UserCog,
    Plus,
    Eye,
    UserPen,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import {
    ActiveFilterSummary,
    MobileFilterActions,
    MobileFilterSheet,
} from '@/components/mobile-filter-sheet';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { cn } from '@/lib/utils';
import type { PaginatedData, User } from '@/types';

type UserRow = User & {
    current_role: string;
    staff?: {
        id: string;
        name: string;
        team_id?: string;
        position_id?: string | null;
        team?: {
            id: string;
            code?: string;
            name: string;
        } | null;
        position?: {
            id: string;
            name: string;
            code?: string;
        } | null;
    } | null;
    visitor?: { id: string; name: string } | null;
};

type Props = {
    users: PaginatedData<UserRow>;
    filters: { search?: string; role?: string; status?: string };
    roleOptions: string[];
    can: {
        manage?: boolean;
        create?: boolean;
        update?: boolean;
        delete?: boolean;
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

function UserAdvancedFilters({
    roleFilter,
    roleOptions,
    setRoleFilter,
    statusFilter,
    setStatusFilter,
}: {
    roleFilter: string;
    roleOptions: string[];
    setRoleFilter: (value: string) => void;
    statusFilter: string;
    setStatusFilter: (value: string) => void;
}) {
    return (
        <div className="space-y-3">
            <label className="block space-y-1.5 text-xs font-medium">
                Peran
                <Select value={roleFilter} onValueChange={setRoleFilter}>
                    <SelectTrigger className="neo-recessed h-11 w-full bg-background">
                        <SelectValue placeholder="Semua Peran" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Semua Peran</SelectItem>
                        {roleOptions.map((role) => (
                            <SelectItem key={role} value={role}>
                                {roleLabels[role] ?? role}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </label>
            <label className="block space-y-1.5 text-xs font-medium">
                Status
                <Select value={statusFilter} onValueChange={setStatusFilter}>
                    <SelectTrigger className="neo-recessed h-11 w-full bg-background">
                        <SelectValue placeholder="Semua Status" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">Semua Status</SelectItem>
                        <SelectItem value="verified">Terverifikasi</SelectItem>
                        <SelectItem value="unverified">
                            Belum Terverifikasi
                        </SelectItem>
                    </SelectContent>
                </Select>
            </label>
        </div>
    );
}

export default function UserIndex({
    users,
    filters,
    roleOptions,
    can,
    layout_variant,
}: Props) {
    const { auth } = usePage<{
        auth: { user?: { id: number; name: string; email: string } };
    }>().props;
    const currentUserId = auth?.user?.id;

    const [search, setSearch] = useState(filters.search || '');
    const [roleFilter, setRoleFilter] = useState(filters.role || 'all');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');
    const [mobileFilterOpen, setMobileFilterOpen] = useState(false);

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selectedUser, setSelectedUser] = useState<UserRow | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const handleDeleteClick = (user: UserRow) => {
        setSelectedUser(user);
        setDeleteModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!selectedUser) {
            return;
        }

        setIsDeleting(true);
        router.delete(`/users/${selectedUser.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                setDeleteModalOpen(false);
                setSelectedUser(null);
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

    const applyFilters = () => {
        router.get(
            '/users',
            {
                search: search || undefined,
                role: roleFilter !== 'all' ? roleFilter : undefined,
                status: statusFilter !== 'all' ? statusFilter : undefined,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const resetFilters = () => {
        setSearch('');
        setRoleFilter('all');
        setStatusFilter('all');
        setMobileFilterOpen(false);
        router.get(
            '/users',
            {},
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            },
        );
    };

    const hasFilter = Boolean(filters.search || filters.role || filters.status);
    const activeFilterCount = [filters.role, filters.status].filter(
        Boolean,
    ).length;

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Manajemen Pengguna" />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-5 p-4 sm:p-6 md:p-8">
                {/* Header */}
                <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Manajemen Pengguna
                            </h1>
                            <p className="mt-1 text-xs text-muted-foreground sm:text-sm">
                                Kelola data akun pengguna, hak akses, dan
                                jabatan pada sistem Ditdaya.
                            </p>
                        </div>

                        {can.manage && (
                            <Link
                                href="/users/create"
                                className="neo-raised active:neo-recessed inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary/90"
                            >
                                <Plus className="h-4 w-4" />
                                Tambah Pengguna
                            </Link>
                        )}
                    </div>
                </section>

                {/* Search & Filter Toolbar */}
                <section className="neo-sunken rounded-2xl border border-border bg-card p-4">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters();
                        }}
                        className="space-y-3"
                    >
                        <div className="flex gap-2">
                            <div className="relative min-w-0 flex-1">
                                <Search className="absolute top-1/2 left-3.5 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    aria-label="Cari pengguna"
                                    placeholder="Cari berdasarkan nama atau email..."
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    className="h-11 rounded-xl border border-border bg-card pl-10 text-sm text-foreground placeholder:text-muted-foreground/60 focus-visible:ring-primary/20"
                                />
                            </div>
                            <MobileFilterSheet
                                title="Filter Pengguna"
                                activeCount={activeFilterCount}
                                open={mobileFilterOpen}
                                onOpenChange={setMobileFilterOpen}
                            >
                                <UserAdvancedFilters
                                    roleFilter={roleFilter}
                                    roleOptions={roleOptions}
                                    setRoleFilter={setRoleFilter}
                                    statusFilter={statusFilter}
                                    setStatusFilter={setStatusFilter}
                                />
                                <MobileFilterActions
                                    onReset={resetFilters}
                                    onApply={() => {
                                        setMobileFilterOpen(false);
                                        applyFilters();
                                    }}
                                />
                            </MobileFilterSheet>
                        </div>
                        <ActiveFilterSummary count={activeFilterCount} />

                        <div className="hidden flex-wrap items-center gap-2.5 md:flex">
                            <Select
                                value={roleFilter}
                                onValueChange={(v) => {
                                    setRoleFilter(v);
                                }}
                            >
                                <SelectTrigger
                                    aria-label="Filter peran"
                                    className="h-11 w-full min-w-[150px] flex-1 rounded-xl border border-border bg-card text-sm sm:w-[170px] sm:flex-initial"
                                >
                                    <SelectValue placeholder="Semua Peran" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Semua Peran
                                    </SelectItem>
                                    {roleOptions.map((r) => (
                                        <SelectItem key={r} value={r}>
                                            {roleLabels[r] ?? r}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select
                                value={statusFilter}
                                onValueChange={(v) => setStatusFilter(v)}
                            >
                                <SelectTrigger
                                    aria-label="Filter status"
                                    className="h-11 w-full min-w-[150px] flex-1 rounded-xl border border-border bg-card text-sm sm:w-[170px] sm:flex-initial"
                                >
                                    <SelectValue placeholder="Semua Status" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">
                                        Semua Status
                                    </SelectItem>
                                    <SelectItem value="verified">
                                        Terverifikasi
                                    </SelectItem>
                                    <SelectItem value="unverified">
                                        Belum Terverifikasi
                                    </SelectItem>
                                </SelectContent>
                            </Select>

                            <Button
                                type="submit"
                                className="neo-raised active:neo-recessed h-11 flex-1 rounded-xl bg-primary px-5 text-sm font-medium text-primary-foreground hover:bg-primary/90 sm:flex-none"
                            >
                                Cari
                            </Button>

                            {hasFilter && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={resetFilters}
                                    className="h-11 rounded-xl px-4 text-sm text-muted-foreground hover:bg-primary/5 hover:text-primary"
                                >
                                    Reset
                                </Button>
                            )}
                        </div>
                    </form>
                </section>

                {/* Desktop table */}
                <section className="neo-sunken hidden overflow-hidden rounded-2xl border border-border bg-card lg:block">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="border-b border-border bg-muted/30 text-xs font-semibold tracking-[0.05em] text-muted-foreground/80 uppercase">
                                    <th className="px-5 py-4">Pengguna</th>
                                    <th className="px-5 py-4">Peran</th>
                                    <th className="px-5 py-4">Jabatan</th>
                                    <th className="px-5 py-4">Status Akun</th>
                                    <th className="px-5 py-4 text-right">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border/50">
                                {users.data.map((user) => (
                                    <tr
                                        key={user.id}
                                        className="transition-colors hover:bg-muted/20"
                                    >
                                        <td className="px-5 py-4">
                                            <p className="font-semibold text-foreground">
                                                {user.name}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {user.email}
                                            </p>
                                        </td>
                                        <td className="px-5 py-4">
                                            <span className="neo-sunken inline-flex items-center rounded-full border border-border bg-card px-3 py-1 text-xs font-semibold text-foreground/80">
                                                {roleLabels[
                                                    user.current_role
                                                ] ?? user.current_role}
                                            </span>
                                        </td>
                                        <td className="px-5 py-4 text-xs">
                                            {user.current_role === 'Staff' ? (
                                                user.staff?.position ? (
                                                    <span className="inline-flex items-center gap-1.5 font-medium text-foreground">
                                                        <span className="h-2 w-2 rounded-full bg-primary" />
                                                        {
                                                            user.staff.position
                                                                .name
                                                        }
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1.5 font-medium text-amber-600">
                                                        <span className="h-2 w-2 rounded-full bg-amber-500" />
                                                        Belum diatur
                                                    </span>
                                                )
                                            ) : (
                                                <span className="text-muted-foreground/40">
                                                    —
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-5 py-4">
                                            {user.email_verified_at ? (
                                                <span className="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-700">
                                                    <span className="h-2 w-2 rounded-full bg-emerald-500" />
                                                    Terverifikasi
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center gap-1.5 text-xs font-medium text-amber-700">
                                                    <span className="h-2 w-2 rounded-full bg-amber-500" />
                                                    Belum Terverifikasi
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-5 py-4 text-right">
                                            <div className="flex items-center justify-end gap-2">
                                                <Link
                                                    href={`/users/${user.id}`}
                                                    className="neo-raised active:neo-recessed inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-medium text-muted-foreground transition-colors hover:text-primary"
                                                >
                                                    <Eye className="h-3.5 w-3.5" />
                                                    Lihat
                                                </Link>
                                                <Link
                                                    href={`/users/${user.id}/edit`}
                                                    className="neo-raised active:neo-recessed inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-primary px-3 text-xs font-medium text-primary-foreground transition-colors hover:bg-primary/90"
                                                >
                                                    <UserPen className="h-3.5 w-3.5" />
                                                    Ubah
                                                </Link>
                                                {can.delete &&
                                                    user.id !==
                                                        currentUserId && (
                                                        <Button
                                                            type="button"
                                                            variant="outline"
                                                            onClick={() =>
                                                                handleDeleteClick(
                                                                    user,
                                                                )
                                                            }
                                                            className="neo-raised active:neo-recessed inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-destructive/30 bg-destructive/5 px-3 text-xs font-medium text-destructive transition-colors hover:bg-destructive hover:text-destructive-foreground"
                                                        >
                                                            <Trash2 className="h-3.5 w-3.5" />
                                                            Hapus
                                                        </Button>
                                                    )}
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                {/* Mobile / Tablet cards */}
                <section className="flex flex-col gap-3.5 lg:hidden">
                    {users.data.map((user) => (
                        <div
                            key={user.id}
                            className="neo-subtle rounded-2xl border border-border bg-card p-4 sm:p-5"
                        >
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold break-words text-foreground">
                                        {user.name}
                                    </p>
                                    <p className="mt-0.5 text-xs break-words text-muted-foreground">
                                        {user.email}
                                    </p>
                                </div>
                                <span className="neo-sunken inline-flex shrink-0 items-center rounded-full border border-border bg-card px-2.5 py-1 text-xs font-semibold text-foreground/80">
                                    {roleLabels[user.current_role] ??
                                        user.current_role}
                                </span>
                            </div>

                            <div className="mt-3.5 flex flex-wrap items-center gap-x-4 gap-y-2 border-t border-border/50 pt-3 text-xs text-muted-foreground">
                                {user.current_role === 'Staff' && (
                                    <span
                                        className={cn(
                                            'inline-flex items-center gap-1.5 font-medium',
                                            user.staff?.position
                                                ? 'text-foreground'
                                                : 'text-amber-700',
                                        )}
                                    >
                                        <span
                                            className={cn(
                                                'h-2 w-2 rounded-full',
                                                user.staff?.position
                                                    ? 'bg-primary'
                                                    : 'bg-amber-500',
                                            )}
                                        />
                                        {user.staff?.position
                                            ? user.staff.position.name
                                            : 'Jabatan belum diatur'}
                                    </span>
                                )}
                                <span className="inline-flex items-center gap-1.5">
                                    <span
                                        className={cn(
                                            'h-2 w-2 rounded-full',
                                            user.email_verified_at
                                                ? 'bg-emerald-500'
                                                : 'bg-amber-500',
                                        )}
                                    />
                                    {user.email_verified_at
                                        ? 'Terverifikasi'
                                        : 'Belum terverifikasi'}
                                </span>
                            </div>

                            <div className="mt-4 flex flex-wrap gap-2.5">
                                <Link
                                    href={`/users/${user.id}`}
                                    className="neo-raised active:neo-recessed inline-flex h-10 flex-1 items-center justify-center gap-1.5 rounded-xl border border-border bg-card px-3 text-xs font-medium text-muted-foreground transition-colors hover:text-primary"
                                >
                                    <Eye className="h-3.5 w-3.5" />
                                    Lihat
                                </Link>
                                <Link
                                    href={`/users/${user.id}/edit`}
                                    className="neo-raised active:neo-recessed inline-flex h-10 flex-1 items-center justify-center gap-1.5 rounded-xl bg-primary px-3 text-xs font-medium text-primary-foreground transition-colors hover:bg-primary/90"
                                >
                                    <UserPen className="h-3.5 w-3.5" />
                                    Ubah
                                </Link>
                                {can.delete && user.id !== currentUserId && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        onClick={() => handleDeleteClick(user)}
                                        className="neo-raised active:neo-recessed inline-flex h-10 flex-1 items-center justify-center gap-1.5 rounded-xl border border-destructive/30 bg-destructive/5 px-3 text-xs font-medium text-destructive transition-colors hover:bg-destructive hover:text-destructive-foreground"
                                    >
                                        <Trash2 className="h-3.5 w-3.5" />
                                        Hapus
                                    </Button>
                                )}
                            </div>
                        </div>
                    ))}
                </section>

                {/* Empty state */}
                {users.data.length === 0 && (
                    <section className="neo-sunken flex flex-col items-center justify-center rounded-2xl border border-border bg-card px-6 py-14 text-center">
                        <div className="neo-raised mb-3.5 flex h-12 w-12 items-center justify-center rounded-full border border-border bg-card text-muted-foreground">
                            {hasFilter ? (
                                <SearchX className="h-6 w-6" />
                            ) : (
                                <UserCog className="h-6 w-6" />
                            )}
                        </div>
                        <h3 className="text-base font-semibold text-foreground">
                            {hasFilter
                                ? 'Pengguna Tidak Ditemukan'
                                : 'Belum Ada Pengguna'}
                        </h3>
                        <p className="mt-1 max-w-sm text-xs text-muted-foreground">
                            {hasFilter
                                ? 'Tidak ditemukan data pengguna yang cocok dengan kriteria pencarian Anda.'
                                : 'Belum ada data pengguna yang terdaftar di dalam sistem.'}
                        </p>
                        {hasFilter && (
                            <button
                                type="button"
                                onClick={resetFilters}
                                className="neo-raised active:neo-recessed mt-4 inline-flex h-10 items-center justify-center rounded-xl border border-border bg-card px-5 text-xs font-medium text-muted-foreground transition-colors hover:text-primary"
                            >
                                Reset Filter
                            </button>
                        )}
                    </section>
                )}

                <div className="mt-2">
                    <Pagination
                        links={users.links}
                        from={users.from}
                        to={users.to}
                        total={users.total}
                    />
                </div>

                <ConfirmationDialog
                    open={deleteModalOpen}
                    onOpenChange={setDeleteModalOpen}
                    title="Hapus Pengguna?"
                    description={
                        selectedUser ? (
                            <>
                                Apakah Anda yakin ingin menghapus akun{' '}
                                <strong>{selectedUser.name}</strong> (
                                {selectedUser.email})?
                                <span className="mt-2 block text-xs text-muted-foreground">
                                    Tindakan ini tidak dapat dibatalkan.
                                </span>
                            </>
                        ) : undefined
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
