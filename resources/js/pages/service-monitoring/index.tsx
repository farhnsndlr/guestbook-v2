import { Head, router } from '@inertiajs/react';
import {
    Activity,
    CalendarDays,
    ClipboardCheck,
    Download,
    LoaderCircle,
    MessageSquare,
    SlidersHorizontal,
    Star,
    TrendingUp,
    TriangleAlert,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-time-picker';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';

type Filters = { start_date: string; end_date: string; service_id: string | null; search: string; sort: string };
type ActivityService = { id: string; name: string; direct_visits: number; appointments: number; total_activity: number };
type RatingService = { id: string; name: string; rating_average: number | null; feedback_count: number; has_limited_data: boolean };
type TrendItem = { label: string; direct_visits: number; appointments: number };
type Insight = { type: 'warning' | 'feedback' | 'activity'; message: string };
type Props = {
    summary: { total_activity: number; direct_visits: number; appointments: number; average_rating: number | null; feedback_count: number };
    activityServices: ActivityService[];
    ratedServices: RatingService[];
    unratedServicesCount: number;
    mostPopularService: ActivityService | null;
    lowestRatedService: RatingService | null;
    insights: Insight[];
    trend: { grouping: 'hour' | 'day' | 'week' | 'month'; items: TrendItem[] };
    filters: Filters;
    layout_variant: 'admin' | 'front_office';
};
type SummaryCard = { label: string; value: string | number | null; icon: LucideIcon; accent: string };

const shortcuts = [['today', 'Hari Ini'], ['week', '7 Hari'], ['month', 'Bulan Ini'], ['year', 'Tahun Ini']] as const;
const pad = (value: number) => String(value).padStart(2, '0');
const localDate = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const formatDate = (value: string) => new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(`${value}T00:00:00`));

function Panel({ title, description, children, className = '' }: { title: string; description?: string; children: ReactNode; className?: string }) {
    return <section className={`neo-subtle min-w-0 rounded-2xl bg-card p-4 sm:p-5 ${className}`}><header className="mb-5"><h2 className="font-bold text-foreground">{title}</h2>{description ? <p className="mt-1 text-xs text-muted-foreground">{description}</p> : null}</header>{children}</section>;
}

function EmptyState({ message = 'Belum ada data pada periode ini.' }: { message?: string }) {
    return <div className="neo-sunken flex min-h-44 flex-col items-center justify-center rounded-xl px-5 text-center"><Activity className="size-7 text-muted-foreground/50" /><p className="mt-3 text-sm text-muted-foreground">{message}</p></div>;
}

function Legend() {
    return <div className="flex flex-wrap gap-x-5 gap-y-2 text-xs text-muted-foreground"><span className="flex items-center gap-2"><i className="size-2.5 rounded-sm bg-primary" />Kunjungan Langsung</span><span className="flex items-center gap-2"><i className="size-2.5 rounded-sm bg-amber-500" />Janji Temu</span></div>;
}

function ActivityChart({ services }: { services: ActivityService[] }) {
    const max = Math.max(...services.map((service) => service.total_activity), 1);

    if (!services.length) return <EmptyState />;

    return <div><Legend /><div className="mt-5 space-y-4">{services.map((service) => <div key={service.id} className="grid gap-2 sm:grid-cols-[minmax(9rem,14rem)_1fr]"><div className="min-w-0"><p className="truncate text-sm font-semibold" title={service.name}>{service.name}</p><p className="text-xs text-muted-foreground">{service.total_activity} aktivitas</p></div><div className="grid grid-cols-2 items-end gap-2" style={{ width: `${Math.max(12, service.total_activity / max * 100)}%` }}><div title={`${service.name}: ${service.direct_visits} kunjungan langsung`} className="h-7 min-w-1 rounded-sm bg-primary" style={{ opacity: Math.max(.2, service.direct_visits / max) }}><span className="sr-only">{service.direct_visits}</span></div><div title={`${service.name}: ${service.appointments} janji temu`} className="h-7 min-w-1 rounded-sm bg-amber-500" style={{ opacity: Math.max(.2, service.appointments / max) }}><span className="sr-only">{service.appointments}</span></div></div></div>)}</div></div>;
}

