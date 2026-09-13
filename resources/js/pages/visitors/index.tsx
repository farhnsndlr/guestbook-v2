import { Head, Link, router } from '@inertiajs/react';
import {
    ChevronDown,
    Download,
    Eye,
    Filter,
    Plus,
    RotateCcw,
    Search,
    Users,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Pagination } from '@/components/pagination';
import { Button, buttonVariants } from '@/components/ui/button';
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
import type { PaginatedData, Visitor, VisitorFilters } from '@/types';

type Props = {
    visitors: PaginatedData<Visitor>;
    filters: VisitorFilters;
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
        viewIdentity: boolean;
    };
    layout_variant: 'admin' | 'front_office' | 'staff';
};

const inputClass =
    'neo-recessed h-10 w-full rounded-lg border-0 bg-background text-sm focus-visible:ring-primary/20';

function StatusBadge({ active }: { active: boolean }) {
    return (
        <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-2.5 py-1 text-xs font-medium">
            <span
                className={cn(
                    'size-1.5 rounded-full',
                    active ? 'bg-emerald-500' : 'bg-muted-foreground/60',
                )}
            />
            <span
                className={
                    active
                        ? 'text-emerald-700 dark:text-emerald-400'
                        : 'text-muted-foreground'
                }
            >
                {active ? 'Aktif' : 'Tidak Aktif'}
            </span>
        </span>
    );
}

