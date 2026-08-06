import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Building2,
    Calendar,
    CheckCircle2,
    Clock,
    Hash,
    Pencil,
    Trash2,
    Users,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, Team } from '@/types';

type Props = {
    team: Team;
    can: {
        update: boolean;
        delete: boolean;
    };
};

export default function TeamShow({ team, can }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Teams',
            href: '/teams',
        },
        {
            title: team.name,
            href: `/teams/${team.id}`,
        },
    ];

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/teams/${team.id}`, {
            onSuccess: () => {
                toast.success('Team deleted successfully.');
            },
            onError: () => {
                toast.error('Failed to delete team.');
                setIsDeleting(false);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${team.name} - Team Details`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex items-center gap-4">
                        <Button variant="outline" size="icon" asChild>
                            <Link href="/teams">
                                <ArrowLeft className="h-4 w-4" />
                                <span className="sr-only">Back</span>
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight">
                                {team.name}
                            </h1>
                            <p className="text-sm text-muted-foreground font-mono">
                                Code: {team.code}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        {can.update && (
                            <Button variant="outline" asChild className="gap-2">
                                <Link href={`/teams/${team.id}/edit`}>
                                    <Pencil className="h-4 w-4" />
                                    Edit
                                </Link>
                            </Button>
                        )}
                        {can.delete && (
                            <Button
                                variant="destructive"
                                onClick={() => setDeleteModalOpen(true)}
                                className="gap-2"
                            >
                                <Trash2 className="h-4 w-4" />
                                Delete
                            </Button>
                        )}
                    </div>
                </div>

                {/* Details Grid */}
                <div className="grid gap-6 md:grid-cols-3">
                    <Card className="md:col-span-2">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg font-semibold">
                                <Users className="h-5 w-5 text-primary" />
                                Team Overview
                            </CardTitle>
                            <CardDescription>
                                Key operational and descriptive details for this
                                team.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Team Code
                                    </span>
                                    <p className="font-mono text-base font-semibold text-foreground">
                                        {team.code}
                                    </p>
                                </div>

                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Operational Status
                                    </span>
                                    <div>
                                        {team.is_active ? (
                                            <Badge
                                                variant="default"
                                                className="gap-1 bg-emerald-600 text-white"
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
                                    </div>
                                </div>
                            </div>

                            {team.work_unit && (
                                <div className="space-y-1 border-t pt-4">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Parent Work Unit
                                    </span>
                                    <div className="flex items-center gap-2">
                                        <Building2 className="h-4 w-4 text-muted-foreground" />
                                        <Link
                                            href={`/work-units/${team.work_unit.id}`}
                                            className="text-base font-medium text-foreground hover:underline"
                                        >
                                            {team.work_unit.name}
                                        </Link>
                                        <span className="font-mono text-sm text-muted-foreground">
                                            ({team.work_unit.code})
                                        </span>
                                    </div>
                                </div>
                            )}

                            <div className="space-y-1 border-t pt-4">
                                <span className="text-xs font-medium uppercase text-muted-foreground">
                                    Full Team Name
                                </span>
                                <p className="text-base font-medium text-foreground">
                                    {team.name}
                                </p>
                            </div>

                            <div className="space-y-1 border-t pt-4">
                                <span className="text-xs font-medium uppercase text-muted-foreground">
                                    Description & Scope
                                </span>
                                <p className="text-sm leading-relaxed text-muted-foreground">
                                    {team.description ||
                                        'No description provided for this team.'}
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    {/* Metadata Card */}
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base font-semibold">
                                System Metadata
                            </CardTitle>
                            <CardDescription>
                                Audit and tracking identifiers
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4 text-sm">
                            <div className="flex items-start gap-3">
                                <Hash className="mt-0.5 h-4 w-4 text-muted-foreground shrink-0" />
                                <div className="space-y-0.5 overflow-hidden">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        UUID Key
                                    </p>
                                    <p className="font-mono text-xs text-foreground truncate">
                                        {team.id}
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-start gap-3 border-t pt-3">
                                <Calendar className="mt-0.5 h-4 w-4 text-muted-foreground shrink-0" />
                                <div className="space-y-0.5">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        Created At
                                    </p>
                                    <p className="text-xs text-foreground">
                                        {new Date(
                                            team.created_at,
                                        ).toLocaleString()}
                                    </p>
                                </div>
                            </div>

                            <div className="flex items-start gap-3 border-t pt-3">
                                <Clock className="mt-0.5 h-4 w-4 text-muted-foreground shrink-0" />
                                <div className="space-y-0.5">
                                    <p className="text-xs font-medium text-muted-foreground">
                                        Last Updated
                                    </p>
                                    <p className="text-xs text-foreground">
                                        {new Date(
                                            team.updated_at,
                                        ).toLocaleString()}
                                    </p>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                </div>
            </div>

            {/* Confirmation Dialog */}
            <ConfirmationDialog
                open={deleteModalOpen}
                onOpenChange={setDeleteModalOpen}
                title="Delete Team"
                description={`Are you sure you want to delete "${team.name}" (${team.code})? This will soft-delete the record.`}
                confirmText="Delete"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AppLayout>
    );
}