function TrendChart({ items }: { items: TrendItem[] }) {
    const active = items.some((item) => item.direct_visits || item.appointments);
    if (!active) return <EmptyState />;

    const width = 800;
    const height = 220;
    const padding = 24;
    const max = Math.max(...items.map((item) => item.direct_visits + item.appointments), 1);
    const points = (key: 'direct_visits' | 'appointments') => items.map((item, index) => `${padding + index * ((width - padding * 2) / Math.max(items.length - 1, 1))},${height - padding - item[key] / max * (height - padding * 2)}`).join(' ');

    return <div><Legend /><div className="mt-4 overflow-hidden"><svg viewBox={`0 0 ${width} ${height}`} className="h-56 w-full" role="img" aria-label="Grafik tren aktivitas"><line x1={padding} y1={height - padding} x2={width - padding} y2={height - padding} stroke="currentColor" className="text-border" /><polyline points={points('direct_visits')} fill="none" stroke="var(--primary)" strokeWidth="3" strokeLinejoin="round" /><polyline points={points('appointments')} fill="none" stroke="#f59e0b" strokeWidth="3" strokeLinejoin="round" />{items.map((item, index) => { const x = padding + index * ((width - padding * 2) / Math.max(items.length - 1, 1)); return <g key={`${item.label}-${index}`}><circle cx={x} cy={height - padding - item.direct_visits / max * (height - padding * 2)} r="4" fill="var(--primary)"><title>{`${item.label}: ${item.direct_visits} kunjungan langsung`}</title></circle><circle cx={x} cy={height - padding - item.appointments / max * (height - padding * 2)} r="4" fill="#f59e0b"><title>{`${item.label}: ${item.appointments} janji temu`}</title></circle></g>; })}</svg><div className="flex justify-between gap-2 text-[10px] text-muted-foreground"><span>{items[0]?.label}</span>{items.length > 2 ? <span>{items[Math.floor(items.length / 2)]?.label}</span> : null}<span>{items.at(-1)?.label}</span></div></div></div>;
}

function RatingChart({ services, unratedCount }: { services: RatingService[]; unratedCount: number }) {
    return <div>{services.length ? <div className="space-y-4">{services.map((service) => <div key={service.id}><div className="mb-1.5 flex items-end justify-between gap-3"><div className="min-w-0"><p className="truncate text-sm font-semibold" title={service.name}>{service.name}</p><p className="text-xs text-muted-foreground">{service.feedback_count} feedback{service.has_limited_data ? ' · Data terbatas' : ''}</p></div><strong className="shrink-0 text-sm tabular-nums">{service.rating_average} / 5</strong></div><div className="h-2 overflow-hidden rounded-full bg-muted"><div title={`${service.rating_average} dari 5`} className="h-full rounded-full bg-primary" style={{ width: `${(service.rating_average ?? 0) * 20}%` }} /></div></div>)}</div> : <EmptyState message="Belum ada feedback pada periode ini." />}{unratedCount > 0 ? <p className="mt-4 rounded-lg bg-muted/60 p-3 text-xs text-muted-foreground">{unratedCount} layanan belum memiliki feedback dan tidak dinilai sebagai rating 0.</p> : null}</div>;
}

