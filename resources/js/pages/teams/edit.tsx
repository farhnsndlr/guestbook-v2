import { Head } from '@inertiajs/react';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { BreadcrumbItem } from '@/types';
import { TeamForm } from './team-form';

type Option = {
    id: string;
    name: string;
    is_active: boolean;
};

type EditableTeam = {
    id: string;
    code: string;
    name: string;
    description: string | null;
    is_active: boolean;
    staff_ids: string[];
    leader_staff_id: string | null;
    service_ids: string[];
};

export default function TeamEdit({
    team,
    staff,
    services,
}: {
    team: EditableTeam;
    staff: Option[];
    services: Option[];
}) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Dashboard', href: '/dashboard' },
        { title: 'Tim Kerja', href: '/teams' },
        { title: team.name, href: `/teams/${team.id}` },
        { title: 'Ubah', href: `/teams/${team.id}/edit` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title={`Ubah ${team.name}`} />

            <div className="p-4 md:p-6">
                <Card className="mx-auto max-w-3xl">
                    <CardHeader>
                        <CardTitle>Ubah Tim Kerja</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <TeamForm
                            action={`/teams/${team.id}`}
                            staff={staff}
                            services={services}
                            initial={{ ...team, description: team.description ?? '' }}
                        />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
