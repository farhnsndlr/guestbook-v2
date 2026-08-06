import { Head, Link } from '@inertiajs/react';
import { ArrowRight, CalendarPlus, Clock, FileText, Star, UserPlus, Users } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import type { Appointment, BreadcrumbItem, Feedback, Visit } from '@/types';

type Props = {
    summary: {
        total_visits_today: number;
        appointments_today: number;
        walk_in_today: number;
        waiting: number;
        in_service: number;
        completed: number;
        no_show: number;
    };
    latestAppointments: Appointment[];
    latestVisits: Visit[];
    latestFeedback: Feedback[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Dashboard', href: '/dashboard' }];

const statusLabel = (s: string) => {
    const m: Record<string, string> = {
        Pending: 'Menunggu', Approved: 'Disetujui', Rejected: 'Ditolak',
        Rescheduled: 'Dijadwal Ulang', Cancelled: 'Dibatalkan', 'No Show': 'No Show',
        Created: 'Dibuat', Verified: 'Terverifikasi', 'Checked-in': 'Check-in',
        Waiting: 'Menunggu', 'In Service': 'Dalam Layanan', Completed: 'Selesai',
    };
    return m[s] || s;
};

export default function Dashboard({ summary, latestAppointments, latestVisits, latestFeedback }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Dashboard</h1>
                    <p className="text-sm text-muted-foreground">Ringkasan operasional hari ini.</p>
                </div>

                {/* Ringkasan Hari Ini */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardHeader className="pb-2"><CardDescription>Total Kunjungan Hari Ini</CardDescription></CardHeader>
                        <CardContent><p className="text-3xl font-bold">{summary.total_visits_today}</p></CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2"><CardDescription>Janji Temu Hari Ini</CardDescription></CardHeader>
                        <CardContent><p className="text-3xl font-bold">{summary.appointments_today}</p></CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2"><CardDescription>Walk-in Hari Ini</CardDescription></CardHeader>
                        <CardContent><p className="text-3xl font-bold">{summary.walk_in_today}</p></CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2"><CardDescription>No Show Hari Ini</CardDescription></CardHeader>
                        <CardContent><p className="text-3xl font-bold">{summary.no_show}</p></CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2"><CardDescription>Sedang Menunggu</CardDescription></CardHeader>
                        <CardContent><p className="text-3xl font-bold">{summary.waiting}</p></CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2"><CardDescription>Sedang Dilayani</CardDescription></CardHeader>
                        <CardContent><p className="text-3xl font-bold">{summary.in_service}</p></CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2"><CardDescription>Selesai Hari Ini</CardDescription></CardHeader>
                        <CardContent><p className="text-3xl font-bold">{summary.completed}</p></CardContent>
                    </Card>
                </div>

                {/* Aksi Cepat */}
                <Card>
                    <CardHeader><CardTitle className="text-lg font-semibold">Aksi Cepat</CardTitle></CardHeader>
                    <CardContent>
                        <div className="flex flex-wrap gap-3">
                            <Button asChild variant="outline" className="gap-2"><Link href="/visitors/create"><UserPlus className="h-4 w-4" />Tambah Pengunjung</Link></Button>
                            <Button asChild variant="outline" className="gap-2"><Link href="/appointments/create"><CalendarPlus className="h-4 w-4" />Tambah Janji Temu</Link></Button>
                            <Button asChild variant="outline" className="gap-2"><Link href="/visits/create"><Users className="h-4 w-4" />Tambah Kunjungan</Link></Button>
                        </div>
                    </CardContent>
                </Card>

                {/* Janji Temu Terbaru */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <div><CardTitle className="text-lg font-semibold">Janji Temu Terbaru</CardTitle><CardDescription>10 janji temu terbaru.</CardDescription></div>
                        <Button variant="ghost" size="sm" asChild className="gap-1"><Link href="/appointments">Lihat Semua <ArrowRight className="h-4 w-4" /></Link></Button>
                    </CardHeader>
                    <CardContent>
                        {latestAppointments.length === 0 ? (
                            <p className="text-sm text-muted-foreground">Belum ada janji temu.</p>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead className="border-b bg-muted/50 text-xs font-medium uppercase text-muted-foreground">
                                        <tr><th className="px-4 py-2">Pengunjung</th><th className="hidden px-4 py-2 md:table-cell">Pegawai</th><th className="hidden px-4 py-2 md:table-cell">Layanan</th><th className="px-4 py-2">Status</th><th className="hidden px-4 py-2 lg:table-cell">Waktu</th></tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {latestAppointments.map((a) => (
                                            <tr key={a.id} className="hover:bg-muted/40">
                                                <td className="px-4 py-2"><Link href={`/appointments/${a.id}`} className="font-medium hover:underline">{a.visitor?.name}</Link></td>
                                                <td className="hidden px-4 py-2 text-muted-foreground md:table-cell">{a.staff?.name}</td>
                                                <td className="hidden px-4 py-2 text-muted-foreground md:table-cell">{a.service?.code}</td>
                                                <td className="px-4 py-2"><Badge variant="secondary">{statusLabel(a.status)}</Badge></td>
                                                <td className="hidden px-4 py-2 text-muted-foreground lg:table-cell">{new Date(a.scheduled_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <div className="grid gap-6 lg:grid-cols-2">
                    {/* Kunjungan Terbaru */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <div><CardTitle className="text-lg font-semibold">Kunjungan Terbaru</CardTitle><CardDescription>10 kunjungan terbaru.</CardDescription></div>
                            <Button variant="ghost" size="sm" asChild className="gap-1"><Link href="/visits">Lihat Semua <ArrowRight className="h-4 w-4" /></Link></Button>
                        </CardHeader>
                        <CardContent>
                            {latestVisits.length === 0 ? (
                                <p className="text-sm text-muted-foreground">Belum ada kunjungan.</p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-sm">
                                        <thead className="border-b bg-muted/50 text-xs font-medium uppercase text-muted-foreground">
                                            <tr><th className="px-4 py-2">Pengunjung</th><th className="hidden px-4 py-2 md:table-cell">Pegawai</th><th className="px-4 py-2">Layanan</th><th className="px-4 py-2">Status</th></tr>
                                        </thead>
                                        <tbody className="divide-y divide-border">
                                            {latestVisits.map((v) => (
                                                <tr key={v.id} className="hover:bg-muted/40">
                                                    <td className="px-4 py-2"><Link href={`/visits/${v.id}`} className="font-medium hover:underline">{v.visitor?.name}</Link></td>
                                                    <td className="hidden px-4 py-2 text-muted-foreground md:table-cell">{v.staff?.name}</td>
                                                    <td className="px-4 py-2 text-muted-foreground">{v.service?.code}</td>
                                                    <td className="px-4 py-2"><Badge variant="secondary">{statusLabel(v.visit_status)}</Badge></td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {/* Feedback Terbaru */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <div><CardTitle className="text-lg font-semibold">Feedback Terbaru</CardTitle><CardDescription>10 feedback terbaru.</CardDescription></div>
                            <Button variant="ghost" size="sm" asChild className="gap-1"><Link href="/feedback">Lihat Semua <ArrowRight className="h-4 w-4" /></Link></Button>
                        </CardHeader>
                        <CardContent>
                            {latestFeedback.length === 0 ? (
                                <p className="text-sm text-muted-foreground">Belum ada feedback.</p>
                            ) : (
                                <div className="space-y-3">
                                    {latestFeedback.map((f) => (
                                        <div key={f.id} className="flex items-start justify-between border-b pb-3 last:border-0">
                                            <div className="min-w-0">
                                                <Link href={`/feedback/${f.id}`} className="text-sm font-medium hover:underline">{f.visit?.visitor?.name}</Link>
                                                <div className="flex items-center gap-1 mt-1">
                                                    {Array.from({ length: 5 }, (_, i) => <Star key={i} className={`h-3.5 w-3.5 ${i < f.rating ? 'fill-amber-400 text-amber-400' : 'text-muted'}`} />)}
                                                    <span className="text-xs ml-1">{f.rating}/5</span>
                                                </div>
                                                {f.comment && <p className="text-xs text-muted-foreground mt-1 truncate max-w-[300px]">{f.comment}</p>}
                                            </div>
                                            <span className="text-xs text-muted-foreground shrink-0 ml-2">{new Date(f.submitted_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' })}</span>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
