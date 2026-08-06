import { Head, Link, router } from '@inertiajs/react';
import {
    Building2,
    CheckCircle2,
    Eye,
    FolderPlus,
    MoreHorizontal,
    Pencil,
    Plus,
    Search,
    Trash2,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Pagination } from '@/components/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, PaginatedData, WorkUnit, WorkUnitFilters } from '@/types';

type Props = {
    workUnits: PaginatedData<WorkUnit>;
    filters: WorkUnitFilters;
    can: {
        create: boolean;
    };
};

const breadcrumbs: BreadcrumbItem[] = [
    {
        title: 'Dashboard',
        href: '/dashboard',
    },
    {
        title: 'Master Data',
        href: '#',
    },
    {
        title: 'Work Units',
        href: '/work-units',
    },
];

export default function WorkUnitIndex({ workUnits, filters, can }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.is_active || 'all');
    const [sortBy, setSortBy] = useState(filters.sort_by || 'name');
    const [sortDirection, setSortDirection] = useState(
        filters.sort_direction || 'asc',
    );

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selectedWorkUnit, setSelectedWorkUnit] = useState<WorkUnit | null>(
        null,
    );
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (newOverrides: Partial<WorkUnitFilters> = {}) => {
        const currentParams = {
            search: search || undefined,
            is_active: statusFilter !== 'all' ? statusFilter : undefined,
            sort_by: sortBy,
            sort_direction: sortDirection,
            ...newOverrides,
        };

        router.get('/work-units', currentParams, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    };

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilters({ search });
    };

    const handleStatusChange = (val: string) => {
        setStatusFilter(val);
        applyFilters({ is_active: val !== 'all' ? val : undefined });
    };

    const handleSortChange = (field: string) => {
        const nextDirection =
            sortBy === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortBy(field);
        setSortDirection(nextDirection);
        applyFilters({ sort_by: field, sort_direction: nextDirection });
    };

    const handleDeleteClick = (workUnit: WorkUnit) => {
        setSelectedWorkUnit(workUnit);
        setDeleteModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!selectedWorkUnit) {
            return;
        }

        setIsDeleting(true);
        router.delete(`/work-units/${selectedWorkUnit.id}`, {
            onSuccess: () => {
                setDeleteModalOpen(false);
                setSelectedWorkUnit(null);
                toast.success('Work unit deleted successfully.');
            },
            onError: () => {
                toast.error('Failed to delete work unit.');
            },
            onFinish: () => {
                setIsDeleting(false);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Work Units - Master Data" />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Work Units
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Manage organizational divisions and work units
                            within the ministry.
                        </p>
                    </div>

                    {can.create && (
                        <Button asChild className="gap-2">
                            <Link href="/work-units/create">
                                <Plus className="h-4 w-4" />
                                Add Work Unit
                            </Link>
                        </Button>
                    )}
                </div>

                {/* Filters & Search */}
                <Card>
                    <CardContent className="p-4">
                        <form
                            onSubmit={handleSearchSubmit}
                            className="flex flex-col gap-3 sm:flex-row sm:items-center"
                        >
                            <div className="relative flex-1">
                                <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    type="search"
                                    placeholder="Search by code, name, or description..."
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    className="pl-9"
                                />
                            </div>

                            <div className="flex items-center gap-2">
                                <Select
                                    value={statusFilter}
                                    onValueChange={handleStatusChange}
                                >
                                    <SelectTrigger className="w-[140px]">
                                        <SelectValue placeholder="Status" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All Status
                                        </SelectItem>
                                        <SelectItem value="1">
                                            Active
                                        </SelectItem>
                                        <SelectItem value="0">
                                            Inactive
                                        </SelectItem>
                                    </SelectContent>
                                </Select>

                                <Button type="submit" variant="secondary">
                                    Search
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>

                {/* Table or Empty State */}
                {workUnits.data.length === 0 ? (
                    <Card className="flex flex-col items-center justify-center p-12 text-center">
                        <div className="flex h-16 w-16 items-center justify-center rounded-full bg-muted">
                            <Building2 className="h-8 w-8 text-muted-foreground" />
                        </div>
                        <h3 className="mt-4 text-lg font-semibold">
                            No work units found
                        </h3>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {search || statusFilter !== 'all'
                                ? 'No records match your search criteria. Try clearing the filter.'
                                : 'Get started by creating your first organizational work unit.'}
                        </p>
                        {can.create && (
                            <Button asChild className="mt-6 gap-2">
                                <Link href="/work-units/create">
                                    <FolderPlus className="h-4 w-4" />
                                    Add Work Unit
                                </Link>
                            </Button>
                        )}
                    </Card>
                ) : (
                    <Card>
                        <div className="overflow-x-auto">
                            <table className="w-full text-left text-sm">
                                <thead className="border-b bg-muted/50 text-xs font-medium uppercase text-muted-foreground">
                                    <tr>
                                        <th
                                            scope="col"
                                            className="cursor-pointer px-6 py-3.5 hover:text-foreground"
                                            onClick={() =>
                                                handleSortChange('code')
                                            }
                                        >
                                            <div className="flex items-center gap-1">
                                                Code
                                                {sortBy === 'code' && (
                                                    <span>
                                                        {sortDirection === 'asc'
                                                            ? '↑'
                                                            : '↓'}
                                                    </span>
                                                )}
                                            </div>
                                        </th>
                                        <th
                                            scope="col"
                                            className="cursor-pointer px-6 py-3.5 hover:text-foreground"
                                            onClick={() =>
                                                handleSortChange('name')
                                            }
                                        >
                                            <div className="flex items-center gap-1">
                                                Name
                                                {sortBy === 'name' && (
                                                    <span>
                                                        {sortDirection === 'asc'
                                                            ? '↑'
                                                            : '↓'}
                                                    </span>
                                                )}
                                            </div>
                                        </th>
                                        <th
                                            scope="col"
                                            className="hidden px-6 py-3.5 md:table-cell"
                                        >
                                            Description
                                        </th>
                                        <th
                                            scope="col"
                                            className="cursor-pointer px-6 py-3.5 hover:text-foreground"
                                            onClick={() =>
                                                handleSortChange('is_active')
                                            }
                                        >
                                            <div className="flex items-center gap-1">
                                                Status
                                                {sortBy === 'is_active' && (
                                                    <span>
                                                        {sortDirection === 'asc'
                                                            ? '↑'
                                                            : '↓'}
                                                    </span>
                                                )}
                                            </div>
                                        </th>
                                        <th
                                            scope="col"
                                            className="px-6 py-3.5 text-right"
                                        >
                                            Actions
                                        </th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-border">
                                    {workUnits.data.map((wu) => (
                                        <tr
                                            key={wu.id}
                                            className="transition-colors hover:bg-muted/40"
                                        >
                                            <td className="px-6 py-4 font-mono font-medium text-foreground">
                                                {wu.code}
                                            </td>
                                            <td className="px-6 py-4 font-medium text-foreground">
                                                <Link
                                                    href={`/work-units/${wu.id}`}
                                                    className="hover:underline"
                                                >
                                                    {wu.name}
                                                </Link>
                                            </td>
                                            <td className="hidden max-w-xs truncate px-6 py-4 text-muted-foreground md:table-cell">
                                                {wu.description || '-'}
                                            </td>
                                            <td className="px-6 py-4">
                                                {wu.is_active ? (
                                                    <Badge
                                                        variant="default"
                                                        className="gap-1 bg-emerald-600 text-white hover:bg-emerald-700"
                                                    >
                                                        <CheckCircle2 className="h-3 w-3" />
                                                        Active
                                                    </Badge>
                                                ) : (
                                                    <Badge
                                                        variant="secondary"
                                                        className="gap-1 text-muted-foreground"
                                                    >
                                                        <XCircle className="h-3 w-3" />
                                                        Inactive
                                                    </Badge>
                                                )}
                                            </td>
                                            <td className="px-6 py-4 text-right">
                                                <DropdownMenu>
                                                    <DropdownMenuTrigger
                                                        asChild
                                                    >
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            className="h-8 w-8"
                                                        >
                                                            <MoreHorizontal className="h-4 w-4" />
                                                            <span className="sr-only">
                                                                Actions
                                                            </span>
                                                        </Button>
                                                    </DropdownMenuTrigger>
                                                    <DropdownMenuContent align="end">
                                                        <DropdownMenuItem
                                                            asChild
                                                        >
                                                            <Link
                                                                href={`/work-units/${wu.id}`}
                                                                className="gap-2"
                                                            >
                                                                <Eye className="h-4 w-4" />
                                                                View Details
                                                            </Link>
                                                        </DropdownMenuItem>
                                                        {can.create && (
                                                            <>
                                                                <DropdownMenuItem
                                                                    asChild
                                                                >
                                                                    <Link
                                                                        href={`/work-units/${wu.id}/edit`}
                                                                        className="gap-2"
                                                                    >
                                                                        <Pencil className="h-4 w-4" />
                                                                        Edit
                                                                    </Link>
                                                                </DropdownMenuItem>
                                                                <DropdownMenuItem
                                                                    onClick={() =>
                                                                        handleDeleteClick(
                                                                            wu,
                                                                        )
                                                                    }
                                                                    className="gap-2 text-destructive focus:text-destructive"
                                                                >
                                                                    <Trash2 className="h-4 w-4" />
                                                                    Delete
                                                                </DropdownMenuItem>
                                                            </>
                                                        )}
                                                    </DropdownMenuContent>
                                                </DropdownMenu>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>

                        {/* Pagination */}
                        <div className="border-t px-6">
                            <Pagination
                                links={workUnits.links}
                                from={workUnits.from}
                                to={workUnits.to}
                                total={workUnits.total}
                            />
                        </div>
                    </Card>
                )}
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Delete Work Unit"
                description={`Are you sure you want to delete "${selectedWorkUnit?.name}" (${selectedWorkUnit?.code})? This will soft-delete the record.`}
                confirmText="Delete"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AppLayout>
    );
}
