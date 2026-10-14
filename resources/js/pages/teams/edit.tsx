import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/components/ui/button';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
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
    return (
        <AdminDashboardLayout>
            <Head title={`Ubah ${team.name} - Tim Kerja`} />

            <div className="space-y-6">
                <div className="flex items-center gap-3">
                    <Button variant="outline" size="icon" asChild className="h-9 w-9 rounded-xl shadow-sm">
                        <Link href="/teams">
                            <ArrowLeft className="h-4 w-4" />
                            <span className="sr-only">Kembali</span>
                        </Link>
                    </Button>
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground">
                            Ubah Tim Kerja
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Perbarui unit kerja, anggota, dan penugasan layanan untuk {team.name}.
                        </p>
                    </div>
                </div>

                <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-6 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)]">
                    <TeamForm
                        action={`/teams/${team.id}`}
                        staff={staff}
                        services={services}
                        initial={{ ...team, description: team.description ?? '' }}
                    />
                </div>
            </div>
        </AdminDashboardLayout>
    );
}
