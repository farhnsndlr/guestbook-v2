import { Head, Link, router } from '@inertiajs/react';
import {
    CheckCircle2,
    Eye,
    FolderPlus,
    MoreHorizontal,
    Pencil,
    Plus,
    Search,
    Trash2,
    Users,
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
import type { BreadcrumbItem, PaginatedData, Team, TeamFilters, WorkUnit } from '@/types';

type Props = {
    teams: PaginatedData<Team>;
    workUnits: WorkUnit[];
    filters: TeamFilters;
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
        title: 'Teams',
        href: '/teams',
    },
];

export default function TeamIndex({ teams, workUnits, filters, can }: Props) {
    const [search, setSearch] = useState(filters.search || '');
    const [statusFilter, setStatusFilter] = useState(filters.is_active || 'all');
    const [workUnitFilter, setWorkUnitFilter] = useState(filters.work_unit_id || 'all');
    const [sortBy, setSortBy] = useState(filters.sort_by || 'name');
    const [sortDirection, setSortDirection] = useState(
        filters.sort_direction || 'asc',
    );

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [selectedTeam, setSelectedTeam] = useState<Team | null>(null);
    const [isDeleting, setIsDeleting] = useState(false);

    const applyFilters = (newOverrides: Partial<TeamFilters> = {}) => {
        const currentParams = {
            search: search || undefined,
            is_active: statusFilter !== 'all' ? statusFilter : undefined,
            work_unit_id: workUnitFilter !== 'all' ? workUnitFilter : undefined,
            sort_by: sortBy,
            sort_direction: sortDirection,
            ...newOverrides,
        };

        router.get('/teams', currentParams, {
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

    const handleWorkUnitChange = (val: string) => {
        setWorkUnitFilter(val);
        applyFilters({ work_unit_id: val !== 'all' ? val : undefined });
    };

    const handleSortChange = (field: string) => {
        const nextDirection =
            sortBy === field && sortDirection === 'asc' ? 'desc' : 'asc';
        setSortBy(field);
        setSortDirection(nextDirection);
        applyFilters({ sort_by: field, sort_direction: nextDirection });
    };

    const handleDeleteClick = (team: Team) => {
        setSelectedTeam(team);
        setDeleteModalOpen(true);
    };

    const handleConfirmDelete = () => {
        if (!selectedTeam) {
            return;
        }

        setIsDeleting(true);
        router.delete(`/teams/${selectedTeam.id}`, {
            onSuccess: () => {
                setDeleteModalOpen(false);
                setSelectedTeam(null);
                toast.success('Team deleted successfully.');
            },
            onError: () => {
                toast.error('Failed to delete team.');
            },
            onFinish: () => {
                setIsDeleting(false);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Teams - Master Data" />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Teams
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Manage organizational teams within work units.
                        </p>
                    </div>

                    {can.create && (
                        <Button asChild className="gap-2">
                            <Link href="/teams/create">
                                <Plus className="h-4 w-4" />
                                Add Team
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
                                    value={workUnitFilter}
                                    onValueChange={handleWorkUnitChange}
                                >
                                    <SelectTrigger className="w-[160px]">
                                        <SelectValue placeholder="Work Unit" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All Work Units
                                        </SelectItem>
                                        {workUnits.map((wu) => (
                                            <SelectItem key={wu.id} value={wu.id}>
                                                {wu.code}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>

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
                {teams.data.length === 0 ? (
                    <Card className="flex flex-col items-center justify-center p-12 text-center">
                        <div className="flex h-16 w-16 items-center justify-center rounded-full bg-muted">
                            <Users className="h-8 w-8 text-muted-foreground" />
                        </div>
                        <h3 className="mt-4 text-lg font-semibold">
                            No teams found
                        </h3>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {search || statusFilter !== 'all' || workUnitFilter !== 'all'
                                ? 'No records match your search criteria. Try clearing the filter.'
                                : 'Get started by creating your first organizational team.'}
                        </p>
                        {can.create && (
                            <Button asChild className="mt-6 gap-2">
                                <Link href="/teams/create">
                                    <FolderPlus className="h-4 w-4" />
                                    Add Team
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
                                            Work Unit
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
                                    {teams.data.map((team) => (
                                        <tr
                                            key={team.id}
                                            className="transition-colors hover:bg-muted/40"
                                        >
                                            <td className="px-6 py-4 font-mono font-medium text-foreground">
                                                {team.code}
                                            </td>
                                            <td className="px-6 py-4 font-medium text-foreground">
                                                <Link
                                                    href={`/teams/${team.id}`}
                                                    className="hover:underline"
                                                >
                                                    {team.name}
                                                </Link>
                                            </td>
                                            <td className="hidden px-6 py-4 text-muted-foreground md:table-cell">
                                                {team.work_unit ? (
                                                    <Link
                                                        href={`/work-units/${team.work_unit.id}`}
                                                        className="hover:underline"
                                                    >
                                                        {team.work_unit.code} - {team.work_unit.name}
                                                    </Link>
                                                ) : (
                                                    '-'
                                                )}
                                            </td>
                                            <td className="hidden max-w-xs truncate px-6 py-4 text-muted-foreground md:table-cell">
                                                {team.description || '-'}
                                            </td>
                                            <td className="px-6 py-4">
                                                {team.is_active ? (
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
                                                                href={`/teams/${team.id}`}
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
                                                                        href={`/teams/${team.id}/edit`}
                                                                        className="gap-2"
                                                                    >
                                                                        <Pencil className="h-4 w-4" />
                                                                        Edit
                                                                    </Link>
                                                                </DropdownMenuItem>
                                                                <DropdownMenuItem
                                                                    onClick={() =>
                                                                        handleDeleteClick(
                                                                            team,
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
                                links={teams.links}
                                from={teams.from}
                                to={teams.to}
                                total={teams.total}
                            />
                        </div>
                    </Card>
                )}
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Delete Team"
                description={`Are you sure you want to delete "${selectedTeam?.name}" (${selectedTeam?.code})? This will soft-delete the record.`}
                confirmText="Delete"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AppLayout>
    );
}
