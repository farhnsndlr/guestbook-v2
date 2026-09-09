import { Head, Link, router } from '@inertiajs/react';
import {
    Eye,
    MessageSquare,
    MoreVertical,
    Search,
    SearchX,
    Star,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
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
import type { Feedback, FeedbackFilters, PaginatedData } from '@/types';

type Props = {
    feedback: PaginatedData<Feedback>;
    filters: FeedbackFilters;
    can: { delete: boolean };
    layout_variant: 'admin' | 'staff' | 'front_office';
    serviceOptions: Array<{ id: string; name: string }>;
};

function initials(name?: string | null): string {
    return (
        (name ?? '')
            .split(/\s+/)
            .filter(Boolean)
            .slice(0, 2)
            .map((part) => part[0]?.toUpperCase() ?? '')
            .join('') || '?'
    );
}

function Rating({ rating }: { rating: number }) {
    return (
        <span
            className="inline-flex items-center gap-1"
            aria-label={`Rating ${rating} dari 5`}
        >
            <span className="flex gap-0.5" aria-hidden="true">
                {Array.from({ length: 5 }, (_, i) => (
                    <Star
                        key={i}
                        className={cn(
                            'h-4 w-4',
                            i < rating
                                ? 'fill-amber-400 text-amber-400'
                                : 'text-muted-foreground/25',
                        )}
                    />
                ))}
            </span>
            <span className="text-xs text-muted-foreground">{rating}/5</span>
        </span>
    );
}

function VisitorIdentity({ feedback }: { feedback: Feedback }) {
    return (
        <div className="flex items-center gap-3">
            <div className="neo-sunken flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-card text-xs font-semibold text-primary">
                {initials(feedback.visit?.visitor?.name)}
            </div>
            <div className="min-w-0">
                <Link
                    href={`/visitors/${feedback.visit?.visitor?.id}`}
                    className="block truncate text-sm font-semibold text-foreground hover:text-primary"
                >
                    {feedback.visit?.visitor?.name ?? '-'}
                </Link>
                <p className="truncate text-xs text-muted-foreground">
                    {feedback.visit?.visitor?.institution_name || '—'}
                </p>
            </div>
        </div>
    );
}

function formatDate(iso: string): string {
    const d = new Date(iso);

    if (isNaN(d.getTime())) {
return iso;
}

    return d.toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    });
}

