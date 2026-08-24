import { Head, Link, router } from '@inertiajs/react';
import { Search, SearchX, UserCog, UserPlus, Plus } from 'lucide-react';
import { useState } from 'react';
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
import type { PaginatedData, User } from '@/types';
import { cn } from '@/lib/utils';

type UserRow = User & {
    current_role: string;
    staff?: { id: string; name: string } | null;
    visitor?: { id: string; name: string } | null;
};

type Props = {
    users: PaginatedData<UserRow>;
    filters: { search?: string; role?: string; status?: string };
    roleOptions: string[];
    can: { manage: boolean };
    layout_variant: 'admin' | 'staff';
};

const roleLabels: Record<string, string> = {
    Administrator: 'Administrator',
    'Front Office': 'Front Office',
    Staff: 'Pegawai',
    'Registered Visitor': 'Pengunjung',
};

export default function UserIndex({ users, filters, roleOptions, can, layout_variant }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [roleFilter, setRoleFilter] = useState(filters.role || 'all');
    const [statusFilter, setStatusFilter] = useState(filters.status || 'all');

    const applyFilters = () => {
        router.get('/users', {
            search: search || undefined,
            role: roleFilter !== 'all' ? roleFilter : undefined,
            status: statusFilter !== 'all' ? statusFilter : undefined,
        }, { preserveState: true, replace: true });
    };

    const resetFilters = () => {
        setSearch('');
        setRoleFilter('all');
        setStatusFilter('all');
        router.get('/users', {}, { preserveState: true, replace: true });
    };

    const hasFilter = Boolean(filters.search || filters.role || filters.status);

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Manajemen Pengguna" />

            <div className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header */}
                <section className="rounded-xl border border-border bg-card px-4 py-4 neo-raised">
                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Manajemen Pengguna
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                Kelola data akun pengguna dan hak akses sistem Ditdaya.
                            </p>
                        </div>

                        {can.manage && (
                            <Link
                                href="/users/create"
                                className="inline-flex h-10 shrink-0 items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-xs font-semibold text-primary-foreground neo-raised active:neo-recessed sm:text-sm hover:bg-primary/90"
                            >
                                <Plus className="h-3.5 w-3.5" />
                                Tambah Pengguna
                            </Link>
                        )}
                    </div>
                </section>

                {/* Search & Filter Toolbar */}
                <section className="rounded-xl border border-border bg-card p-3 neo-sunken">
                    <form onSubmit={(e) => { e.preventDefault(); applyFilters(); }} className="flex flex-col gap-2 sm:flex-row sm:items-center">
                        <div className="relative flex-1">
                            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                aria-label="Cari pengguna"
                                placeholder="Cari nama atau email..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="h-10 rounded-lg border border-border bg-card pl-9 text-sm text-foreground placeholder:text-muted-foreground/60"
                            />
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <Select value={roleFilter} onValueChange={(v) => { setRoleFilter(v); }}>
                                <SelectTrigger aria-label="Filter peran" className="h-10 w-full flex-1 rounded-lg border border-border bg-card text-sm sm:w-[160px] sm:flex-initial">
                                    <SelectValue placeholder="Semua Peran" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Peran</SelectItem>
                                    {roleOptions.map((r) => (
                                        <SelectItem key={r} value={r}>{roleLabels[r] ?? r}</SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>

                            <Select value={statusFilter} onValueChange={(v) => setStatusFilter(v)}>
                                <SelectTrigger aria-label="Filter status" className="h-10 w-full flex-1 rounded-lg border border-border bg-card text-sm sm:w-[150px] sm:flex-initial">
                                    <SelectValue placeholder="Semua Status" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="all">Semua Status</SelectItem>
                                    <SelectItem value="verified">Terverifikasi</SelectItem>
                                    <SelectItem value="unverified">Belum Terverifikasi</SelectItem>
                                </SelectContent>
                            </Select>

                            <Button
                                type="submit"
                                className="h-10 flex-1 rounded-lg bg-primary px-4 text-sm text-primary-foreground neo-raised active:neo-recessed sm:flex-none hover:bg-primary/90"
                            >
                                Cari
                            </Button>

                            {hasFilter && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={resetFilters}
                                    className="h-10 rounded-lg px-3 text-sm text-muted-foreground hover:bg-primary/5 hover:text-primary"
                                >
                                    Reset
                                </Button>
                            )}
                        </div>
                    </form>
                </section>

                {/* Desktop table */}
                <section className="hidden rounded-xl border border-border bg-card neo-raised lg:block">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="border-b border-border text-xs uppercase tracking-[0.05em] text-muted-foreground/70">
                                    <th className="px-4 py-3 font-semibold">Pengguna</th>
                                    <th className="px-4 py-3 font-semibold">Peran</th>
                                    <th className="px-4 py-3 font-semibold">Profil Pegawai</th>
                                    <th className="px-4 py-3 font-semibold">Status</th>
                                    <th className="px-4 py-3 text-right font-semibold">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {users.data.map((user) => (
                                    <tr key={user.id} className="border-b border-white/20 hover:bg-white/30">
                                        <td className="px-4 py-3">
                                            <p className="font-medium text-foreground">{user.name}</p>
                                            <p className="text-xs text-muted-foreground">{user.email}</p>
                                        </td>
                                        <td className="px-4 py-3">
                                            <span className="inline-flex items-center rounded-full border border-border bg-card px-2.5 py-0.5 text-xs font-medium text-muted-foreground">
                                                {roleLabels[user.current_role] ?? user.current_role}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-xs text-muted-foreground">
                                            {user.current_role === 'Staff' ? (
                                                user.staff ? (
                                                    <span className="inline-flex items-center gap-1 text-green-700">
                                                        <span className="h-1.5 w-1.5 rounded-full bg-green-500" />
                                                        {user.staff.name}
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1 text-amber-700">
                                                        <span className="h-1.5 w-1.5 rounded-full bg-amber-500" />
                                                        Belum terhubung
                                                    </span>
                                                )
                                            ) : (
                                                <span className="text-muted-foreground/40">—</span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            {user.email_verified_at ? (
                                                <span className="inline-flex items-center gap-1 text-xs text-green-700">
                                                    <span className="h-1.5 w-1.5 rounded-full bg-green-500" />
                                                    Terverifikasi
                                                </span>
                                            ) : (
                                                <span className="inline-flex items-center gap-1 text-xs text-amber-700">
                                                    <span className="h-1.5 w-1.5 rounded-full bg-amber-500" />
                                                    Belum
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex items-center justify-end gap-1.5">
                                                <Link
                                                    href={`/users/${user.id}`}
                                                    className="inline-flex h-9 items-center justify-center rounded-lg border border-border bg-card px-3 text-xs font-medium text-muted-foreground neo-raised active:neo-recessed hover:text-primary"
                                                >
                                                    Lihat
                                                </Link>
                                                <Link
                                                    href={`/users/${user.id}/edit`}
                                                    className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-primary px-3 text-xs font-medium text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90"
                                                >
                                                    Ubah
                                                </Link>
                                            </div>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                {/* Mobile cards */}
                <section className="flex flex-col gap-3 lg:hidden">
                    {users.data.map((user) => (
                        <div key={user.id} className="rounded-xl border border-border bg-card p-4 neo-raised">
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0 flex-1">
                                    <p className="break-words font-medium text-foreground">{user.name}</p>
                                    <p className="break-words text-xs text-muted-foreground">{user.email}</p>
                                </div>
                                <span className="inline-flex shrink-0 items-center rounded-full border border-border bg-card px-2 py-0.5 text-xs font-medium text-muted-foreground">
                                    {roleLabels[user.current_role] ?? user.current_role}
                                </span>
                            </div>
                            <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-muted-foreground">
                                {user.current_role === 'Staff' && (
                                    <span className={cn('inline-flex items-center gap-1', user.staff ? 'text-green-700' : 'text-amber-700')}>
                                        <span className={cn('h-1.5 w-1.5 rounded-full', user.staff ? 'bg-green-500' : 'bg-amber-500')} />
                                        {user.staff ? 'Terhubung' : 'Belum terhubung'}
                                    </span>
                                )}
                                <span className="inline-flex items-center gap-1">
                                    <span className={cn('h-1.5 w-1.5 rounded-full', user.email_verified_at ? 'bg-green-500' : 'bg-amber-500')} />
                                    {user.email_verified_at ? 'Terverifikasi' : 'Belum terverifikasi'}
                                </span>
                            </div>
                            <div className="mt-3 flex gap-2">
                                <Link
                                    href={`/users/${user.id}`}
                                    className="flex-1 inline-flex h-9 items-center justify-center rounded-lg border border-border bg-card px-3 text-xs font-medium text-muted-foreground neo-raised active:neo-recessed hover:text-primary"
                                >
                                    Lihat
                                </Link>
                                <Link
                                    href={`/users/${user.id}/edit`}
                                    className="flex-1 inline-flex h-9 items-center justify-center rounded-lg bg-primary px-3 text-xs font-medium text-primary-foreground neo-raised active:neo-recessed hover:bg-primary/90"
                                >
                                    Ubah
                                </Link>
                            </div>
                        </div>
                    ))}
                </section>

                {/* Empty state */}
                {users.data.length === 0 && (
                    <section className="flex flex-col items-center justify-center rounded-xl border border-border bg-card px-6 py-12 text-center neo-sunken">
                        <div className="mb-3 flex h-11 w-11 items-center justify-center rounded-full border border-border bg-card text-muted-foreground/45 neo-raised">
                            {hasFilter ? <SearchX className="h-5 w-5" /> : <UserCog className="h-5 w-5" />}
                        </div>
                        <h3 className="text-sm font-semibold text-foreground">
                            {hasFilter ? 'Pengguna Tidak Ditemukan' : 'Belum Ada Pengguna'}
                        </h3>
                        {hasFilter && (
                            <button
                                type="button"
                                onClick={resetFilters}
                                className="mt-3 inline-flex h-10 items-center justify-center rounded-lg border border-border bg-card px-4 text-sm text-muted-foreground neo-raised active:neo-recessed"
                            >
                                Reset Filter
                            </button>
                        )}
                    </section>
                )}

                <Pagination
                    links={users.links}
                    from={users.from}
                    to={users.to}
                    total={users.total}
                />
            </div>
        </AdminDashboardLayout>
    );
}
