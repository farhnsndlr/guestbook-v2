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

export default function TeamCreate({
    staff,
    services,
}: {
    staff: Option[];
    services: Option[];
}) {
    return (
        <AdminDashboardLayout>
            <Head title="Tambah Tim Kerja - Manajemen Unit Kerja" />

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
                            Tambah Tim Kerja
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Daftarkan unit kerja baru dan atur anggota serta penugasan layanan.
                        </p>
                    </div>
                </div>

                <div className="rounded-2xl border border-white/60 bg-[#f0f2f5] p-6 shadow-[4px_4px_10px_rgb(190_199_210/0.5),-4px_-4px_10px_rgb(255_255_255/0.8)]">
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
                </div>
            </div>
        </AdminDashboardLayout>
    );
}
