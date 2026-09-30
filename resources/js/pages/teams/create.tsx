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

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/dashboard' },
    { title: 'Tim Kerja', href: '/teams' },
    { title: 'Tambah', href: '/teams/create' },
];

export default function TeamCreate({
    staff,
    services,
}: {
    staff: Option[];
    services: Option[];
}) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Tambah Tim Kerja" />

            <div className="p-4 md:p-6">
                <Card className="mx-auto max-w-3xl">
                    <CardHeader>
                        <CardTitle>Tambah Tim Kerja</CardTitle>
                    </CardHeader>
                    <CardContent>
                        <TeamForm
                            action="/teams"
                            staff={staff}
                            services={services}
                            initial={{
                                code: '',
                                name: '',
                                description: '',
                                is_active: true,
                                staff_ids: [],
                                leader_staff_id: null,
                                service_ids: [],
                            }}
                        />
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
