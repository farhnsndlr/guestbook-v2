import { Head, router } from '@inertiajs/react';
import {
    AlertCircle,
    Calendar,
    CheckCircle2,
    Clock,
    Download,
    FileText,
    TrendingUp,
} from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';

type MetricKey =
    | 'total'
    | 'pending_review'
    | 'verified'
    | 'waiting_leadership'
    | 'responded'
    | 'needs_revision'
    | 'rejected'
    | 'completed';

type MeetingMetrics = {
    accepted: number;
    scheduled: number;
    realized: number;
    cancelled_or_rejected: number;
    correspondence_completed: number;
};

type Props = {
    metrics: Record<MetricKey, number>;
    meetingMetrics?: MeetingMetrics;
    statusDistribution: {
        status: string;
        count: number;
        percentage: number;
    }[];
    trendData: {
        date: string;
        label: string;
        count: number;
    }[];
    period: string;
    canExport?: boolean;
    layout_variant?: 'admin' | 'staff' | 'front_office' | 'secretary';
};

const periods = [
    { value: 'all', label: 'Semua Waktu' },
    { value: 'this_month', label: 'Bulan Ini' },
    { value: '30_days', label: '30 Hari Terakhir' },
    { value: '7_days', label: '7 Hari Terakhir' },
    { value: 'today', label: 'Hari Ini' },
];

