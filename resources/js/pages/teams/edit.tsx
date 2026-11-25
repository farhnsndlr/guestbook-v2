import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { TeamForm } from './team-form';
import type { ServiceOption, StaffOption } from './team-form';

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
    staff: StaffOption[];
    services: ServiceOption[];
}) {
    return (
        <AdminDashboardLayout>
            <Head title={`Ubah ${team.name} - Tim Kerja`} />

            <div className="mx-auto flex w-full max-w-5xl min-w-0 flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
                <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
                    <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="flex min-w-0 items-start gap-3.5">
                            <Button
                                variant="outline"
                                size="icon"
                                asChild
                                className="neo-raised active:neo-recessed mt-0.5 h-10 w-10 shrink-0 rounded-xl border border-border bg-card text-muted-foreground hover:text-primary"
                            >
                                <Link href="/teams">
                                    <ArrowLeft className="h-4 w-4" />
                                    <span className="sr-only">
                                        Kembali ke Manajemen Tim Kerja
                                    </span>
                                </Link>
                            </Button>

                            <div className="min-w-0 flex-1 space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                        Ubah Tim Kerja
                                    </h1>
                                    <Badge
                                        variant="outline"
                                        className="font-mono text-xs font-semibold"
                                    >
                                        {team.code}
                                    </Badge>
                                    <Badge
                                        variant={
                                            team.is_active
                                                ? 'secondary'
                                                : 'outline'
                                        }
                                        className={
                                            team.is_active
                                                ? 'border-emerald-500/25 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                                : 'text-muted-foreground'
                                        }
                                    >
                                        {team.is_active ? 'Aktif' : 'Nonaktif'}
                                    </Badge>
                                </div>
                                <p className="text-xs text-muted-foreground sm:text-sm">
                                    Perbarui informasi dasar, keanggotaan
                                    pegawai, ketua tim, dan penugasan layanan
                                    untuk{' '}
                                    <span className="font-medium text-foreground">
                                        {team.name}
                                    </span>
                                    .
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <TeamForm
                    action={`/teams/${team.id}`}
                    staff={staff}
                    services={services}
                    submitLabel="Simpan Perubahan"
                    initial={{
                        code: team.code,
                        name: team.name,
                        description: team.description ?? '',
                        is_active: team.is_active,
                        staff_ids: team.staff_ids,
                        leader_staff_id: team.leader_staff_id,
                        service_ids: team.service_ids,
                    }}
                />
            </div>
        </AdminDashboardLayout>
    );
}
