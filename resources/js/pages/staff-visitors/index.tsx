import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowDownAZ,
    ArrowUpAZ,
    Clock3,
    Eye,
    Search,
    Users,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { PaginatedData } from '@/types';

type VisitorRow = {
    id: string;
    name: string;
    contact_email: string | null;
    institution_name: string | null;
    phone: string | null;
    last_activity_at: string | null;
    last_activity_type: 'visit' | 'appointment' | null;
};
type Props = {
    visitors: PaginatedData<VisitorRow>;
    filters: {
        search: string;
        sort_by: string;
        sort_direction: 'asc' | 'desc';
    };
    layout_variant: 'staff';
};

function latestActivity(visitor: VisitorRow): string {
    if (!visitor.last_activity_at) {
        return 'Belum ada aktivitas';
    }

    return new Date(visitor.last_activity_at).toLocaleString('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Jakarta',
    });
}

export default function StaffVisitorIndex({
    visitors,
    filters,
    layout_variant,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const visit = (overrides: Record<string, string> = {}) =>
        router.get(
            '/pegawai/pengunjung',
            {
                search: search || undefined,
                sort_by: filters.sort_by,
                sort_direction: filters.sort_direction,
                ...overrides,
            },
            { preserveState: true, preserveScroll: true, replace: true },
        );
    const submit = (event: FormEvent) => {
        event.preventDefault();
        visit();
    };
    const sort = (sortBy: string) =>
        visit({
            sort_by: sortBy,
            sort_direction:
                filters.sort_by === sortBy && filters.sort_direction === 'asc'
                    ? 'desc'
                    : 'asc',
        });
    const returnTo = `/pegawai/pengunjung${window.location.search}`;

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Pengunjung" />
            <main className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                <header className="neo-subtle rounded-xl bg-background p-4">
                    <h1 className="text-xl font-bold sm:text-2xl">
                        Pengunjung
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Pengunjung dengan aktivitas yang ditugaskan kepada Anda.
                    </p>
                </header>
                <form
                    onSubmit={submit}
                    className="neo-sunken flex flex-col gap-2 rounded-xl bg-background p-3 sm:flex-row"
                >
                    <label className="relative min-w-0 flex-1">
                        <span className="sr-only">Cari pengunjung</span>
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Cari nama, email, instansi, atau telepon"
                            className="neo-recessed h-10 border-0 pl-9"
                        />
                    </label>
                    <Button className="neo-raised w-full sm:w-auto">
                        Cari
                    </Button>
                </form>
                <section className="neo-sunken overflow-hidden rounded-xl bg-background">
                    <div className="hidden overflow-x-auto md:block">
                        <table className="w-full text-left text-sm">
                            <thead>
                                <tr className="bg-muted/30 text-xs text-muted-foreground uppercase">
                                    <th className="px-4 py-3">
                                        <button
                                            onClick={() => sort('name')}
                                            className="inline-flex items-center gap-1"
                                        >
                                            Pengunjung{' '}
                                            {filters.sort_by === 'name' &&
                                                (filters.sort_direction ===
                                                'asc' ? (
                                                    <ArrowDownAZ className="size-3.5" />
                                                ) : (
                                                    <ArrowUpAZ className="size-3.5" />
                                                ))}
                                        </button>
                                    </th>
                                    <th className="px-4 py-3">Instansi</th>
                                    <th className="px-4 py-3">Telepon</th>
                                    <th className="px-4 py-3">
                                        <button
                                            onClick={() =>
                                                sort('last_activity_at')
                                            }
                                            className="inline-flex items-center gap-1"
                                        >
                                            Aktivitas Terakhir{' '}
                                            <Clock3 className="size-3.5" />
                                        </button>
                                    </th>
                                    <th className="px-4 py-3 text-right">
                                        Aksi
                                    </th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border/50">
                                {visitors.data.map((visitor) => (
                                    <tr key={visitor.id}>
                                        <td className="px-4 py-3">
                                            <strong className="block break-words">
                                                {visitor.name}
                                            </strong>
                                            <span className="mt-1 block text-xs break-words text-muted-foreground">
                                                {visitor.contact_email ||
                                                    'Email belum tersedia'}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 break-words text-muted-foreground">
                                            {visitor.institution_name || '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {visitor.phone || '—'}
                                        </td>
                                        <td className="px-4 py-3">
                                            {latestActivity(visitor)}
                                        </td>
                                        <td className="px-4 py-3 text-right">
                                            <Link
                                                href={`/pegawai/pengunjung/${visitor.id}?${new URLSearchParams({ return_to: returnTo })}`}
                                                className="neo-raised inline-flex h-9 items-center gap-1.5 rounded-lg px-3 text-xs font-semibold text-primary"
                                            >
                                                <Eye className="size-4" />
                                                Detail
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <div className="divide-y divide-border/50 md:hidden">
                        {visitors.data.map((visitor) => (
                            <article key={visitor.id} className="p-4">
                                <div className="flex items-start justify-between gap-3">
                                    <div className="min-w-0">
                                        <h2 className="font-semibold break-words">
                                            {visitor.name}
                                        </h2>
                                        <p className="mt-1 text-xs break-words text-muted-foreground">
                                            {visitor.contact_email ||
                                                'Email belum tersedia'}
                                        </p>
                                        <p className="mt-1 text-sm break-words text-muted-foreground">
                                            {visitor.institution_name || '—'}
                                        </p>
                                    </div>
                                    <Link
                                        href={`/pegawai/pengunjung/${visitor.id}?${new URLSearchParams({ return_to: returnTo })}`}
                                        aria-label={`Detail ${visitor.name}`}
                                        className="neo-raised flex size-9 shrink-0 items-center justify-center rounded-lg text-primary"
                                    >
                                        <Eye className="size-4" />
                                    </Link>
                                </div>
                                <dl className="mt-3 grid grid-cols-2 gap-3 text-xs">
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Telepon
                                        </dt>
                                        <dd className="mt-1 break-all">
                                            {visitor.phone || '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-muted-foreground">
                                            Aktivitas terakhir
                                        </dt>
                                        <dd className="mt-1">
                                            {latestActivity(visitor)}
                                        </dd>
                                    </div>
                                </dl>
                            </article>
                        ))}
                    </div>
                    {visitors.data.length === 0 && (
                        <div className="flex min-h-56 flex-col items-center justify-center p-5 text-center">
                            <Users className="size-8 text-muted-foreground/40" />
                            <p className="mt-3 text-sm text-muted-foreground">
                                Belum ada pengunjung yang ditugaskan kepada Anda
                            </p>
                        </div>
                    )}
                    <Pagination
                        links={visitors.links}
                        from={visitors.from}
                        to={visitors.to}
                        total={visitors.total}
                        className="border-t border-border p-4"
                    />
                </section>
            </main>
        </AdminDashboardLayout>
    );
}
