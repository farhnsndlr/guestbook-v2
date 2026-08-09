import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Calendar, CalendarPlus, CircleCheck, Clock, Star, UserPlus, Users, UserX } from 'lucide-react';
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

const appointmentStatus: Record<string, { label: string; variant: 'secondary' | 'destructive' | 'default' }> = {
    Pending: { label: 'Menunggu Verifikasi', variant: 'secondary' },
    Approved: { label: 'Disetujui', variant: 'default' },
    Rejected: { label: 'Ditolak', variant: 'destructive' },
    Rescheduled: { label: 'Dijadwalkan Ulang', variant: 'secondary' },
    Cancelled: { label: 'Dibatalkan', variant: 'secondary' },
    'No Show': { label: 'Tidak Hadir', variant: 'destructive' },
};

const visitStatus: Record<string, { label: string; variant: 'secondary' | 'destructive' | 'default' }> = {
    Created: { label: 'Dibuat', variant: 'secondary' },
    Verified: { label: 'Terverifikasi', variant: 'secondary' },
    'Checked-in': { label: 'Check-in', variant: 'secondary' },
    Waiting: { label: 'Menunggu', variant: 'secondary' },
    'In Service': { label: 'Dalam Layanan', variant: 'default' },
    Completed: { label: 'Selesai', variant: 'default' },
};

const statCards = [
    { key: 'total_visits_today', label: 'Kunjungan Hari Ini', icon: Users },
    { key: 'appointments_today', label: 'Janji Temu Hari Ini', icon: Calendar },
    { key: 'walk_in_today', label: 'Walk-in Hari Ini', icon: UserPlus },
    { key: 'no_show', label: 'Tidak Hadir Hari Ini', icon: UserX },
    { key: 'waiting', label: 'Menunggu', icon: Clock },
    { key: 'in_service', label: 'Sedang Dilayani', icon: CircleCheck },
    { key: 'completed', label: 'Selesai Hari Ini', icon: CircleCheck },
] as const;

