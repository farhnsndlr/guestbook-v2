import { Head, router } from '@inertiajs/react';
import { Activity, CalendarDays, ClipboardCheck, Download, LoaderCircle, MessageSquare, SlidersHorizontal, Star, TrendingUp, TriangleAlert } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { toast } from 'sonner';
import { DatePicker } from '@/components/ui/date-time-picker';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';

type Filters = { start_date: string; end_date: string; service_id: string | null; search: string; sort: string };
type ActivityService = { id: string; name: string; direct_visits: number; appointments: number; total_activity: number };
type RatingService = { id: string; name: string; rating_average: number | null; feedback_count: number; has_limited_data: boolean };
type Insight = { type: 'warning' | 'feedback' | 'activity'; message: string };
type Props = {
    summary: { total_activity: number; direct_visits: number; appointments: number; average_rating: number | null; feedback_count: number };
    activityServices: ActivityService[];
    ratedServices: RatingService[];
    unratedServicesCount: number;
    mostPopularService: ActivityService | null;
    lowestRatedService: RatingService | null;
    insights: Insight[];
    filters: Filters;
    layout_variant: 'admin' | 'front_office';
};
type SummaryCard = { label: string; value: string | number | null; icon: LucideIcon; accent: string };

const shortcuts = [['today', 'Hari Ini'], ['week', '7 Hari'], ['month', 'Bulan Ini'], ['year', 'Tahun Ini']] as const;
const pad = (value: number) => String(value).padStart(2, '0');
const localDate = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const formatDate = (value: string) => new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }).format(new Date(`${value}T00:00:00`));

function Stars({ rating }: { rating: number }) {
    return <span className="whitespace-nowrap" aria-label={`${rating} dari 5 bintang`}>{[1, 2, 3, 4, 5].map((star) => <Star key={star} className={`inline size-4 ${star <= Math.round(rating) ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground/30'}`} />)}</span>;
}

function EmptyActivity() {
    return <div className="py-8 text-center"><Activity className="mx-auto size-7 text-muted-foreground" /><h3 className="mt-2 font-semibold">Belum Ada Aktivitas</h3><p className="text-sm text-muted-foreground">Belum terdapat kunjungan atau janji temu pada periode yang dipilih.</p></div>;
}

