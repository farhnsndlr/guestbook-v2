import { Head, Link, router, usePage } from '@inertiajs/react';
import { Download, Eye, Search } from 'lucide-react';
import { useState } from 'react';
import { CorrespondenceStatusBadge } from '@/components/leadership-correspondence/status-badge';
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
import type {
    CorrespondencePage,
    CorrespondenceStatus,
} from '@/types/leadership-correspondence';
import { correspondenceStatuses } from '@/types/leadership-correspondence';

type Props = {
    correspondences: CorrespondencePage;
    filters: { search?: string; status?: string };
    canExport?: boolean;
    layout_variant?: 'admin' | 'staff' | 'front_office' | 'secretary';
};

const subject = (item: CorrespondencePage['data'][number]) =>
    item.visit ?? item.appointment;
const typeLabel = (item: CorrespondencePage['data'][number]) =>
    item.visit ? 'Kunjungan Langsung' : 'Janji Temu';

export default function LeadershipCorrespondenceIndex({
    correspondences,
    filters,
    canExport,
    layout_variant = 'staff',
}: Props) {
    const permissions =
        (
            usePage().props.auth as
                { user?: { permissions?: string[] } } | undefined
        )?.user?.permissions ?? [];
    const mayExport =
        canExport ?? permissions.includes('leadership-correspondence.export');
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? 'all');
    const query = Object.fromEntries(
        Object.entries({ search, status }).filter(
            ([, value]) => value && value !== 'all',
        ),
    );
    const apply = () =>
        router.get('/leadership-correspondences', query, {
            preserveState: true,
            replace: true,
        });

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Korespondensi Pimpinan" />
            <div className="flex min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                <section className="neo-subtle flex flex-col gap-3 rounded-xl border border-border bg-card p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-xl font-bold sm:text-2xl">
                            Korespondensi Pimpinan
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Tinjau permohonan pertemuan dan tindak lanjut
                            pimpinan.
                        </p>
                    </div>
                    {mayExport && (
                        <Button asChild variant="outline">
                            <a
                                href={`/leadership-correspondences/export?${new URLSearchParams(query).toString()}`}
                            >
                                <Download /> Export Excel
                            </a>
                        </Button>
                    )}
                </section>
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        apply();
                    }}
                    className="neo-sunken grid gap-3 rounded-xl border border-border bg-card p-3 md:grid-cols-[minmax(0,1fr)_18rem_auto]"
                >
                    <div className="relative">
                        <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            aria-label="Cari nama pengunjung"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Cari nama pengunjung..."
                            className="h-10 pl-9"
                        />
                    </div>
                    <Select value={status} onValueChange={setStatus}>
                        <SelectTrigger aria-label="Status">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Semua Status</SelectItem>
                            {correspondenceStatuses.map((value) => (
                                <SelectItem key={value} value={value}>
                                    {value}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Button type="submit">Terapkan</Button>
                </form>
                <section className="neo-subtle overflow-hidden rounded-xl border border-border bg-card">
                    <div className="divide-y divide-border md:hidden">
                        {correspondences.data.map((item) => (
                            <article key={item.id} className="space-y-3 p-4">
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <p className="truncate font-semibold">
                                            {subject(item)?.visitor.name ?? '—'}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            {typeLabel(item)} ·{' '}
                                            {item.id.slice(0, 8).toUpperCase()}
                                        </p>
                                    </div>
                                    <CorrespondenceStatusBadge
                                        status={item.status}
                                    />
                                </div>
                                <p className="line-clamp-2 text-sm">
                                    {subject(item)?.purpose ??
                                        subject(item)?.notes ??
                                        '—'}
                                </p>
                                <Button
                                    asChild
                                    variant="outline"
                                    className="w-full"
                                >
                                    <Link
                                        href={`/leadership-correspondences/${item.id}`}
                                    >
                                        <Eye /> Lihat Detail
                                    </Link>
                                </Button>
                            </article>
                        ))}
                    </div>
                    <div className="hidden overflow-x-auto md:block">
                        <table className="w-full text-sm">
                            <thead className="bg-muted/40 text-left text-xs text-muted-foreground">
                                <tr>
                                    <th className="p-4">Pengunjung</th>
                                    <th className="p-4">Aktivitas</th>
                                    <th className="p-4">Diajukan</th>
                                    <th className="p-4">Status</th>
                                    <th className="p-4 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {correspondences.data.map((item) => (
                                    <tr key={item.id}>
                                        <td className="p-4">
                                            <p className="font-semibold">
                                                {subject(item)?.visitor.name ??
                                                    '—'}
                                            </p>
                                            <p className="max-w-64 truncate text-xs text-muted-foreground">
                                                {subject(item)?.purpose ??
                                                    subject(item)?.notes ??
                                                    '—'}
                                            </p>
                                        </td>
                                        <td className="p-4">
                                            {typeLabel(item)}
                                        </td>
                                        <td className="p-4">
                                            {new Date(
                                                item.submitted_at,
                                            ).toLocaleDateString('id-ID')}
                                        </td>
                                        <td className="p-4">
                                            <CorrespondenceStatusBadge
                                                status={
                                                    item.status as CorrespondenceStatus
                                                }
                                            />
                                        </td>
                                        <td className="p-4 text-right">
                                            <Button
                                                asChild
                                                size="sm"
                                                variant="ghost"
                                            >
                                                <Link
                                                    href={`/leadership-correspondences/${item.id}`}
                                                >
                                                    <Eye /> Detail
                                                </Link>
                                            </Button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {!correspondences.data.length && (
                        <p className="p-10 text-center text-sm text-muted-foreground">
                            Korespondensi tidak ditemukan.
                        </p>
                    )}
                    <Pagination
                        {...correspondences}
                        className="border-t border-border p-4"
                    />
                </section>
            </div>
        </AdminDashboardLayout>
    );
}