export default function Dashboard({ summary, latestAppointments, latestVisits, latestFeedback }: Props) {
    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 p-4 md:p-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Dashboard</h1>
                    <p className="text-sm text-muted-foreground">Ringkasan operasional layanan hari ini.</p>
                </div>

                {/* Summary Cards */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    {statCards.map(({ key, label, icon: Icon }) => (
                        <Card key={key}>
                            <CardHeader className="flex flex-row items-center justify-between pb-2">
                                <CardDescription>{label}</CardDescription>
                                <Icon className="h-4 w-4 text-muted-foreground" />
                            </CardHeader>
                            <CardContent>
                                <p className="text-3xl font-bold tracking-tight">
                                    {summary[key as keyof typeof summary]}
                                </p>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                {/* Quick Actions */}
                <Card>
                    <CardHeader><CardTitle className="text-lg font-semibold">Aksi Cepat</CardTitle></CardHeader>
                    <CardContent>
                        <div className="flex flex-wrap gap-3">
                            <Button asChild variant="outline" className="gap-2">
                                <Link href="/visitors/create"><UserPlus className="h-4 w-4" />Tambah Pengunjung</Link>
                            </Button>
                            <Button asChild variant="outline" className="gap-2">
                                <Link href="/appointments/create"><CalendarPlus className="h-4 w-4" />Tambah Janji Temu</Link>
                            </Button>
                            <Button asChild variant="outline" className="gap-2">
                                <Link href="/visits/create"><Users className="h-4 w-4" />Tambah Kunjungan</Link>
                            </Button>
                        </div>
                    </CardContent>
                </Card>

                {/* Latest Appointments */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle className="text-lg font-semibold">Janji Temu Terbaru</CardTitle>
                            <CardDescription>10 janji temu terbaru.</CardDescription>
                        </div>
                        <Button variant="ghost" size="sm" asChild className="gap-1">
                            <Link href="/appointments">Lihat Semua <ArrowRight className="h-4 w-4" /></Link>
                        </Button>
                    </CardHeader>
                    <CardContent>
                        {latestAppointments.length === 0 ? (
                            <div className="py-8 text-center">
                                <p className="text-sm font-medium text-muted-foreground">Belum Ada Janji Temu</p>
                                <p className="text-xs text-muted-foreground mt-1">Belum ada data janji temu.</p>
                            </div>
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="w-full text-left text-sm">
                                    <thead className="border-b bg-muted/50 text-xs font-medium uppercase text-muted-foreground">
                                        <tr>
                                            <th className="px-4 py-2.5">Pengunjung</th>
                                            <th className="hidden px-4 py-2.5 md:table-cell">Pegawai</th>
                                            <th className="hidden px-4 py-2.5 md:table-cell">Layanan</th>
                                            <th className="px-4 py-2.5">Jadwal</th>
                                            <th className="px-4 py-2.5">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-border">
                                        {latestAppointments.map((a) => {
                                            const s = appointmentStatus[a.status] ?? { label: a.status, variant: 'secondary' as const };
                                            return (
                                                <tr key={a.id} className="hover:bg-muted/40">
                                                    <td className="px-4 py-2.5">
                                                        <Link href={`/appointments/${a.id}`} className="font-medium hover:underline">{a.visitor?.name}</Link>
                                                    </td>
                                                    <td className="hidden px-4 py-2.5 text-muted-foreground md:table-cell">{a.staff?.name}</td>
                                                    <td className="hidden px-4 py-2.5 text-muted-foreground md:table-cell">{a.service?.name ?? a.service?.code}</td>
                                                    <td className="px-4 py-2.5 text-muted-foreground text-xs">
                                                        {new Date(a.scheduled_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' })}
                                                    </td>
                                                    <td className="px-4 py-2.5"><Badge variant={s.variant}>{s.label}</Badge></td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </CardContent>
                </Card>

                {/* Two-column: Visits + Feedback */}
                <div className="grid gap-6 lg:grid-cols-2">
                    {/* Latest Visits */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <div>
                                <CardTitle className="text-lg font-semibold">Kunjungan Terbaru</CardTitle>
                                <CardDescription>10 kunjungan terbaru.</CardDescription>
                            </div>
                            <Button variant="ghost" size="sm" asChild className="gap-1">
                                <Link href="/visits">Lihat Semua <ArrowRight className="h-4 w-4" /></Link>
                            </Button>
                        </CardHeader>
                        <CardContent>
                            {latestVisits.length === 0 ? (
                                <div className="py-8 text-center">
                                    <p className="text-sm font-medium text-muted-foreground">Belum Ada Kunjungan</p>
                                    <p className="text-xs text-muted-foreground mt-1">Belum ada data kunjungan.</p>
                                </div>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-left text-sm">
                                        <thead className="border-b bg-muted/50 text-xs font-medium uppercase text-muted-foreground">
                                            <tr>
                                                <th className="px-4 py-2.5">Pengunjung</th>
                                                <th className="hidden px-4 py-2.5 md:table-cell">Pegawai</th>
                                                <th className="px-4 py-2.5">Layanan</th>
                                                <th className="px-4 py-2.5">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-border">
                                            {latestVisits.map((v) => {
                                                const s = visitStatus[v.visit_status] ?? { label: v.visit_status, variant: 'secondary' as const };
                                                return (
                                                    <tr key={v.id} className="hover:bg-muted/40">
                                                        <td className="px-4 py-2.5">
                                                            <Link href={`/visits/${v.id}`} className="font-medium hover:underline">{v.visitor?.name}</Link>
                                                        </td>
                                                        <td className="hidden px-4 py-2.5 text-muted-foreground md:table-cell">{v.staff?.name}</td>
                                                        <td className="px-4 py-2.5 text-muted-foreground">{v.service?.name ?? v.service?.code}</td>
                                                        <td className="px-4 py-2.5"><Badge variant={s.variant}>{s.label}</Badge></td>
                                                    </tr>
                                                );
                                            })}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {/* Latest Feedback */}
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between">
                            <div>
                                <CardTitle className="text-lg font-semibold">Feedback Terbaru</CardTitle>
                                <CardDescription>10 feedback terbaru.</CardDescription>
                            </div>
                            <Button variant="ghost" size="sm" asChild className="gap-1">
                                <Link href="/feedback">Lihat Semua <ArrowRight className="h-4 w-4" /></Link>
                            </Button>
                        </CardHeader>
                        <CardContent>
                            {latestFeedback.length === 0 ? (
                                <div className="py-8 text-center">
                                    <p className="text-sm font-medium text-muted-foreground">Belum Ada Feedback</p>
                                    <p className="text-xs text-muted-foreground mt-1">Belum ada data feedback.</p>
                                </div>
                            ) : (
                                <div className="space-y-3">
                                    {latestFeedback.map((f) => (
                                        <div key={f.id} className="flex items-start justify-between border-b pb-3 last:border-0">
                                            <div className="min-w-0 flex-1">
                                                <Link href={`/feedback/${f.id}`} className="text-sm font-medium hover:underline">
                                                    {f.visit?.visitor?.name}
                                                </Link>
                                                <div className="flex items-center gap-1 mt-1">
                                                    {Array.from({ length: 5 }, (_, i) => (
                                                        <Star key={i} className={`h-3.5 w-3.5 ${i < f.rating ? 'fill-amber-400 text-amber-400' : 'text-muted'}`} />
                                                    ))}
                                                    <span className="text-xs ml-1 font-medium">{f.rating}/5</span>
                                                </div>
                                                {f.comment ? (
                                                    <p className="text-xs text-muted-foreground mt-1 line-clamp-2">{f.comment}</p>
                                                ) : (
                                                    <p className="text-xs text-muted-foreground/50 mt-1 italic">Tanpa komentar</p>
                                                )}
                                            </div>
                                            <span className="text-xs text-muted-foreground shrink-0 ml-2">
                                                {new Date(f.submitted_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' })}
                                            </span>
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