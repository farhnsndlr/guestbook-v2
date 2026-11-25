import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { Button } from '@/components/ui/button';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { TeamForm } from './team-form';
import type { ServiceOption, StaffOption } from './team-form';

export default function TeamCreate({
    staff,
    services,
}: {
    staff: StaffOption[];
    services: ServiceOption[];
}) {
    return (
        <AdminDashboardLayout>
            <Head title="Tambah Tim Kerja - Manajemen Unit Kerja" />

            <div className="mx-auto flex w-full max-w-5xl min-w-0 flex-1 flex-col gap-6 p-4 sm:p-6 lg:p-8">
                <section className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:p-6">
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
                            <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Tambah Tim Kerja
                            </h1>
                            <p className="text-xs text-muted-foreground sm:text-sm">
                                Daftarkan unit kerja baru dan atur keanggotaan
                                pegawai serta penugasan layanan.
                            </p>
                        </div>
                    </div>
                </section>

                <TeamForm
                    action="/teams"
                    staff={staff}
                    services={services}
                    submitLabel="Simpan Tim Kerja"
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
        </AdminDashboardLayout>
    );
}
