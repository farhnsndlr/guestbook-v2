import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Users } from 'lucide-react';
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
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem, Team, WorkUnit } from '@/types';

type Props = {
    team: Team;
    workUnits: WorkUnit[];
};

export default function TeamEdit({ team, workUnits }: Props) {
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
        {
            title: 'Edit',
            href: `/teams/${team.id}/edit`,
        },
    ];

    const { data, setData, put, processing, errors } = useForm({
        work_unit_id: team.work_unit_id,
        code: team.code,
        name: team.name,
        description: team.description || '',
        is_active: team.is_active,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        put(`/teams/${team.id}`, {
            onSuccess: () => {
                toast.success('Team updated successfully.');
            },
            onError: () => {
                toast.error('Please check the form for errors.');
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Edit ${team.name} - Master Data`} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex items-center gap-4">
                    <Button variant="outline" size="icon" asChild>
                        <Link href="/teams">
                            <ArrowLeft className="h-4 w-4" />
                            <span className="sr-only">Back</span>
                        </Link>
                    </Button>
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            Edit Team
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Update code, name, work unit, and status for{' '}
                            <span className="font-medium text-foreground">
                                {team.name}
                            </span>
                        </p>
                    </div>
                </div>

                <div className="max-w-2xl">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg font-semibold">
                                <Users className="h-5 w-5 text-primary" />
                                Team Information
                            </CardTitle>
                            <CardDescription>
                                Modify the organizational team settings.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleSubmit} className="space-y-6">
                                {/* Work Unit Field */}
                                <div className="space-y-2">
                                    <Label htmlFor="work_unit_id">
                                        Work Unit{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <Select
                                        value={data.work_unit_id}
                                        onValueChange={(val) =>
                                            setData('work_unit_id', val)
                                        }
                                    >
                                        <SelectTrigger id="work_unit_id">
                                            <SelectValue placeholder="Select a work unit..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {workUnits.map((wu) => (
                                                <SelectItem
                                                    key={wu.id}
                                                    value={wu.id}
                                                >
                                                    {wu.code} - {wu.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.work_unit_id} />
                                </div>

                                {/* Code Field */}
                                <div className="space-y-2">
                                    <Label htmlFor="code">
                                        Team Code{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="code"
                                        type="text"
                                        placeholder="e.g. TMPT"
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
                                        Team Name{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </Label>
                                    <Input
                                        id="name"
                                        type="text"
                                        placeholder="e.g. Tim Kerja Pendidikan Tinggi"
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
                                        placeholder="Brief description of team responsibilities or tasks..."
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
                                        Active status (visible for visitor appointment selection)
                                    </Label>
                                </div>

                                {/* Actions */}
                                <div className="flex items-center justify-end gap-3 pt-4 border-t">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        asChild
                                    >
                                        <Link href="/teams">Cancel</Link>
                                    </Button>
                                    <Button
                                        type="submit"
                                        disabled={processing}
                                    >
                                        {processing && <Spinner />}
                                        Update Team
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
