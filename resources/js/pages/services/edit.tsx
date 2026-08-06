import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ClipboardList } from 'lucide-react';
import { toast } from 'sonner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, Service } from '@/types';

type Props = {
    service: Service;
};

export default function ServiceEdit({ service }: Props) {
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
        {
            title: 'Edit',
            href: `/services/${service.id}/edit`,
        },
    ];

    const { data, setData, put, processing, errors } = useForm({
        code: service.code,
        name: service.name,
        description: service.description || '',
        is_active: service.is_active,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        put(`/services/${service.id}`, {
            onSuccess: () => {
                toast.success('Service updated successfully.');
            },
            onError: () => {
                toast.error('Please check the form for errors.');
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit ${service.name} - Master Data`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-center gap-4">
                    <Button variant="outline" size="icon" asChild>
                        <Link href="/services">
                            <ArrowLeft className="h-4 w-4" />
                            <span className="sr-only">Back</span>
                        </Link>
                    </Button>
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Edit Service
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Update code, name, and operational status for{' '}
                            <span className="font-medium text-foreground">
                                {service.name}
                            </span>
                        </p>
                    </div>
                </div>

                <div className="max-w-2xl">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg font-semibold">
                                <ClipboardList className="h-5 w-5 text-primary" />
                                Service Information
                            </CardTitle>
                            <CardDescription>
                                Modify the visitor service type settings.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleSubmit} className="space-y-6">
                                {/* Code Field */}
                                <div className="space-y-2">
                                    <Label htmlFor="code">
                                        Service Code{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="code"
                                        type="text"
                                        placeholder="e.g. KONSULTASI"
                                        value={data.code}
                                        onChange={(e) =>
                                            setData('code', e.target.value)
                                        }
                                        required
                                        className="font-mono uppercase"
                                    />
                                    <InputError message={errors.code} />
                                </div>

                                {/* Name Field */}
                                <div className="space-y-2">
                                    <Label htmlFor="name">
                                        Service Name{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="name"
                                        type="text"
                                        placeholder="e.g. Konsultasi"
                                        value={data.name}
                                        onChange={(e) =>
                                            setData('name', e.target.value)
                                        }
                                        required
                                    />
                                    <InputError message={errors.name} />
                                </div>

                                {/* Description Field */}
                                <div className="space-y-2">
                                    <Label htmlFor="description">
                                        Description{' '}
                                        <span className="text-xs text-muted-foreground">
                                            (Optional)
                                        </span>
                                    </Label>
                                    <textarea
                                        id="description"
                                        rows={3}
                                        className="flex min-h-[80px] w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs placeholder:text-muted-foreground focus-visible:border-ring focus-visible:outline-hidden focus-visible:ring-2 focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50"
                                        placeholder="Brief description of the service type..."
                                        value={data.description}
                                        onChange={(e) =>
                                            setData(
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                    />
                                    <InputError message={errors.description} />
                                </div>

                                {/* Active Status */}
                                <div className="flex items-center space-x-2 pt-2">
                                    <Checkbox
                                        id="is_active"
                                        checked={data.is_active}
                                        onCheckedChange={(checked) =>
                                            setData('is_active', Boolean(checked))
                                        }
                                    />
                                    <Label
                                        htmlFor="is_active"
                                        className="text-sm font-medium leading-none cursor-pointer"
                                    >
                                        Active status (available for visitor
                                        selection)
                                    </Label>
                                </div>

                                {/* Actions */}
                                <div className="flex items-center justify-end gap-3 pt-4 border-t">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        asChild
                                    >
                                        <Link href="/services">Cancel</Link>
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                    >
                                        {processing && <Spinner />}
                                        Update Service
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