export default function MonitoringIndex({ summary, activityServices, ratedServices, unratedServicesCount, insights, trend, filters, layout_variant }: Props) {
    const [form, setForm] = useState(filters);
    const [customOpen, setCustomOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const [exporting, setExporting] = useState(false);
    const apply = (next: Filters) => { setLoading(true); router.get('/monitoring-layanan', next, { preserveState: true, replace: true, onFinish: () => setLoading(false) }); };
    const shortcut = (type: typeof shortcuts[number][0]) => { const now = new Date(); const start = new Date(now); if (type === 'week') start.setDate(now.getDate() - 6); if (type === 'month') start.setDate(1); if (type === 'year') start.setMonth(0, 1); const next = { ...form, start_date: localDate(start), end_date: localDate(now) }; setForm(next); apply(next); };
    const submitCustom = (event: FormEvent) => { event.preventDefault(); if (form.start_date <= form.end_date) { setCustomOpen(false); apply(form); } };
    const exportExcel = async () => { setExporting(true); try { const query = new URLSearchParams({ start_date: filters.start_date, end_date: filters.end_date, ...(filters.service_id ? { service_id: filters.service_id } : {}), ...(filters.search ? { search: filters.search } : {}), ...(filters.sort ? { sort: filters.sort } : {}) }); const response = await fetch(`/monitoring-layanan/export?${query}`, { credentials: 'same-origin', headers: { Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' } }); if (!response.ok) throw new Error(); const blob = await response.blob(); const disposition = response.headers.get('Content-Disposition') ?? ''; const filename = decodeURIComponent(disposition.match(/filename\*=UTF-8''([^;]+)/)?.[1] ?? disposition.match(/filename="?([^";]+)"?/)?.[1] ?? 'Monitoring-Layanan.xlsx'); const url = URL.createObjectURL(blob); const link = document.createElement('a'); link.href = url; link.download = filename; link.click(); URL.revokeObjectURL(url); } catch { toast.error('Gagal mengekspor data. Silakan coba kembali.'); } finally { setExporting(false); } };
    const today = localDate(new Date());
    const activeShortcut = filters.start_date === today && filters.end_date === today ? 'today' : (() => { const week = new Date(); week.setDate(week.getDate() - 6); if (filters.start_date === localDate(week) && filters.end_date === today) return 'week'; if (filters.start_date === `${today.slice(0, 8)}01` && filters.end_date === today) return 'month'; if (filters.start_date === `${today.slice(0, 4)}-01-01` && filters.end_date === today) return 'year'; return 'custom'; })();
    const cards: SummaryCard[] = [
        { label: 'Kunjungan Langsung', value: summary.direct_visits, icon: ClipboardCheck, accent: 'bg-primary/10 text-primary' },
        { label: 'Janji Temu', value: summary.appointments, icon: CalendarDays, accent: 'bg-amber-500/10 text-amber-600' },
        { label: 'Total Aktivitas', value: summary.total_activity, icon: Activity, accent: 'bg-emerald-500/10 text-emerald-600' },
        { label: 'Rata-rata Rating', value: summary.average_rating === null ? null : `${summary.average_rating} / 5`, icon: Star, accent: 'bg-amber-500/10 text-amber-600' },
    ];

    return <AdminDashboardLayout variant={layout_variant}><Head title="Monitoring Layanan" /><main className="mx-auto flex w-full max-w-7xl min-w-0 flex-1 flex-col gap-5 p-3 sm:p-5 md:p-6">
        <header className="px-1 py-2 sm:px-2"><div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between"><div><h1 className="text-xl font-bold tracking-tight sm:text-2xl">Monitoring Layanan</h1><p className="mt-1 text-sm text-muted-foreground">Pantau aktivitas pengunjung dan performa setiap layanan.</p></div><div className="flex flex-col gap-3 sm:flex-row sm:items-center"><div><div className="neo-sunken flex max-w-full overflow-x-auto rounded-xl bg-card p-1">{shortcuts.map(([key, label]) => <button key={key} type="button" disabled={loading} onClick={() => shortcut(key)} className={`min-h-9 shrink-0 rounded-md px-3 text-xs font-semibold ${activeShortcut === key ? 'neo-raised bg-primary text-primary-foreground' : 'hover:bg-card'}`}>{label}</button>)}<Sheet open={customOpen} onOpenChange={setCustomOpen}><SheetTrigger asChild><button type="button" className={`inline-flex min-h-9 shrink-0 items-center gap-2 rounded-md px-3 text-xs font-semibold ${activeShortcut === 'custom' ? 'bg-primary text-primary-foreground shadow-xs' : 'hover:bg-card'}`}><SlidersHorizontal className="size-3.5" />Pilih Periode</button></SheetTrigger><SheetContent side="bottom" className="rounded-t-2xl"><SheetHeader><SheetTitle>Pilih Periode</SheetTitle><SheetDescription>Tentukan tanggal mulai dan selesai.</SheetDescription></SheetHeader><form onSubmit={submitCustom} className="grid gap-4 p-4 sm:grid-cols-2"><DatePicker id="monitoring_start" label="Tanggal Mulai" value={form.start_date} onChange={(value) => setForm({ ...form, start_date: value })} minDate={null} allowedDays={[0, 1, 2, 3, 4, 5, 6]} clearable={false} /><DatePicker id="monitoring_end" label="Tanggal Selesai" value={form.end_date} onChange={(value) => setForm({ ...form, end_date: value })} minDate={form.start_date ? new Date(`${form.start_date}T00:00:00`) : null} allowedDays={[0, 1, 2, 3, 4, 5, 6]} clearable={false} />{form.start_date > form.end_date ? <p className="text-sm text-destructive sm:col-span-2">Tanggal mulai tidak boleh setelah tanggal selesai.</p> : null}<Button disabled={loading || form.start_date > form.end_date} className="h-11 sm:col-span-2">Terapkan</Button></form></SheetContent></Sheet></div><p className="mt-1.5 text-xs text-muted-foreground">{formatDate(filters.start_date)}{filters.start_date !== filters.end_date ? ` – ${formatDate(filters.end_date)}` : ''}</p></div><Button type="button" onClick={exportExcel} disabled={exporting || loading} className="h-10 shrink-0"><>{exporting ? <LoaderCircle className="size-4 animate-spin" /> : <Download className="size-4" />}{exporting ? 'Mempersiapkan...' : 'Export Excel'}</></Button></div></div></header>
        <div className={`relative space-y-5 transition-opacity ${loading ? 'opacity-50' : ''}`} aria-busy={loading}>
            <section className="grid grid-cols-2 gap-3 lg:grid-cols-4">{cards.map(({ label, value, icon: Icon, accent }) => <article key={label} className="neo-subtle rounded-2xl bg-card p-4"><span className={`inline-flex rounded-lg p-2 ${accent}`}><Icon className="size-4" /></span><p className="mt-3 text-xl font-bold tabular-nums sm:text-2xl">{value ?? '—'}</p><p className="mt-1 text-xs text-muted-foreground">{label}{value === null ? ' · Belum ada feedback' : ''}</p></article>)}</section>
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1.8fr)_minmax(19rem,1fr)]"><div className="space-y-5"><Panel title="Aktivitas Kunjungan" description="Perbandingan kunjungan langsung dan janji temu pada setiap layanan."><ActivityChart services={activityServices} /></Panel><Panel title="Tren Aktivitas" description={`Pergerakan aktivitas berdasarkan interval ${trend.grouping === 'hour' ? 'jam' : trend.grouping === 'month' ? 'bulan' : trend.grouping === 'week' ? 'minggu' : 'hari'} pada periode aktif.`}><TrendChart items={trend.items} /></Panel><Panel title="Performa Rating Layanan" description="Urutan rating tertinggi berdasarkan feedback aktual."><RatingChart services={ratedServices} unratedCount={unratedServicesCount} /></Panel></div>
                <aside className="space-y-5 xl:sticky xl:top-5"><Panel title="Layanan Terpopuler" description="Peringkat berdasarkan total aktivitas.">{activityServices.length ? <ol className="space-y-3">{activityServices.slice(0, 5).map((service, index) => <li key={service.id} className="neo-sunken flex items-center gap-3 rounded-xl bg-card p-3"><span className="flex size-7 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary">{index + 1}</span><div className="min-w-0 flex-1"><p className="truncate text-sm font-semibold" title={service.name}>{service.name}</p><p className="text-xs text-muted-foreground">{service.direct_visits} kunjungan · {service.appointments} janji temu</p></div><strong className="text-sm tabular-nums">{service.total_activity}</strong></li>)}</ol> : <EmptyState />}</Panel><Panel title="Insight Periode Ini" description="Sorotan otomatis dari data periode aktif."><div className="space-y-4">{insights.length ? insights.map((insight, index) => { const Icon = insight.type === 'warning' ? TriangleAlert : insight.type === 'feedback' ? MessageSquare : TrendingUp; return <div key={`${insight.type}-${index}`} className="flex gap-3"><span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"><Icon className="size-4" /></span><p className="text-sm leading-relaxed text-muted-foreground">{insight.message}</p></div>; }) : <p className="text-sm text-muted-foreground">Insight tersedia setelah data tercatat.</p>}</div></Panel></aside></div>
        </div>
    </main></AdminDashboardLayout>;
}
