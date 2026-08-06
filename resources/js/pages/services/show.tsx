import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    Calendar,
    CheckCircle2,
    ClipboardList,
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
import type { BreadcrumbItem, Service } from '@/types';

type Props = {
    service: Service;
    can: {
        update: boolean;
        delete: boolean;
    };
};

export default function ServiceShow({ service, can }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
        {
            title: 'Services',
            href: '/services',
        },
        {
            title: service.name,
            href: `/services/${service.id}`,
        },
    ];

    const [deleteModalOpen, setDeleteModalOpen] = useState(false);
    const [isDeleting, setIsDeleting] = useState(false);

    const handleConfirmDelete = () => {
        setIsDeleting(true);
        router.delete(`/services/${service.id}`, {
            onSuccess: () => {
                toast.success('Service deleted successfully.');
            },
            onError: () => {
                toast.error('Failed to delete service.');
                setIsDeleting(false);
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`${service.name} - Service Details`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div className="flex items-center gap-4">
                        <Button variant="outline" size="icon" asChild>
                            <Link href="/services">
                                <ArrowLeft className="h-4 w-4" />
                                <span className="sr-only">Back</span>
                            </Link>
                        </Button>
                        <div>
                            <h1 className="text-2xl font-bold tracking-tight">
                                {service.name}
                            </h1>
                            <p className="text-sm text-muted-foreground font-mono">
                                Code: {service.code}
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        {can.update && (
                            <Button variant="outline" asChild className="gap-2">
                                <Link href={`/services/${service.id}/edit`}>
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
                                <ClipboardList className="h-5 w-5 text-primary" />
                                Service Overview
                            </CardTitle>
                            <CardDescription>
                                Key operational and descriptive details for this
                                service.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-6">
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Service Code
                                    </span>
                                    <p className="font-mono text-base font-semibold text-foreground">
                                        {service.code}
                                    </p>
                                </div>

                                <div className="space-y-1">
                                    <span className="text-xs font-medium uppercase text-muted-foreground">
                                        Operational Status
                                    </span>
                                    <div>
                                        {service.is_active ? (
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
                                    Full Service Name
                                </span>
                                <p className="text-base font-medium text-foreground">
                                    {service.name}
                                </p>
                            </div>

                            <div className="space-y-1 border-t pt-4">
                                <span className="text-xs font-medium uppercase text-muted-foreground">
                                    Description & Scope
                                </span>
                                <p className="text-sm leading-relaxed text-muted-foreground">
                                    {service.description ||
                                        'No description provided for this service.'}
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
                                        {service.id}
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
                                            service.created_at,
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
                                            service.updated_at,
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
                title="Delete Service"
                description={`Are you sure you want to delete "${service.name}" (${service.code})? This will soft-delete the record.`}
                confirmText="Delete"
                variant="destructive"
                loading={isDeleting}
                onConfirm={handleConfirmDelete}
            />
        </AppLayout>
    );
}