export default function SecretaryStatistics({
    metrics,
    meetingMetrics,
    statusDistribution,
    trendData,
    period,
    canExport = false,
    layout_variant = 'secretary',
}: Props) {
    const handlePeriodChange = (newPeriod: string) => {
        router.get(
            '/secretary/statistics',
            { period: newPeriod },
            { preserveState: true, replace: true },
        );
    };

    const handleExport = () => {
        window.location.href = `/leadership-correspondences/export${period !== 'all' ? `?period=${period}` : ''}`;
    };

    const maxTrend = Math.max(...trendData.map((d) => d.count), 1);

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Statistik Korespondensi Pimpinan" />

            <div className="flex min-w-0 flex-1 flex-col gap-6 p-4 sm:p-6 md:p-8">
                {/* Header & Controls */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            Statistik & Rekapitulasi
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Analisis volume permohonan, distribusi status, dan realisasi pertemuan pimpinan.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-3">
                        <Select value={period} onValueChange={handlePeriodChange}>
                            <SelectTrigger className="neo-raised w-[180px] border-border bg-card text-xs sm:text-sm">
                                <SelectValue placeholder="Pilih Periode" />
                            </SelectTrigger>
                            <SelectContent className="border-border bg-card">
                                {periods.map((p) => (
                                    <SelectItem key={p.value} value={p.value}>
                                        {p.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        {canExport && (
                            <Button
                                type="button"
                                variant="outline"
                                onClick={handleExport}
                                className="neo-raised flex items-center gap-2 border-border bg-card text-xs font-medium sm:text-sm"
                            >
                                <Download className="h-4 w-4" />
                                Export Laporan
                            </Button>
                        )}
                    </div>
                </div>

                {/* 1. Ringkasan Metrik Utama */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div className="neo-subtle flex flex-col justify-between rounded-xl border border-border bg-card p-5">
                        <div className="flex items-start justify-between gap-4">
                            <div className="space-y-1">
                                <span className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                                    Perlu Tindakan
                                </span>
                                <div className="text-3xl font-bold tracking-tight text-foreground">
                                    {metrics.pending_review}
                                </div>
                            </div>
                            <div className="neo-sunken flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-amber-500/10 text-amber-500">
                                <Clock className="h-5 w-5" />
                            </div>
                        </div>
                        <p className="mt-3 text-xs text-muted-foreground">
                            Menunggu verifikasi dan telaah sekretaris
                        </p>
                    </div>

                    <div className="neo-subtle flex flex-col justify-between rounded-xl border border-border bg-card p-5">
                        <div className="flex items-start justify-between gap-4">
                            <div className="space-y-1">
                                <span className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                                    Dalam Proses Pimpinan
                                </span>
                                <div className="text-3xl font-bold tracking-tight text-foreground">
                                    {metrics.waiting_leadership}
                                </div>
                            </div>
                            <div className="neo-sunken flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-blue-500/10 text-blue-500">
                                <AlertCircle className="h-5 w-5" />
                            </div>
                        </div>
                        <p className="mt-3 text-xs text-muted-foreground">
                            Telah disetujui / diteruskan ke pimpinan
                        </p>
                    </div>

                    <div className="neo-subtle flex flex-col justify-between rounded-xl border border-border bg-card p-5">
                        <div className="flex items-start justify-between gap-4">
                            <div className="space-y-1">
                                <span className="text-xs font-medium uppercase tracking-wider text-muted-foreground">
                                    Selesai Periode Ini
                                </span>
                                <div className="text-3xl font-bold tracking-tight text-foreground">
                                    {metrics.completed}
                                </div>
                            </div>
                            <div className="neo-sunken flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border bg-emerald-500/10 text-emerald-500">
                                <CheckCircle2 className="h-5 w-5" />
                            </div>
                        </div>
                        <p className="mt-3 text-xs text-muted-foreground">
                            Korespondensi dan hasil telah tuntas
                        </p>
                    </div>
                </div>

                {/* Sekunder Summary Bar */}
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                    <div className="neo-subtle flex flex-col rounded-xl border border-border bg-card p-3">
                        <span className="text-[11px] text-muted-foreground">Total Permohonan</span>
                        <span className="text-lg font-bold text-foreground">{metrics.total}</span>
                    </div>
                    <div className="neo-subtle flex flex-col rounded-xl border border-border bg-card p-3">
                        <span className="text-[11px] text-muted-foreground">Terverifikasi</span>
                        <span className="text-lg font-bold text-foreground">{metrics.verified}</span>
                    </div>
                    <div className="neo-subtle flex flex-col rounded-xl border border-border bg-card p-3">
                        <span className="text-[11px] text-muted-foreground">Respons Dicatat</span>
                        <span className="text-lg font-bold text-foreground">{metrics.responded}</span>
                    </div>
                    <div className="neo-subtle flex flex-col rounded-xl border border-border bg-card p-3">
                        <span className="text-[11px] text-muted-foreground">Perlu Revisi</span>
                        <span className="text-lg font-bold text-amber-500">{metrics.needs_revision}</span>
                    </div>
                    <div className="neo-subtle flex flex-col rounded-xl border border-border bg-card p-3">
                        <span className="text-[11px] text-muted-foreground">Ditolak</span>
                        <span className="text-lg font-bold text-rose-500">{metrics.rejected}</span>
                    </div>
                </div>

                {/* 2. Rekap Realisasi Pertemuan */}
                {meetingMetrics && (
                    <div className="neo-subtle rounded-xl border border-border bg-card p-5">
                        <div className="flex items-center gap-2">
                            <Calendar className="h-4 w-4 text-primary" />
                            <h2 className="text-sm font-semibold tracking-wide text-foreground">
                                Rekapitulasi Realisasi Pertemuan Pimpinan
                            </h2>
                        </div>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Monitoring pelaksanaan agenda pertemuan langsung dan audiensi pimpinan
                        </p>

                        <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-5">
                            <div className="neo-sunken flex flex-col justify-between rounded-xl border border-border bg-background p-3.5">
                                <span className="text-xs text-muted-foreground">Disetujui / Diterima</span>
                                <span className="mt-1 text-xl font-bold text-foreground">{meetingMetrics.accepted}</span>
                            </div>
                            <div className="neo-sunken flex flex-col justify-between rounded-xl border border-border bg-background p-3.5">
                                <span className="text-xs text-muted-foreground">Terjadwal</span>
                                <span className="mt-1 text-xl font-bold text-blue-500">{meetingMetrics.scheduled}</span>
                            </div>
                            <div className="neo-sunken flex flex-col justify-between rounded-xl border border-border bg-background p-3.5">
                                <span className="text-xs text-muted-foreground">Terealisasi</span>
                                <span className="mt-1 text-xl font-bold text-emerald-500">{meetingMetrics.realized}</span>
                            </div>
                            <div className="neo-sunken flex flex-col justify-between rounded-xl border border-border bg-background p-3.5">
                                <span className="text-xs text-muted-foreground">Batal / Ditolak</span>
                                <span className="mt-1 text-xl font-bold text-rose-500">{meetingMetrics.cancelled_or_rejected}</span>
                            </div>
                            <div className="neo-sunken flex flex-col justify-between rounded-xl border border-border bg-background p-3.5">
                                <span className="text-xs text-muted-foreground">Selesai Berkas</span>
                                <span className="mt-1 text-xl font-bold text-foreground">{meetingMetrics.correspondence_completed}</span>
                            </div>
                        </div>
                    </div>
                )}

                {/* 3. Distribusi Status & Tren Permohonan */}
                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    {/* Distribusi Status */}
                    <div className="neo-subtle flex flex-col rounded-xl border border-border bg-card p-5">
                        <div className="flex items-center gap-2">
                            <FileText className="h-4 w-4 text-primary" />
                            <h2 className="text-sm font-semibold tracking-wide text-foreground">
                                Distribusi Status Permohonan
                            </h2>
                        </div>
                        <div className="mt-4 flex flex-1 flex-col justify-center space-y-3">
                            {statusDistribution.length === 0 ? (
                                <p className="text-center text-xs text-muted-foreground">Tidak ada data untuk periode ini.</p>
                            ) : (
                                statusDistribution.map((item) => (
                                    <div key={item.status} className="space-y-1">
                                        <div className="flex justify-between text-xs font-medium">
                                            <span className="text-foreground">{item.status}</span>
                                            <span className="tabular-nums text-muted-foreground">
                                                {item.count} ({item.percentage}%)
                                            </span>
                                        </div>
                                        <div className="neo-sunken h-2 w-full overflow-hidden rounded-full border border-border/50 bg-background">
                                            <div
                                                className="h-full rounded-full bg-primary transition-all duration-300"
                                                style={{ width: `${Math.min(item.percentage, 100)}%` }}
                                            />
                                        </div>
                                    </div>
                                ))
                            )}
                        </div>
                    </div>

                    {/* Tren Permohonan */}
                    <div className="neo-subtle flex flex-col rounded-xl border border-border bg-card p-5">
                        <div className="flex items-center gap-2">
                            <TrendingUp className="h-4 w-4 text-primary" />
                            <h2 className="text-sm font-semibold tracking-wide text-foreground">
                                Tren Permohonan Masuk
                            </h2>
                        </div>
                        <div className="mt-4 flex flex-1 flex-col justify-end">
                            {trendData.length === 0 ? (
                                <p className="text-center text-xs text-muted-foreground">Tidak ada data tren.</p>
                            ) : (
                                <div className="flex h-44 items-end gap-2 pt-4">
                                    {trendData.map((d) => (
                                        <div key={d.date} className="group relative flex flex-1 flex-col items-center">
                                            <span className="mb-1 text-[10px] font-semibold tabular-nums text-foreground opacity-75 group-hover:opacity-100">
                                                {d.count > 0 ? d.count : ''}
                                            </span>
                                            <div
                                                className="neo-sunken w-full rounded-t-md border-t border-x border-primary/20 bg-primary/20 transition-all duration-300 group-hover:bg-primary"
                                                style={{ height: `${Math.max((d.count / maxTrend) * 110, 4)}px` }}
                                            />
                                            <span className="mt-2 text-[10px] whitespace-nowrap text-muted-foreground">
                                                {d.label}
                                            </span>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </AdminDashboardLayout>
    );
}
