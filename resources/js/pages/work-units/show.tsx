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
import type { BreadcrumbItem, WorkUnit } from '@/types';

type Props = {
    workUnit: WorkUnit;
    can: {
        update: boolean;
        delete: boolean;
    };
};

export default function WorkUnitShow({ workUnit, can }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Work Units',
            href: '/work-units',
        },
        {
            title: workUnit.name,
            href: `/work-units/${workUnit.id}`,
        },
    ];

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/work-units/${workUnit.id}`, {
            onSuccess: () => {
                toast.success('Work unit deleted successfully.');
            },
            onError: () => {
                toast.error('Failed to delete work unit.');
                setIsDeleting(false);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${workUnit.name} - Work Unit Details`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex items-center gap-4">
                        <Button variant="outline" size="icon" asChild>
                            <Link href="/work-units">
                                <ArrowLeft className="h-4 w-4" />
                                <span className="sr-only">Back</span>
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight">
                                {workUnit.name}
                            </h1>
                            <p className="text-sm text-muted-foreground font-mono">
                                Code: {workUnit.code}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        {can.update && (
                            <Button variant="outline" asChild className="gap-2">
                                <Link href={`/work-units/${workUnit.id}/edit`}>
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
                                <Building2 className="h-5 w-5 text-primary" />
                                Organization Overview
                            </CardTitle>
                            <CardDescription>
                                Key operational and descriptive details for this
                                work unit.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Work Unit Code
                                    </span>
                                    <p className="font-mono text-base font-semibold text-foreground">
                                        {workUnit.code}
                                    </p>
                                </div>

                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Operational Status
                                    </span>
                                    <div>
                                        {workUnit.is_active ? (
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

                            <div className="space-y-1 border-t pt-4">
                                <span className="text-xs font-medium uppercase text-muted-foreground">
                                    Full Organizational Name
                                </span>
                                <p className="text-base font-medium text-foreground">
                                    {workUnit.name}
                                </p>
                            </div>

                            <div className="space-y-1 border-t pt-4">
                                <span className="text-xs font-medium uppercase text-muted-foreground">
                                    Description & Scope
                                </span>
                                <p className="text-sm leading-relaxed text-muted-foreground">
                                    {workUnit.description ||
                                        'No description provided for this work unit.'}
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
                                        {workUnit.id}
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
                                            workUnit.created_at,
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
                                            workUnit.updated_at,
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
                title="Delete Work Unit"
                description={`Are you sure you want to delete "${workUnit.name}" (${workUnit.code})? This will soft-delete the record.`}
                confirmText="Delete"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AppLayout>
    );
}
