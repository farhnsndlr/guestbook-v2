import { Head, useForm } from '@inertiajs/react';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import type { PaginationLink } from '@/types';

type Claim = {
    id: string;
    visit_date: string;
    queue_reference: string | null;
    status: string;
    user: { name: string; email: string };
    service: { name: string };
};

export default function ClaimIndex({
    claims,
}: {
    claims: { data: Claim[]; links: PaginationLink[] };
}) {
    return (
        <AdminDashboardLayout>
            <Head title="Permohonan Riwayat" />
            <main className="min-w-0 space-y-4 p-4 md:p-6">
                <header className="neo-subtle rounded-xl bg-card p-4">
                    <h1 className="text-2xl font-bold">Permohonan Riwayat</h1>
                    <p className="text-sm text-muted-foreground">
                        Periksa bukti identitas dan pertemuan sebelum mengambil
                        keputusan.
                    </p>
                </header>
                {claims.data.map((claim) => (
                    <ClaimCard key={claim.id} claim={claim} />
                ))}
                <Pagination
                    links={claims.links}
                    className="neo-sunken rounded-xl p-4"
                />
            </main>
        </AdminDashboardLayout>
    );
}

function ClaimCard({ claim }: { claim: Claim }) {
    const form = useForm({
        decision: 'approve',
        record_type: 'visit',
        record_id: '',
        reason: '',
    });

    return (
        <section className="neo-sunken grid min-w-0 gap-3 rounded-xl bg-card p-4 lg:grid-cols-2">
            <div className="min-w-0 text-sm">
                <p className="font-bold break-words">{claim.user.name}</p>
                <p className="break-words text-muted-foreground">
                    {claim.user.email}
                </p>
                <p className="mt-2">
                    {claim.visit_date} · {claim.service.name} ·{' '}
                    {claim.queue_reference ?? 'Nomor tidak diketahui'}
                </p>
                <p className="mt-1 font-semibold">{claim.status}</p>
            </div>
            {claim.status === 'Pending' && (
                <form
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.put(`/permohonan-riwayat/${claim.id}`);
                    }}
                    className="neo-recessed grid gap-2 rounded-xl p-3"
                >
                    <select
                        value={form.data.decision}
                        onChange={(event) =>
                            form.setData('decision', event.target.value)
                        }
                        className="h-11 rounded-lg border border-border bg-card px-3"
                    >
                        <option value="approve">Setujui</option>
                        <option value="reject">Tolak</option>
                    </select>
                    {form.data.decision === 'approve' && (
                        <>
                            <select
                                value={form.data.record_type}
                                onChange={(event) =>
                                    form.setData(
                                        'record_type',
                                        event.target.value,
                                    )
                                }
                                className="h-11 rounded-lg border border-border bg-card px-3"
                            >
                                <option value="visit">Kunjungan</option>
                                <option value="appointment">Janji Temu</option>
                            </select>
                            <Input
                                value={form.data.record_id}
                                onChange={(event) =>
                                    form.setData(
                                        'record_id',
                                        event.target.value,
                                    )
                                }
                                placeholder="ID record yang telah diverifikasi"
                            />
                        </>
                    )}
                    <Input
                        value={form.data.reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                        placeholder="Alasan keputusan"
                    />
                    <Button disabled={form.processing}>Proses</Button>
                </form>
            )}
        </section>
    );
}
