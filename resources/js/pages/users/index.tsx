import { Head, Link, router } from '@inertiajs/react';
import { Search, SearchX, UserCog, UserPlus } from 'lucide-react';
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

            <main className="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-4 p-4">
                <section className="rounded-xl border border-white/40 bg-[#f0f2f5] px-4 py-4 neo-raised">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-[#0d1c2e]">Manajemen Pengguna</h1>
                        <p className="mt-0.5 text-sm text-[#404751]">Kelola akun dan akses pengguna sistem.</p>
                    </div>
                    {can.manage && (
                        <div className="mt-4 flex justify-end">
                            <Link
                                href="/users/create"
                                className="inline-flex h-10 items-center justify-center gap-1.5 rounded-lg bg-[#067ac1] px-4 text-sm font-medium text-white neo-raised active:neo-recessed"
                            >
                                <UserPlus className="h-4 w-4" />
                                Tambah Pengguna
                            </Link>
                        </div>
                    )}
                </section>

                <section className="rounded-xl border border-white/40 bg-[#f0f2f5] p-3 neo-sunken">
                    <form
                        onSubmit={(e) => { e.preventDefault(); applyFilters(); }}
                        className="flex flex-col gap-2 lg:flex-row lg:items-center"
                    >
                        <div className="relative flex-1">
                            <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-[#404751]" />
                            <Input
                                type="search"
                                aria-label="Cari pengguna"
                                placeholder="Cari nama atau email..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="h-10 rounded-lg border border-white/40 bg-[#f0f2f5] pl-9 text-sm text-[#0d1c2e] placeholder:text-[#404751]/50"
                            />
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            <Select value={roleFilter} onValueChange={(v) => { setRoleFilter(v); }}>
                                <SelectTrigger aria-label="Filter peran" className="h-10 w-[160px] rounded-lg border border-white/40 bg-[#f0f2f5] text-sm">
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
                                <SelectTrigger aria-label="Filter status" className="h-10 w-[150px] rounded-lg border border-white/40 bg-[#f0f2f5] text-sm">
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
                                className="h-10 rounded-lg bg-[#067ac1] px-4 text-sm text-white neo-raised active:neo-recessed"
                            >
                                Cari
                            </Button>

                            {hasFilter && (
                                <Button
                                    type="button"
                                    variant="ghost"
                                    onClick={resetFilters}
                                    className="h-10 rounded-lg px-3 text-sm text-[#404751] hover:bg-[#067ac1]/5 hover:text-[#067ac1]"
                                >
                                    Reset
                                </Button>
                            )}
                        </div>
                    </form>
                </section>

                {/* Desktop table */}
                <section className="hidden rounded-xl border border-white/40 bg-[#f0f2f5] neo-raised lg:block">
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="border-b border-white/40 text-xs uppercase tracking-[0.05em] text-[#404751]/60">
                                    <th className="px-4 py-3 font-semibold">Pengguna</th>
                                    <th className="px-4 py-3 font-semibold">Peran</th>
                                    <th className="px-4 py-3 font-semibold">Profil Pegawai</th>
                                    <th className="px-4 py-3 font-semibold">Status</th>
                                    <th className="px-4 py-3 text-right font-semibold">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                {users.data.map((user) => (
                                    <tr key={user.id} className="border-b border-white/30 last:border-0 hover:bg-[#067ac1]/[0.02]">
                                        <td className="px-4 py-3">
                                            <p className="font-medium text-[#0d1c2e]">{user.name}</p>
                                            <p className="text-xs text-[#404751]">{user.email}</p>
                                        </td>
                                        <td className="px-4 py-3">
                                            <span className="inline-flex items-center rounded-full border border-white/40 bg-[#f0f2f5] px-2 py-0.5 text-xs font-medium text-[#404751]">
                                                {roleLabels[user.current_role] ?? user.current_role}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3">
                                            {user.current_role === 'Staff' ? (
                                                user.staff ? (
                                                    <span className="inline-flex items-center gap-1 text-xs text-green-700">
                                                        <span className="h-1.5 w-1.5 rounded-full bg-green-500" />
                                                        Terhubung
                                                    </span>
                                                ) : (
                                                    <span className="inline-flex items-center gap-1 text-xs text-amber-700">
                                                        <span className="h-1.5 w-1.5 rounded-full bg-amber-500" />
                                                        Belum terhubung
                                                    </span>
                                                )
                                            ) : (
                                                <span className="text-xs text-[#404751]/50">—</span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3">
                                            <span className="inline-flex items-center gap-1 text-xs">
                                                <span className={cn('h-1.5 w-1.5 rounded-full', user.email_verified_at ? 'bg-green-500' : 'bg-amber-500')} />
                                                <span className="text-[#404751]">{user.email_verified_at ? 'Terverifikasi' : 'Belum terverifikasi'}</span>
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <div className="flex items-center justify-end gap-2">
                                                <Link
                                                    href={`/users/${user.id}`}
                                                    className="inline-flex h-9 items-center justify-center rounded-lg border border-white/40 bg-[#f0f2f5] px-3 text-xs font-medium text-[#404751] neo-raised active:neo-recessed hover:text-[#067ac1]"
                                                >
                                                    Lihat
                                                </Link>
                                                <Link
                                                    href={`/users/${user.id}/edit`}
                                                    className="inline-flex h-9 items-center justify-center gap-1.5 rounded-lg bg-[#067ac1] px-3 text-xs font-medium text-white neo-raised active:neo-recessed"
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
                        <div key={user.id} className="rounded-xl border border-white/40 bg-[#f0f2f5] p-4 neo-raised">
                            <div className="flex items-start justify-between gap-3">
                                <div className="min-w-0">
                                    <p className="truncate font-medium text-[#0d1c2e]">{user.name}</p>
                                    <p className="truncate text-xs text-[#404751]">{user.email}</p>
                                </div>
                                <span className="inline-flex shrink-0 items-center rounded-full border border-white/40 bg-[#f0f2f5] px-2 py-0.5 text-xs font-medium text-[#404751]">
                                    {roleLabels[user.current_role] ?? user.current_role}
                                </span>
                            </div>
                            <div className="mt-3 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-[#404751]">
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
                                    className="inline-flex h-9 items-center justify-center rounded-lg border border-white/40 bg-[#f0f2f5] px-3 text-xs font-medium text-[#404751] neo-raised active:neo-recessed hover:text-[#067ac1]"
                                >
                                    Lihat
                                </Link>
                                <Link
                                    href={`/users/${user.id}/edit`}
                                    className="inline-flex h-9 items-center justify-center rounded-lg bg-[#067ac1] px-3 text-xs font-medium text-white neo-raised active:neo-recessed"
                                >
                                    Ubah
                                </Link>
                            </div>
                        </div>
                    ))}
                </section>

                {/* Empty state */}
                {users.data.length === 0 && (
                    <section className="flex flex-col items-center justify-center rounded-xl border border-white/40 bg-[#f0f2f5] px-6 py-12 text-center neo-sunken">
                        <div className="mb-3 flex h-11 w-11 items-center justify-center rounded-full border border-white/40 bg-[#f0f2f5] text-[#404751]/45 neo-raised">
                            {hasFilter ? <SearchX className="h-5 w-5" /> : <UserCog className="h-5 w-5" />}
                        </div>
                        <h3 className="text-sm font-semibold text-[#0d1c2e]">
                            {hasFilter ? 'Pengguna Tidak Ditemukan' : 'Belum Ada Pengguna'}
                        </h3>
                        {hasFilter && (
                            <button
                                type="button"
                                onClick={resetFilters}
                                className="mt-3 inline-flex h-10 items-center justify-center rounded-lg border border-white/40 bg-[#f0f2f5] px-4 text-sm text-[#404751] neo-raised active:neo-recessed"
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
            </main>
        </AdminDashboardLayout>
    );
}
