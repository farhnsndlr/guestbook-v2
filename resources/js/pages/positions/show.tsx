import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Briefcase,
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
import type { BreadcrumbItem, Position } from '@/types';

type Props = {
    position: Position;
    can: {
        update: boolean;
        delete: boolean;
    };
};

export default function PositionShow({ position, can }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Positions',
            href: '/positions',
        },
        {
            title: position.name,
            href: `/positions/${position.id}`,
        },
    ];

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/positions/${position.id}`, {
            onSuccess: () => {
                toast.success('Position deleted successfully.');
            },
            onError: () => {
                toast.error('Failed to delete position.');
                setIsDeleting(false);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${position.name} - Position Details`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex items-center gap-4">
                        <Button variant="outline" size="icon" asChild>
                            <Link href="/positions">
                                <ArrowLeft className="h-4 w-4" />
                                <span className="sr-only">Back</span>
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight">
                                {position.name}
                            </h1>
                            <p className="text-sm text-muted-foreground font-mono">
                                Code: {position.code}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        {can.update && (
                            <Button variant="outline" asChild className="gap-2">
                                <Link href={`/positions/${position.id}/edit`}>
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
                                <Briefcase className="h-5 w-5 text-primary" />
                                Position Overview
                            </CardTitle>
                            <CardDescription>
                                Key operational and descriptive details for this
                                position.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Position Code
                                    </span>
                                    <p className="font-mono text-base font-semibold text-foreground">
                                        {position.code}
                                    </p>
                                </div>

                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Operational Status
                                    </span>
                                    <div>
                                        {position.is_active ? (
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
                                    Full Position Title
                                </span>
                                <p className="text-base font-medium text-foreground">
                                    {position.name}
                                </p>
                            </div>

                            <div className="space-y-1 border-t pt-4">
                                <span className="text-xs font-medium uppercase text-muted-foreground">
                                    Description & Scope
                                </span>
                                <p className="text-sm leading-relaxed text-muted-foreground">
                                    {position.description ||
                                        'No description provided for this position.'}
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
                                        {position.id}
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
                                            position.created_at,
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
                                            position.updated_at,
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
                title="Delete Position"
                description={`Are you sure you want to delete "${position.name}" (${position.code})? This will soft-delete the record.`}
                confirmText="Delete"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AppLayout>
    );
}