export default function MonitoringIndex({ summary, activityServices, ratedServices, unratedServicesCount, mostPopularService, lowestRatedService, insights, filters, layout_variant }: Props) {
    const [form, setForm] = useState(filters);
    const [customOpen, setCustomOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const [exporting, setExporting] = useState(false);
    const apply = (next: Filters) => {
        setLoading(true);
        router.get('/monitoring-layanan', next, { preserveState: true, replace: true, onFinish: () => setLoading(false) });
    };
    const shortcut = (type: typeof shortcuts[number][0]) => {
        const now = new Date();
        const start = new Date(now);

        if (type === 'week') {
start.setDate(now.getDate() - 6);
}

        if (type === 'month') {
start.setDate(1);
}

        if (type === 'year') {
start.setMonth(0, 1);
}

        const next = { ...form, start_date: localDate(start), end_date: localDate(now) };
        setForm(next);
        apply(next);
    };
    const submitCustom = (event: FormEvent) => {
        event.preventDefault();

        if (form.start_date <= form.end_date) {
            setCustomOpen(false);
            apply(form);
        }
    };
    const exportExcel = async () => {
        setExporting(true);

        try {
            const query = new URLSearchParams({
                start_date: filters.start_date,
                end_date: filters.end_date,
                ...(filters.service_id ? { service_id: filters.service_id } : {}),
                ...(filters.search ? { search: filters.search } : {}),
                ...(filters.sort ? { sort: filters.sort } : {}),
            });
            const response = await fetch(`/monitoring-layanan/export?${query}`, {
                credentials: 'same-origin',
                headers: { Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' },
            });

            if (!response.ok) {
                throw new Error('Export gagal.');
            }

            const blob = await response.blob();
            const disposition = response.headers.get('Content-Disposition') ?? '';
            const filename = decodeURIComponent(disposition.match(/filename\*=UTF-8''([^;]+)/)?.[1] ?? disposition.match(/filename="?([^";]+)"?/)?.[1] ?? 'Monitoring-Layanan.xlsx');
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            URL.revokeObjectURL(url);
        } catch {
            toast.error('Gagal mengekspor data. Silakan coba kembali.');
        } finally {
            setExporting(false);
        }
    };
    const today = localDate(new Date());
    const activeShortcut = (() => {
        if (filters.start_date === today && filters.end_date === today) {
return 'today';
}

        const week = new Date(); week.setDate(week.getDate() - 6);

        if (filters.start_date === localDate(week) && filters.end_date === today) {
return 'week';
}

        if (filters.start_date === `${today.slice(0, 8)}01` && filters.end_date === today) {
return 'month';
}

        if (filters.start_date === `${today.slice(0, 4)}-01-01` && filters.end_date === today) {
return 'year';
}

        return 'custom';
    })();
    const maxActivity = Math.max(...activityServices.map((service) => service.total_activity), 1);
    const cards: SummaryCard[] = [
        { label: 'Kunjungan Langsung', value: summary.direct_visits, icon: ClipboardCheck, accent: 'bg-primary/10 text-primary' },
        { label: 'Janji Temu', value: summary.appointments, icon: CalendarDays, accent: 'bg-amber-500/10 text-amber-600' },
        { label: 'Total Aktivitas', value: summary.total_activity, icon: Activity, accent: 'bg-emerald-500/10 text-emerald-600' },
        { label: 'Rata-rata Rating', value: summary.average_rating === null ? null : `${summary.average_rating} / 5`, icon: Star, accent: 'bg-amber-500/10 text-amber-600' },
    ];

    return <AdminDashboardLayout variant={layout_variant}><Head title="Monitoring Layanan" /><main className="flex w-full min-w-0 flex-1 flex-col gap-5 p-3 sm:p-5 md:p-6">
        <header><h1 className="text-xl font-bold sm:text-2xl">Monitoring Layanan</h1><p className="mt-1 text-sm text-muted-foreground">Pantau aktivitas kunjungan dan performa setiap layanan.</p></header>
        <section className="flex flex-col items-stretch justify-between gap-3 lg:flex-row lg:items-end"><div className="min-w-0 space-y-2"><div className="flex w-full overflow-x-auto rounded-xl bg-muted p-1 sm:w-fit">{shortcuts.map(([key, label]) => <button key={key} type="button" disabled={loading} onClick={() => shortcut(key)} className={`min-h-10 shrink-0 rounded-lg px-4 text-sm font-semibold ${activeShortcut === key ? 'bg-primary text-primary-foreground shadow-sm' : 'hover:bg-background'}`}>{label}</button>)}<Sheet open={customOpen} onOpenChange={setCustomOpen}><SheetTrigger asChild><button type="button" className={`inline-flex min-h-10 shrink-0 items-center gap-2 rounded-lg px-4 text-sm font-semibold ${activeShortcut === 'custom' ? 'bg-primary text-primary-foreground shadow-sm' : 'hover:bg-background'}`}><SlidersHorizontal className="size-4" />Pilih Periode</button></SheetTrigger><SheetContent side="bottom" className="rounded-t-3xl"><SheetHeader><SheetTitle>Pilih Periode</SheetTitle><SheetDescription>Tentukan tanggal mulai dan selesai.</SheetDescription></SheetHeader><form onSubmit={submitCustom} className="grid gap-4 p-4 sm:grid-cols-2"><DatePicker id="monitoring_start" label="Tanggal Mulai" value={form.start_date} onChange={(value) => setForm({ ...form, start_date: value })} minDate={null} allowedDays={[0, 1, 2, 3, 4, 5, 6]} clearable={false} /><DatePicker id="monitoring_end" label="Tanggal Selesai" value={form.end_date} onChange={(value) => setForm({ ...form, end_date: value })} minDate={form.start_date ? new Date(`${form.start_date}T00:00:00`) : null} allowedDays={[0, 1, 2, 3, 4, 5, 6]} clearable={false} />{form.start_date > form.end_date ? <p className="text-sm text-destructive sm:col-span-2">Tanggal mulai tidak boleh setelah tanggal selesai.</p> : null}<button disabled={loading || form.start_date > form.end_date} className="min-h-11 rounded-xl bg-primary px-5 font-semibold text-primary-foreground sm:col-span-2">Terapkan</button></form></SheetContent></Sheet></div><p className="text-xs text-muted-foreground">Periode aktif: <strong className="text-foreground">{formatDate(filters.start_date)}{filters.start_date !== filters.end_date ? ` – ${formatDate(filters.end_date)}` : ''}</strong></p></div><button type="button" onClick={exportExcel} disabled={exporting || loading} className="inline-flex min-h-11 w-full shrink-0 items-center justify-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground shadow-sm transition-colors hover:bg-primary/90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:pointer-events-none disabled:opacity-60 sm:w-auto">{exporting ? <LoaderCircle className="size-4 animate-spin motion-reduce:animate-none" /> : <Download className="size-4" />}{exporting ? 'Mempersiapkan file...' : 'Export Excel'}</button></section>
        <div className={`relative space-y-5 transition-opacity motion-reduce:transition-none ${loading ? 'opacity-50' : 'opacity-100'}`} aria-busy={loading}>{loading ? <div className="pointer-events-none absolute inset-0 z-10 animate-pulse rounded-2xl bg-muted/20 motion-reduce:animate-none" /> : null}
            <section className="grid grid-cols-2 gap-2 lg:grid-cols-4">{cards.map(({ label, value, icon: Icon, accent }) => <article key={label} className="rounded-xl border border-border bg-card p-4 shadow-sm"><span className={`inline-flex rounded-lg p-2 ${accent}`}><Icon className="size-5" /></span>{value === null ? <p className="mt-3 text-sm font-semibold">Belum ada rating</p> : <p className="mt-3 text-2xl font-bold tabular-nums sm:text-3xl">{value}</p>}<p className="mt-1 text-xs text-muted-foreground">{label}</p></article>)}</section>
            <div className="grid items-start gap-5 lg:grid-cols-[minmax(0,1.85fr)_minmax(18rem,1fr)]"><div className="space-y-5">
                <section className="rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-5"><h2 className="text-lg font-bold">Aktivitas per Layanan</h2><p className="text-sm text-muted-foreground">Perbandingan jumlah kunjungan langsung dan janji temu pada setiap layanan.</p>{activityServices.length ? <><div className="mt-3 flex gap-4 text-xs text-muted-foreground"><span>● Kunjungan Langsung</span><span className="text-amber-600">● Janji Temu</span></div><div className="mt-5 space-y-6">{activityServices.map((service) => <article key={service.id}><div className="flex flex-wrap justify-between gap-1"><h3 className="text-sm font-semibold">{service.name}</h3><strong className="text-sm">{service.total_activity} aktivitas</strong></div><div className="mt-2 flex h-4 overflow-hidden rounded-full bg-muted" style={{ width: `${Math.max(service.total_activity / maxActivity * 100, 8)}%` }}><span className="bg-primary" style={{ width: `${service.direct_visits / service.total_activity * 100}%` }} /><span className="bg-amber-500" style={{ width: `${service.appointments / service.total_activity * 100}%` }} /></div><p className="mt-2 text-xs text-muted-foreground">{service.direct_visits} Kunjungan Langsung · {service.appointments} Janji Temu</p></article>)}</div></> : <EmptyActivity />}</section>
                <section className="rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-5"><h2 className="text-lg font-bold">Rating Layanan</h2><p className="text-sm text-muted-foreground">Perbandingan tingkat kepuasan pengunjung berdasarkan feedback setiap layanan.</p>{ratedServices.length ? <div className="mt-4 grid gap-3 sm:grid-cols-2">{ratedServices.map((service, index) => <article key={service.id} className="rounded-xl bg-muted/50 p-3"><div className="flex justify-between gap-2"><div><span className="text-xs text-muted-foreground">#{index + 1} Perlu ditinjau</span><h3 className="mt-1 text-sm font-semibold">{service.name}</h3></div><strong>{service.rating_average}</strong></div><div className="mt-3 flex flex-wrap gap-2"><Stars rating={service.rating_average ?? 0} />{service.has_limited_data ? <span className="rounded-full bg-amber-500/10 px-2 text-xs text-amber-700">Data Terbatas</span> : null}</div><p className="mt-2 text-xs text-muted-foreground">{service.feedback_count} Feedback</p></article>)}</div> : <p className="py-8 text-center text-sm text-muted-foreground">Belum ada feedback pada periode ini.</p>}{unratedServicesCount > 0 ? <p className="mt-4 rounded-lg bg-muted/60 p-3 text-sm text-muted-foreground">{unratedServicesCount} layanan belum memiliki feedback dan tidak dimasukkan dalam ranking.</p> : null}</section>
            </div><aside className="space-y-4 lg:sticky lg:top-5"><section className="rounded-2xl border border-border bg-card p-4 shadow-sm"><h2 className="font-bold">Layanan Terpopuler</h2>{mostPopularService ? <div className="mt-4"><h3 className="font-semibold">{mostPopularService.name}</h3><p className="mt-2 text-3xl font-bold">{mostPopularService.total_activity}</p><p className="text-xs text-muted-foreground">Total Aktivitas</p><p className="mt-3 text-xs text-muted-foreground">{mostPopularService.direct_visits} Kunjungan · {mostPopularService.appointments} Janji Temu</p></div> : <p className="mt-3 text-sm text-muted-foreground">Belum ada aktivitas.</p>}</section><section className="rounded-2xl border border-border bg-card p-4 shadow-sm"><h2 className="font-bold">Rating Terendah</h2>{lowestRatedService ? <div className="mt-4"><h3 className="font-semibold">{lowestRatedService.name}</h3><div className="mt-2"><Stars rating={lowestRatedService.rating_average ?? 0} /></div><p className="mt-2 text-2xl font-bold">{lowestRatedService.rating_average} / 5</p><p className="text-xs text-muted-foreground">{lowestRatedService.feedback_count} Feedback</p></div> : <p className="mt-3 text-sm text-muted-foreground">Belum ada cukup data feedback.</p>}</section><section className="rounded-2xl border border-border bg-card p-4 shadow-sm"><h2 className="font-bold">Insight Periode Ini</h2><div className="mt-3 space-y-3">{insights.length ? insights.map((insight, index) => {
 const InsightIcon = insight.type === 'warning' ? TriangleAlert : insight.type === 'feedback' ? MessageSquare : TrendingUp;

 return <div key={`${insight.type}-${index}`} className="flex gap-3"><InsightIcon className="mt-0.5 size-4 shrink-0 text-primary" /><p className="text-sm">{insight.message}</p></div>;
}) : <p className="text-sm text-muted-foreground">Insight tersedia setelah data tercatat.</p>}</div></section></aside></div>
        </div>
    </main></AdminDashboardLayout>;
}