export default function VisitorIndex({
    visitors,
    filters,
    can,
    layout_variant,
}: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(
        filters.is_active !== undefined && filters.is_active !== ''
            ? String(filters.is_active)
            : 'all',
    );
    const [startDate, setStartDate] = useState(filters.start_date || '');
    const [endDate, setEndDate] = useState(filters.end_date || '');
    const [isExporting, setIsExporting] = useState(false);
    const [mobileFilterOpen, setMobileFilterOpen] = useState(false);

    const currentSortKey = (() => {
        const by = filters.sort_by || 'name';
        const dir = filters.sort_direction || 'asc';

        if (by === 'name' && dir === 'asc') {
            return 'name_asc';
        }

        if (by === 'name' && dir === 'desc') {
            return 'name_desc';
        }

        if (by === 'created_at' && dir === 'asc') {
            return 'oldest';
        }

        return 'latest';
    })();

    const [sortOption, setSortOption] = useState<string>(currentSortKey);

    const applyFilters = (overrides?: Partial<VisitorFilters>) => {
        let nextSortBy: string = filters.sort_by || 'name';
        let nextSortDir: 'asc' | 'desc' = filters.sort_direction || 'asc';

        if (overrides?.sort_by !== undefined) {
            nextSortBy = overrides.sort_by;
        }

        if (overrides?.sort_direction !== undefined) {
            nextSortDir = overrides.sort_direction;
        }

        const query: Record<string, string | undefined> = {
            search: search || undefined,
            is_active: statusFilter !== 'all' ? statusFilter : undefined,
            sort_by: nextSortBy,
            sort_direction: nextSortDir,
            start_date: startDate || undefined,
            end_date: endDate || undefined,
            ...overrides,
        };

        Object.keys(query).forEach((k) => {
            if (query[k] === undefined || query[k] === '') {
                delete query[k];
            }
        });

        router.get('/visitors', query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleSearchSubmit = (e: FormEvent) => {
        e.preventDefault();

        if (startDate && endDate && startDate > endDate) {
            toast.error('Tanggal mulai tidak boleh setelah tanggal akhir.');

            return;
        }

        applyFilters();
    };

    const handleSortOptionChange = (value: string) => {
        setSortOption(value);
        let sortBy = 'name';
        let sortDirection: 'asc' | 'desc' = 'asc';

        if (value === 'name_asc') {
            sortBy = 'name';
            sortDirection = 'asc';
        } else if (value === 'name_desc') {
            sortBy = 'name';
            sortDirection = 'desc';
        } else if (value === 'latest') {
            sortBy = 'created_at';
            sortDirection = 'desc';
        } else if (value === 'oldest') {
            sortBy = 'created_at';
            sortDirection = 'asc';
        }

        applyFilters({ sort_by: sortBy, sort_direction: sortDirection });
    };

    const exportVisitors = async () => {
        setIsExporting(true);
        const params = new URLSearchParams();

        if (search) {
            params.set('search', search);
        }

        if (statusFilter !== 'all') {
            params.set('is_active', statusFilter);
        }

        if (startDate) {
            params.set('start_date', startDate);
        }

        if (endDate) {
            params.set('end_date', endDate);
        }

        try {
            const response = await fetch(
                `/visitors/export?${params.toString()}`,
            );

            if (!response.ok) {
                throw new Error();
            }

            const blob = await response.blob();
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download =
                response.headers
                    .get('content-disposition')
                    ?.match(/filename="?([^";]+)"?/)?.[1] || 'Pengunjung.xlsx';
            link.click();
            URL.revokeObjectURL(url);
        } catch {
            toast.error('Export gagal. Silakan coba kembali.');
        } finally {
            setIsExporting(false);
        }
    };

    const resetFilters = () => {
        setSearch('');
        setStatusFilter('all');
        setStartDate('');
        setEndDate('');
        setSortOption('name_asc');
        router.get(
            '/visitors',
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    };

    const hasFilter =
        Boolean(search || startDate || endDate) || statusFilter !== 'all';

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Pengunjung" />

            <div className="mx-auto flex w-full max-w-7xl min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* 1. Header Halaman */}
                <section className="neo-subtle rounded-xl border border-border bg-card p-4 sm:p-5">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Pengunjung
                            </h1>
                            <p className="mt-0.5 text-xs text-muted-foreground sm:text-sm">
                                Kelola data master pengunjung dan riwayat
                                kunjungan.
                            </p>
                        </div>

                        {can.create && (
                            <Link
                                href="/visitors/create"
                                className={cn(
                                    buttonVariants({ size: 'default' }),
                                    'neo-raised inline-flex h-10 w-full shrink-0 items-center justify-center gap-1.5 px-4 text-xs font-semibold sm:w-auto sm:text-sm',
                                )}
                            >
                                <Plus className="size-4" />
                                Tambah Pengunjung
                            </Link>
                        )}
                    </div>
                </section>

                {/* 2. Panel Filter */}
                <section className="neo-sunken rounded-xl bg-background p-4 sm:p-5">
                    <form
                        onSubmit={handleSearchSubmit}
                        className="flex flex-col gap-4"
                    >
                        {/* Baris 1: Search Full Width */}
                        <div className="relative w-full">
                            <Search className="absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                aria-label="Cari pengunjung"
                                placeholder="Cari nama, telepon, atau nomor identitas..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className={cn(inputClass, 'pl-10')}
                            />
                        </div>

                        {/* Desktop Controls */}
                        <div className="hidden flex-col gap-4 md:flex">
                            {/* Baris 2: Grid 12 Kolom (3 | 3 | 3 | 3) */}
                            <div className="grid grid-cols-12 items-end gap-3">
                                <div className="col-span-3 flex flex-col gap-1.5">
                                    <label
                                        htmlFor="start_date_desktop"
                                        className="text-xs font-medium text-muted-foreground"
                                    >
                                        Tanggal Mulai
                                    </label>
                                    <Input
                                        id="start_date_desktop"
                                        type="date"
                                        value={startDate}
                                        onChange={(e) =>
                                            setStartDate(e.target.value)
                                        }
                                        className={inputClass}
                                    />
                                </div>

                                <div className="col-span-3 flex flex-col gap-1.5">
                                    <label
                                        htmlFor="end_date_desktop"
                                        className="text-xs font-medium text-muted-foreground"
                                    >
                                        Tanggal Akhir
                                    </label>
                                    <Input
                                        id="end_date_desktop"
                                        type="date"
                                        value={endDate}
                                        onChange={(e) =>
                                            setEndDate(e.target.value)
                                        }
                                        className={inputClass}
                                    />
                                </div>

                                <div className="col-span-3 flex flex-col gap-1.5">
                                    <label
                                        htmlFor="status_select_desktop"
                                        className="text-xs font-medium text-muted-foreground"
                                    >
                                        Status
                                    </label>
                                    <Select
                                        value={statusFilter}
                                        onValueChange={setStatusFilter}
                                    >
                                        <SelectTrigger
                                            id="status_select_desktop"
                                            aria-label="Status"
                                            className={inputClass}
                                        >
                                            <SelectValue placeholder="Semua Status" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="all">
                                                Semua Status
                                            </SelectItem>
                                            <SelectItem value="1">
                                                Aktif
                                            </SelectItem>
                                            <SelectItem value="0">
                                                Tidak Aktif
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>

                                <div className="col-span-3">
                                    <Button
                                        type="submit"
                                        className="neo-raised h-10 w-full text-xs font-semibold sm:text-sm"
                                    >
                                        Terapkan Filter
                                    </Button>
                                </div>
                            </div>

                            {/* Baris 3: Reset di Kiri, Export Excel di Kanan */}
                            <div className="flex items-center justify-between border-t border-border/60 pt-3">
                                <div>
                                    {hasFilter && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            onClick={resetFilters}
                                            className="neo-subtle h-9 gap-1.5 border-border bg-card px-3 text-xs text-muted-foreground hover:text-foreground"
                                        >
                                            <RotateCcw className="size-3.5" />
                                            Reset Filter
                                        </Button>
                                    )}
                                </div>

                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={isExporting}
                                    onClick={exportVisitors}
                                    className="neo-raised h-9 gap-1.5 border-border bg-card px-3 text-xs font-medium text-foreground hover:bg-muted/40"
                                >
                                    <Download className="size-3.5" />
                                    {isExporting
                                        ? 'Mempersiapkan...'
                                        : 'Export Excel'}
                                </Button>
                            </div>
                        </div>

                        {/* Mobile Controls */}
                        <div className="flex flex-col gap-3 md:hidden">
                            <div className="flex items-center justify-between gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        setMobileFilterOpen(!mobileFilterOpen)
                                    }
                                    className="neo-subtle h-9 flex-1 justify-between border-border bg-card px-3 text-xs"
                                >
                                    <span className="inline-flex items-center gap-1.5">
                                        <Filter className="size-3.5 text-primary" />
                                        Filter Lanjutan
                                    </span>
                                    <ChevronDown
                                        className={cn(
                                            'size-3.5 transition-transform',
                                            mobileFilterOpen && 'rotate-180',
                                        )}
                                    />
                                </Button>

                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={isExporting}
                                    onClick={exportVisitors}
                                    className="neo-raised h-9 gap-1.5 border-border bg-card px-3 text-xs font-medium"
                                >
                                    <Download className="size-3.5" />
                                    Export
                                </Button>
                            </div>

                            {mobileFilterOpen && (
                                <div className="flex flex-col gap-3 border-t border-border/60 pt-3">
                                    <div className="flex flex-col gap-1.5">
                                        <label
                                            htmlFor="start_date_mobile"
                                            className="text-xs font-medium text-muted-foreground"
                                        >
                                            Tanggal Mulai
                                        </label>
                                        <Input
                                            id="start_date_mobile"
                                            type="date"
                                            value={startDate}
                                            onChange={(e) =>
                                                setStartDate(e.target.value)
                                            }
                                            className={inputClass}
                                        />
                                    </div>

                                    <div className="flex flex-col gap-1.5">
                                        <label
                                            htmlFor="end_date_mobile"
                                            className="text-xs font-medium text-muted-foreground"
                                        >
                                            Tanggal Akhir
                                        </label>
                                        <Input
                                            id="end_date_mobile"
                                            type="date"
                                            value={endDate}
                                            onChange={(e) =>
                                                setEndDate(e.target.value)
                                            }
                                            className={inputClass}
                                        />
                                    </div>

                                    <div className="flex flex-col gap-1.5">
                                        <label
                                            htmlFor="status_select_mobile"
                                            className="text-xs font-medium text-muted-foreground"
                                        >
                                            Status
                                        </label>
                                        <Select
                                            value={statusFilter}
                                            onValueChange={setStatusFilter}
                                        >
                                            <SelectTrigger
                                                id="status_select_mobile"
                                                aria-label="Status"
                                                className={inputClass}
                                            >
                                                <SelectValue placeholder="Semua Status" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="all">
                                                    Semua Status
                                                </SelectItem>
                                                <SelectItem value="1">
                                                    Aktif
                                                </SelectItem>
                                                <SelectItem value="0">
                                                    Tidak Aktif
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="flex gap-2 pt-1">
                                        <Button
                                            type="submit"
                                            className="neo-raised h-10 flex-1 text-xs font-semibold"
                                        >
                                            Terapkan Filter
                                        </Button>
                                        {hasFilter && (
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={resetFilters}
                                                className="neo-subtle h-10 border-border bg-card px-3 text-xs text-muted-foreground"
                                            >
                                                <RotateCcw className="size-3.5" />
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            )}
                        </div>
                    </form>
                </section>

                {/* 3. Panel Tabel & Data (Mengikuti Pola Riwayat Pertemuan) */}
                <section className="neo-sunken min-w-0 overflow-hidden rounded-xl bg-background">
                    {/* Header Panel */}
                    <div className="flex flex-col gap-3 border-b border-border px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <div>
                            <h2 className="font-semibold text-foreground">
                                Daftar Pengunjung
                            </h2>
                            <p className="mt-0.5 text-xs text-muted-foreground">
                                {visitors.total} pengunjung ditemukan
                            </p>
                        </div>

                        <div className="flex items-center gap-2">
                            <span className="text-xs font-medium text-muted-foreground">
                                Urutkan:
                            </span>
                            <Select
                                value={sortOption}
                                onValueChange={handleSortOptionChange}
                            >
                                <SelectTrigger
                                    aria-label="Urutkan Pengunjung"
                                    className="neo-subtle h-9 w-[150px] border-border bg-card text-xs"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="name_asc">
                                        Nama A–Z
                                    </SelectItem>
                                    <SelectItem value="name_desc">
                                        Nama Z–A
                                    </SelectItem>
                                    <SelectItem value="latest">
                                        Terbaru
                                    </SelectItem>
                                    <SelectItem value="oldest">
                                        Terlama
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    </div>

                    {visitors.data.length === 0 ? (
                        <div className="px-6 py-12 text-center">
                            <div className="neo-subtle mb-4 inline-flex size-14 items-center justify-center rounded-full border border-border bg-card text-muted-foreground/50">
                                <Users className="size-6" />
                            </div>
                            <h3 className="text-sm font-semibold text-foreground">
                                {hasFilter
                                    ? 'Pengunjung Tidak Ditemukan'
                                    : 'Belum Ada Pengunjung'}
                            </h3>
                            <p className="mx-auto mt-1 max-w-sm text-xs text-muted-foreground">
                                {hasFilter
                                    ? 'Tidak ada pengunjung yang sesuai dengan filter yang dipilih.'
                                    : 'Belum ada data master pengunjung yang tersedia.'}
                            </p>
                        </div>
                    ) : (
                        <>
                            {/* Desktop Table */}
                            <div className="hidden overflow-x-auto md:block">
                                <table className="w-full text-left text-sm">
                                    <thead>
                                        <tr className="border-b border-border bg-muted/30 text-xs font-semibold tracking-[0.05em] text-muted-foreground/80 uppercase">
                                            <th
                                                style={{ width: '30%' }}
                                                className="px-5 py-4 font-semibold"
                                            >
                                                PENGUNJUNG
                                            </th>
                                            <th
                                                style={{ width: '25%' }}
                                                className="px-5 py-4 font-semibold"
                                            >
                                                INSTANSI
                                            </th>
                                            <th
                                                style={{ width: '20%' }}
                                                className="px-5 py-4 font-semibold"
                                            >
                                                TELEPON
                                            </th>
                                            <th
                                                style={{ width: '15%' }}
                                                className="px-5 py-4 font-semibold"
                                            >
                                                STATUS
                                            </th>
                                            <th
                                                style={{ width: '10%' }}
                                                className="px-5 py-4 text-right font-semibold"
                                            >
                                                AKSI
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border/50">
                                        {visitors.data.map((v) => (
                                            <tr
                                                key={v.id}
                                                className="transition-colors hover:bg-muted/20"
                                            >
                                                <td className="px-5 py-4">
                                                    <p className="font-medium break-words text-foreground">
                                                        {v.name}
                                                    </p>
                                                    <p className="mt-0.5 text-xs break-words text-muted-foreground">
                                                        {v.contact_email ||
                                                            'Email belum tersedia'}
                                                    </p>
                                                    {can.viewIdentity &&
                                                        (v.identification_number ||
                                                            v.identification_type) && (
                                                            <p className="mt-0.5 text-xs font-medium text-muted-foreground">
                                                                {[
                                                                    v.identification_type,
                                                                    v.identification_number,
                                                                ]
                                                                    .filter(
                                                                        Boolean,
                                                                    )
                                                                    .join(
                                                                        ' - ',
                                                                    )}
                                                            </p>
                                                        )}
                                                </td>
                                                <td className="px-5 py-4 text-sm text-foreground">
                                                    <span className="line-clamp-2">
                                                        {v.institution_name ||
                                                            '—'}
                                                    </span>
                                                </td>
                                                <td className="px-5 py-4 text-sm text-foreground tabular-nums">
                                                    {v.phone || '—'}
                                                </td>
                                                <td className="px-5 py-4">
                                                    <StatusBadge
                                                        active={v.is_active}
                                                    />
                                                </td>
                                                <td className="px-5 py-4 text-right">
                                                    <Link
                                                        href={`/visitors/${v.id}`}
                                                        className="neo-raised active:neo-recessed inline-flex h-9 items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-medium text-muted-foreground transition-colors hover:text-primary"
                                                    >
                                                        <Eye className="size-3.5" />
                                                        Detail
                                                    </Link>
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>

                            {/* Mobile Card List */}
                            <div className="space-y-3 p-4 md:hidden">
                                {visitors.data.map((v) => (
                                    <article
                                        key={v.id}
                                        className="neo-sunken rounded-xl bg-card p-4"
                                    >
                                        <div className="flex flex-wrap items-start justify-between gap-2">
                                            <div className="min-w-0 flex-1">
                                                <p className="font-semibold break-words text-foreground">
                                                    {v.name}
                                                </p>
                                                {can.viewIdentity &&
                                                    (v.identification_number ||
                                                        v.identification_type) && (
                                                        <p className="mt-0.5 text-xs font-medium text-muted-foreground">
                                                            {[
                                                                v.identification_type,
                                                                v.identification_number,
                                                            ]
                                                                .filter(Boolean)
                                                                .join(' - ')}
                                                        </p>
                                                    )}
                                            </div>
                                            <StatusBadge active={v.is_active} />
                                        </div>

                                        <div className="mt-3 grid grid-cols-2 gap-2 border-t border-border/40 pt-2 text-xs">
                                            <div>
                                                <span className="text-muted-foreground">
                                                    Instansi:
                                                </span>{' '}
                                                <span className="font-medium text-foreground">
                                                    {v.institution_name || '—'}
                                                </span>
                                            </div>
                                            <div>
                                                <span className="text-muted-foreground">
                                                    Telepon:
                                                </span>{' '}
                                                <span className="font-medium text-foreground tabular-nums">
                                                    {v.phone || '—'}
                                                </span>
                                            </div>
                                        </div>

                                        <div className="mt-3 flex justify-end border-t border-border/40 pt-2.5">
                                            <Link
                                                href={`/visitors/${v.id}`}
                                                className="neo-raised active:neo-recessed inline-flex h-9 w-full items-center justify-center gap-1.5 rounded-lg border border-border bg-card px-3 text-xs font-medium text-muted-foreground transition-colors hover:text-primary sm:w-auto"
                                            >
                                                <Eye className="size-3.5" />
                                                Detail
                                            </Link>
                                        </div>
                                    </article>
                                ))}
                            </div>
                        </>
                    )}

                    {/* Footer & Pagination */}
                    <Pagination
                        links={visitors.links}
                        from={visitors.from}
                        to={visitors.to}
                        total={visitors.total}
                        className="border-t border-border p-4"
                    />
                </section>
            </div>
        </AdminDashboardLayout>
    );
}