function RowActions({
    feedback,
    canDelete,
    onDelete,
}: {
    feedback: Feedback;
    canDelete: boolean;
    onDelete: (f: Feedback) => void;
}) {
    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    aria-label="Aksi feedback"
                    className="h-8 w-8 text-muted-foreground hover:bg-primary/10 hover:text-primary"
                >
                    <MoreVertical className="h-4 w-4" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                className="neo-raised border-border bg-card"
            >
                <DropdownMenuItem
                    asChild
                    className="text-sm text-muted-foreground hover:bg-primary/10 hover:text-primary focus:bg-primary/10"
                >
                    <Link
                        href={`/feedback/${feedback.id}`}
                        className="flex items-center gap-2"
                    >
                        <Eye className="h-4 w-4" />
                        Lihat Detail
                    </Link>
                </DropdownMenuItem>
                {canDelete && (
                    <DropdownMenuItem
                        onClick={() => onDelete(feedback)}
                        className="flex cursor-pointer items-center gap-2 text-sm text-destructive hover:bg-destructive/10 focus:bg-destructive/10"
                    >
                        <Trash2 className="h-4 w-4" />
                        Hapus
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}

export default function FeedbackIndex({
    feedback,
    filters,
    can,
    layout_variant,
    serviceOptions,
}: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [serviceId, setServiceId] = useState(filters.service_id || 'all');
    const [sortBy, setSortBy] = useState(filters.sort_by || 'submitted_at');
    const [sortDirection, setSortDirection] = useState(
        filters.sort_direction || 'desc',
    );

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selected, setSelected] = useState<Feedback | null>(null);

    const applyFilters = () => {
        router.get(
            '/feedback',
            {
                search: search || undefined,
                service_id: serviceId === 'all' ? undefined : serviceId,
                sort_by: sortBy,
                sort_direction: sortDirection,
            },
            { preserveState: true, replace: true },
        );
    };

    const handleDelete = (f: Feedback) => {
        setSelected(f);
        setDeleteModalOpen(true);
    };
    const [deleting, setDeleting] = useState(false);
    const handleConfirmDelete = () => {
        if (!selected || deleting) {
return;
}

        setDeleting(true);
        router.delete(`/feedback/${selected.id}`, {
            onSuccess: () => {
                setDeleting(false);
                setDeleteModalOpen(false);
                toast.success('Feedback dihapus.');
            },
            onError: () => {
                setDeleting(false);
                toast.error('Gagal menghapus feedback.');
            },
        });
    };

    const hasFilter = Boolean(search || serviceId !== 'all');

    const resetFilters = () => {
        setSearch('');
        setServiceId('all');
        router.get('/feedback', {}, { preserveState: true, replace: true });
    };

    const handleSort = (field: string) => {
        const next =
            sortBy === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortBy(field);
        setSortDirection(next);
        router.get(
            '/feedback',
            {
                search: search || undefined,
                service_id: serviceId === 'all' ? undefined : serviceId,
                sort_by: field,
                sort_direction: next,
            },
            { preserveState: true, replace: true },
        );
    };

    const sortArrow = (field: string) =>
        sortBy === field ? (
            <span className="text-primary">
                {sortDirection === 'asc' ? '↑' : '↓'}
            </span>
        ) : null;

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Feedback" />

            <div className="mx-auto flex w-full max-w-6xl min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header */}
                <section className="neo-raised rounded-xl border border-border bg-card px-4 py-4">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground">
                            Feedback
                        </h1>
                        <p className="mt-0.5 text-sm text-muted-foreground">
                            Kelola dan pantau masukan dari pengunjung.
                        </p>
                    </div>
                </section>

                {/* Search */}
                <section className="neo-sunken rounded-xl border border-border bg-card p-3">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            applyFilters();
                        }}
                        className="flex flex-col gap-2 sm:flex-row sm:items-center"
                    >
                        <div className="relative flex-1">
                            <Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                type="search"
                                aria-label="Cari feedback"
                                placeholder="Cari pengunjung, layanan, atau komentar..."
                                value={search}
                                onChange={(e) => setSearch(e.target.value)}
                                className="h-10 rounded-lg border border-border bg-card pl-9 text-sm text-foreground placeholder:text-muted-foreground/60"
                            />
                        </div>

                        <Select value={serviceId} onValueChange={setServiceId}>
                            <SelectTrigger
                                aria-label="Filter layanan"
                                className="h-10 w-full rounded-lg border-border bg-card sm:w-56"
                            >
                                <SelectValue placeholder="Semua Layanan" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    Semua Layanan
                                </SelectItem>
                                {serviceOptions.map((service) => (
                                    <SelectItem
                                        key={service.id}
                                        value={service.id}
                                    >
                                        {service.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <div className="flex flex-wrap items-center gap-2">
                            <Button
                                type="submit"
                                className="neo-raised active:neo-recessed h-10 rounded-lg bg-primary px-4 text-sm text-primary-foreground hover:bg-primary/90"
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

                {/* Data Surface */}
                {feedback.data.length === 0 ? (
                    <section className="neo-sunken flex flex-col items-center justify-center rounded-xl border border-border bg-card px-6 py-12 text-center">
                        <div className="neo-raised mb-4 flex h-14 w-14 items-center justify-center rounded-full border border-border bg-card text-muted-foreground/50">
                            {hasFilter ? (
                                <SearchX className="h-6 w-6" />
                            ) : (
                                <MessageSquare className="h-6 w-6" />
                            )}
                        </div>
                        <h3 className="text-sm font-semibold text-foreground">
                            {hasFilter
                                ? 'Feedback Tidak Ditemukan'
                                : 'Belum Ada Feedback'}
                        </h3>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {hasFilter
                                ? 'Tidak ada feedback yang sesuai dengan pencarian atau filter.'
                                : 'Belum ada feedback yang diberikan pengunjung.'}
                        </p>
                        {hasFilter && (
                            <button
                                type="button"
                                onClick={resetFilters}
                                className="neo-raised active:neo-recessed mt-4 inline-flex h-10 items-center gap-1.5 rounded-lg border border-border bg-card px-4 text-xs font-medium text-primary"
                            >
                                Reset Filter
                            </button>
                        )}
                    </section>
                ) : (
                    <section className="neo-sunken overflow-hidden rounded-xl border border-border bg-card">
                        {/* Desktop Table */}
                        <div className="hidden lg:block">
                            <table className="w-full text-left text-sm">
                                <thead>
                                    <tr className="border-b border-border text-xs tracking-wide text-muted-foreground uppercase">
                                        <th className="px-4 py-3 font-semibold">
                                            Pengunjung
                                        </th>
                                        <th className="px-4 py-3 font-semibold">
                                            Layanan
                                        </th>
                                        <th className="px-4 py-3 font-semibold">
                                            Rating
                                        </th>
                                        <th className="px-4 py-3 font-semibold">
                                            Komentar
                                        </th>
                                        <th
                                            className="cursor-pointer px-4 py-3 font-semibold hover:text-primary"
                                            onClick={() =>
                                                handleSort('submitted_at')
                                            }
                                        >
                                            <span className="flex items-center gap-1">
                                                Tanggal{' '}
                                                {sortArrow('submitted_at')}
                                            </span>
                                        </th>
                                        <th className="px-4 py-3 text-right font-semibold">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {feedback.data.map((f) => (
                                        <tr
                                            key={f.id}
                                            className="hover:bg-primary/[0.02]"
                                        >
                                            <td className="px-4 py-3">
                                                <VisitorIdentity feedback={f} />
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="truncate text-sm font-medium text-foreground">
                                                    {f.visit?.service?.name ??
                                                        '-'}
                                                </p>
                                                {f.visit?.service?.code && (
                                                    <p className="text-xs text-muted-foreground">
                                                        {f.visit.service.code}
                                                    </p>
                                                )}
                                            </td>
                                            <td className="px-4 py-3">
                                                <Rating rating={f.rating} />
                                            </td>
                                            <td className="px-4 py-3">
                                                <p className="line-clamp-2 max-w-[240px] text-sm text-muted-foreground">
                                                    {f.comment || (
                                                        <span className="text-muted-foreground/60 italic">
                                                            Tanpa komentar
                                                        </span>
                                                    )}
                                                </p>
                                            </td>
                                            <td className="px-4 py-3 text-xs text-muted-foreground">
                                                {formatDate(f.submitted_at)}
                                            </td>
                                            <td className="px-4 py-3 text-right">
                                                <RowActions
                                                    feedback={f}
                                                    canDelete={can.delete}
                                                    onDelete={handleDelete}
                                                />
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {/* Tablet / Mobile Cards */}
                        <div className="divide-y divide-border lg:hidden">
                            {feedback.data.map((f) => (
                                <div
                                    key={f.id}
                                    className="flex items-start justify-between gap-3 p-4"
                                >
                                    <div className="min-w-0 flex-1">
                                        <div className="flex items-center gap-3">
                                            <div className="neo-sunken flex h-9 w-9 shrink-0 items-center justify-center rounded-full border border-border bg-card text-xs font-semibold text-primary">
                                                {initials(
                                                    f.visit?.visitor?.name,
                                                )}
                                            </div>
                                            <div className="min-w-0">
                                                <Link
                                                    href={`/feedback/${f.id}`}
                                                    className="block text-sm font-semibold break-words text-foreground"
                                                >
                                                    {f.visit?.visitor?.name ??
                                                        '-'}
                                                </Link>
                                                <p className="text-xs break-words text-muted-foreground">
                                                    {f.visit?.visitor
                                                        ?.institution_name ||
                                                        'Tanpa instansi'}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="mt-2 space-y-0.5">
                                            <p className="truncate text-sm font-medium text-foreground">
                                                {f.visit?.service?.name ?? '-'}
                                            </p>
                                            <Rating rating={f.rating} />
                                            <p className="line-clamp-2 text-sm text-muted-foreground">
                                                {f.comment || (
                                                    <span className="text-muted-foreground/60 italic">
                                                        Tanpa komentar
                                                    </span>
                                                )}
                                            </p>
                                            <p className="text-xs text-muted-foreground/70">
                                                {formatDate(f.submitted_at)}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="shrink-0">
                                        <RowActions
                                            feedback={f}
                                            canDelete={can.delete}
                                            onDelete={handleDelete}
                                        />
                                    </div>
                                </div>
                            ))}
                        </div>

                        {/* Pagination */}
                        <div className="border-t border-border p-4">
                            <Pagination
                                links={feedback.links}
                                from={feedback.from}
                                to={feedback.to}
                                total={feedback.total}
                            />
                        </div>
                    </section>
                )}
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Hapus Feedback"
                description={`Hapus feedback dari "${selected?.visit?.visitor?.name}"?`}
                confirmText="Hapus"
                variant="destructive"
                onConfirm={handleConfirmDelete}
                loading={deleting}
            />
        </AdminDashboardLayout>
    );
}
