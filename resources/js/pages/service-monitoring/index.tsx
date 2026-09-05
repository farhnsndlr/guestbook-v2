import { Head, Link, router } from '@inertiajs/react';
import {
    Activity,
    AlertTriangle,
    CalendarDays,
    CheckCircle,
    ClipboardCheck,
    Download,
    Layers,
    Search,
    SlidersHorizontal,
    Star,
} from 'lucide-react';
import { FormEvent, useState } from 'react';
import { toast } from 'sonner';
import { Pagination } from '@/components/pagination';
import { DatePicker } from '@/components/ui/date-time-picker';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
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
type ServiceRow = { id: string; code: string; name: string; direct_visits: number; appointments: number; total_activity: number; completed: number; cancelled_or_rejected: number; rating_average: number | null; feedback_count: number; evaluation: string; evaluation_reason?: string };
type EvaluationSummary = Record<'attention' | 'insufficient_data' | 'good' | 'no_data', { count: number; services: ServiceRow[] }>;
type Props = { summary: { total_activity: number; direct_visits: number; appointments: number; active_services: number }; evaluationSummary: EvaluationSummary; priorities: ServiceRow[]; services: { data: ServiceRow[]; links: { url: string | null; label: string; active: boolean }[]; from: number | null; to: number | null; total: number }; serviceOptions: { id: string; code: string; name: string }[]; filters: Filters; layout_variant: 'admin' | 'front_office' };

const evaluation = { no_data: ['Belum Ada Data', 'text-muted-foreground', 'bg-muted/60'], insufficient_data: ['Data Belum Cukup', 'text-amber-700', 'bg-amber-50'], attention: ['Perlu Perhatian', 'text-red-700', 'bg-red-50'], good: ['Baik', 'text-emerald-700', 'bg-emerald-50'] } as const;
const shortcuts = [['today', 'Hari Ini'], ['week', '7 Hari Terakhir'], ['month', 'Bulan Ini'], ['last-month', 'Bulan Lalu']];
const pad = (value: number) => String(value).padStart(2, '0');
const localDate = (date: Date) => `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const activePeriod = (start: string, end: string) => {
    const format = (value: string) => new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(`${value}T00:00:00`));
    return start === end ? format(start) : `${format(start)} – ${format(end)}`;
};

export default function MonitoringIndex({ summary, evaluationSummary, priorities, services, serviceOptions, filters, layout_variant }: Props) {
    const [form, setForm] = useState(filters);
    const [loading, setLoading] = useState(false);
    const [filterOpen, setFilterOpen] = useState(false);
    const [exporting, setExporting] = useState(false);

    const exportExcel = async () => {
        setExporting(true);
        const query = new URLSearchParams(Object.entries(filters).filter((entry): entry is [string, string] => entry[1] !== null));

        try {
            const response = await fetch(`/monitoring-layanan/export?${query}`, { headers: { Accept: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' } });
            if (!response.ok) throw new Error('Export failed');
            const disposition = response.headers.get('content-disposition');
            const filename = disposition?.match(/filename="?([^";]+)"?/i)?.[1] ?? 'monitoring-layanan.xlsx';
            const url = URL.createObjectURL(await response.blob());
            const link = document.createElement('a');
            link.href = url;
            link.download = filename;
            link.click();
            URL.revokeObjectURL(url);
        } catch {
            toast.error('Gagal menyiapkan file Excel.');
        } finally {
            setExporting(false);
        }
    };

    const visit = (next: Filters, closeSheet = false) => {
        setLoading(true);
        if (closeSheet) setFilterOpen(false);
        router.get('/monitoring-layanan', next, { preserveState: true, replace: true, onFinish: () => setLoading(false) });
    };
    const apply = (event?: FormEvent, closeSheet = false) => { event?.preventDefault(); visit(form, closeSheet); };
    const shortcut = (type: string, applyImmediately: boolean) => {
        const now = new Date(); let start = new Date(now); let end = new Date(now);
        if (type === 'week') start.setDate(now.getDate() - 6);
        if (type === 'month') start = new Date(now.getFullYear(), now.getMonth(), 1);
        if (type === 'last-month') { start = new Date(now.getFullYear(), now.getMonth() - 1, 1); end = new Date(now.getFullYear(), now.getMonth(), 0); }
        const next = { ...form, start_date: localDate(start), end_date: localDate(end) };
        setForm(next);
        if (applyImmediately) visit(next);
    };
    const search = (event: FormEvent) => {
        event.preventDefault();
        visit({ ...filters, search: form.search });
    };
    const cards = [{ label: 'Total Aktivitas', value: summary.total_activity, icon: Activity }, { label: 'Kunjungan Langsung', value: summary.direct_visits, icon: ClipboardCheck }, { label: 'Janji Temu', value: summary.appointments, icon: CalendarDays }, { label: 'Layanan Aktif', value: summary.active_services, icon: Layers }];
    const evaluationCards = [
        { key: 'attention', label: 'Perlu Evaluasi', color: 'border-red-200 bg-red-50/60 text-red-700' },
        { key: 'insufficient_data', label: 'Data Belum Cukup', color: 'border-amber-200 bg-amber-50/60 text-amber-700' },
        { key: 'good', label: 'Performa Baik', color: 'border-emerald-200 bg-emerald-50/60 text-emerald-700' },
        { key: 'no_data', label: 'Belum Ada Data', color: 'border-border bg-muted/30 text-muted-foreground' },
    ] as const;
    const filterFields = (mobile = false) => <>
        <DatePicker id={mobile ? 'mobile_start_date' : 'start_date'} label="Tanggal Mulai" value={form.start_date} onChange={(value) => setForm({ ...form, start_date: value })} minDate={null} allowedDays={[0, 1, 2, 3, 4, 5, 6]} clearable={false} />
        <DatePicker id={mobile ? 'mobile_end_date' : 'end_date'} label="Tanggal Selesai" value={form.end_date} onChange={(value) => setForm({ ...form, end_date: value })} minDate={form.start_date ? new Date(`${form.start_date}T00:00:00`) : null} allowedDays={[0, 1, 2, 3, 4, 5, 6]} clearable={false} popoverAlign={mobile ? 'right' : 'left'} />
        <div><label className="pl-1 text-xs font-semibold text-muted-foreground/70">Layanan</label><Select value={form.service_id ?? 'all'} onValueChange={(value) => setForm({ ...form, service_id: value === 'all' ? null : value })}><SelectTrigger className="mt-1.5 h-11 rounded-xl"><SelectValue /></SelectTrigger><SelectContent><SelectItem value="all">Semua Layanan</SelectItem>{serviceOptions.map((service) => <SelectItem key={service.id} value={service.id}>{service.name}</SelectItem>)}</SelectContent></Select></div>
        <div><label className="pl-1 text-xs font-semibold text-muted-foreground/70">Urutkan</label><Select value={form.sort} onValueChange={(sort) => setForm({ ...form, sort })}><SelectTrigger className="mt-1.5 h-11 rounded-xl"><SelectValue /></SelectTrigger><SelectContent><SelectItem value="activity_desc">Aktivitas Tertinggi</SelectItem><SelectItem value="activity_asc">Aktivitas Terendah</SelectItem><SelectItem value="rating_desc">Rating Tertinggi</SelectItem><SelectItem value="rating_asc">Rating Terendah</SelectItem><SelectItem value="name_asc">Nama A–Z</SelectItem></SelectContent></Select></div>
    </>;

    return <AdminDashboardLayout variant={layout_variant}><Head title="Monitoring Layanan" /><div className="flex w-full min-w-0 flex-1 flex-col gap-3 p-3 sm:gap-4 sm:p-5 md:p-6">
        <section className="rounded-2xl border border-border bg-card p-4 neo-raised sm:p-5"><h1 className="text-xl font-bold sm:text-2xl">Monitoring Layanan</h1><p className="mt-1 text-xs leading-relaxed text-muted-foreground sm:text-sm">Pantau aktivitas, performa, dan evaluasi setiap layanan berdasarkan data kunjungan dan umpan balik pengunjung.</p></section>

        <div className="flex items-center justify-between gap-3 rounded-xl border border-border bg-card p-3 neo-sunken md:hidden"><div className="min-w-0"><p className="text-[10px] font-semibold tracking-wide text-muted-foreground uppercase">Periode aktif</p><p className="truncate text-sm font-semibold">{activePeriod(filters.start_date, filters.end_date)}</p></div><Sheet open={filterOpen} onOpenChange={setFilterOpen}><SheetTrigger asChild><button type="button" className="neo-raised active:neo-recessed inline-flex h-10 shrink-0 items-center gap-2 rounded-xl border border-border bg-card px-3 text-xs font-semibold text-primary transition-all duration-200 focus-visible:ring-2 focus-visible:ring-primary/30 focus-visible:outline-none"><SlidersHorizontal className="h-4 w-4" />Filter</button></SheetTrigger><SheetContent side="bottom" className="max-h-[92svh] gap-0 rounded-t-3xl border-border bg-card p-0"><SheetHeader className="border-b border-border px-4 py-4 text-left"><SheetTitle>Filter Monitoring</SheetTitle><SheetDescription>Atur periode, layanan, dan urutan hasil.</SheetDescription></SheetHeader><form onSubmit={(event) => apply(event, true)} className="overflow-y-auto px-4 py-4"><div className="-mx-1 mb-4 flex gap-2 overflow-x-auto px-1 pb-2">{shortcuts.map(([key, label]) => <button key={key} type="button" onClick={() => shortcut(key, false)} className="neo-raised active:neo-recessed h-9 shrink-0 rounded-lg border border-border bg-card px-3 text-xs font-medium transition-colors hover:text-primary">{label}</button>)}</div><div className="grid gap-3">{filterFields(true)}</div>{form.start_date > form.end_date && <p className="mt-2 text-xs text-destructive">Tanggal mulai tidak boleh melebihi tanggal selesai.</p>}<button disabled={loading || form.start_date > form.end_date} className="mt-5 h-11 w-full rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground transition-colors hover:bg-primary/90 disabled:opacity-50">{loading ? 'Memuat...' : 'Terapkan Filter'}</button></form></SheetContent></Sheet></div>

        <form onSubmit={(event) => apply(event)} className="hidden rounded-2xl border border-border bg-card p-4 neo-sunken md:block"><div className="mb-3 flex flex-wrap gap-2">{shortcuts.map(([key, label]) => <button key={key} type="button" onClick={() => shortcut(key, true)} className="rounded-lg border border-border bg-card px-3 py-2 text-xs font-medium transition-colors hover:text-primary neo-raised">{label}</button>)}</div><div className="grid gap-3 md:grid-cols-2 xl:grid-cols-5">{filterFields()}<button disabled={loading || form.start_date > form.end_date} className="h-11 self-end rounded-xl bg-primary px-5 text-sm font-semibold text-primary-foreground disabled:opacity-50">{loading ? 'Memuat...' : 'Terapkan Filter'}</button></div>{form.start_date > form.end_date && <p className="mt-2 text-xs text-destructive">Tanggal mulai tidak boleh melebihi tanggal selesai.</p>}</form>

        <section className="grid grid-cols-2 gap-2 lg:grid-cols-4">{cards.map(({ label, value, icon: Icon }) => <div key={label} className="flex min-h-24 items-center rounded-xl border border-border bg-card p-3 neo-raised"><div className="flex w-full items-center justify-between gap-2"><div className="min-w-0"><p className="text-[11px] leading-tight text-muted-foreground sm:text-xs">{label}</p><p className="mt-1 text-xl font-bold tabular-nums">{value}</p></div><Icon className="h-4 w-4 shrink-0 text-primary sm:h-5 sm:w-5" /></div></div>)}</section>

        <section className="space-y-3 rounded-2xl border border-border bg-card p-3 neo-raised sm:p-4"><div><h2 className="text-sm font-bold sm:text-base">Perlu Perhatian</h2><p className="text-xs text-muted-foreground">Ringkasan status evaluasi berdasarkan filter aktif.</p></div><div className="grid grid-cols-2 gap-2 lg:grid-cols-4">{evaluationCards.map((card) => <div key={card.key} className={`min-h-20 rounded-xl border p-3 neo-sunken ${card.color}`}><p className="text-xs font-semibold leading-tight">{card.label}</p><p className="mt-2 text-2xl font-bold tabular-nums">{evaluationSummary[card.key].count}</p></div>)}</div></section>

        <section className="rounded-2xl border border-border bg-card p-3 neo-raised sm:p-4"><div className="mb-3 flex items-center gap-2"><AlertTriangle className="h-5 w-5 text-amber-600" /><div><h2 className="text-sm font-bold sm:text-base">Prioritas Evaluasi</h2><p className="text-xs text-muted-foreground">Layanan berstatus Perlu Evaluasi, rating terendah lebih dahulu.</p></div></div>{priorities.length ? <div className="space-y-2">{priorities.map((service) => <article key={service.id} className="rounded-xl border border-red-100 bg-red-50/30 p-3 neo-sunken"><div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"><div className="min-w-0"><div className="flex flex-wrap items-center gap-2"><h3 className="break-words text-sm font-semibold">{service.name}</h3><span className="rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-semibold text-red-700">Perlu Evaluasi</span></div><p className="text-xs text-muted-foreground">{service.code}</p><p className="mt-2 text-xs font-medium">Rating {service.rating_average ?? '—'} / 5 <span className="text-muted-foreground">• {service.total_activity} Aktivitas • {service.feedback_count} Feedback</span></p><p className="mt-1 text-xs leading-relaxed text-muted-foreground">{service.evaluation_reason}</p></div><Link href={`/monitoring-layanan/${service.id}?start_date=${filters.start_date}&end_date=${filters.end_date}`} className="inline-flex min-h-10 shrink-0 items-center justify-end text-xs font-semibold text-primary">Lihat Detail →</Link></div></article>)}{evaluationSummary.attention.count > 5 && <button type="button" onClick={() => document.getElementById('daftar-layanan')?.scrollIntoView({ behavior: 'smooth' })} className="min-h-10 w-full rounded-xl border border-border bg-card px-4 text-xs font-semibold text-primary neo-raised sm:w-auto">Lihat Semua Prioritas</button>}</div> : <div className="rounded-xl border border-emerald-100 bg-emerald-50/40 p-5 text-center neo-sunken"><CheckCircle className="mx-auto h-6 w-6 text-emerald-600" /><p className="mt-2 text-sm font-semibold">Tidak Ada Layanan yang Memerlukan Evaluasi</p><p className="mx-auto mt-1 max-w-lg text-xs leading-relaxed text-muted-foreground">Semua layanan pada periode ini berada dalam kondisi baik atau belum memiliki data yang cukup untuk dievaluasi.</p></div>}</section>

        <section id="daftar-layanan" className="rounded-2xl border border-border bg-card p-3 neo-raised sm:p-4"><div className="mb-3 flex flex-col gap-2 sm:mb-4 sm:flex-row"><form onSubmit={search} className="flex min-w-0 flex-1 gap-2"><div className="relative flex-1"><Search className="absolute top-1/2 left-3 h-4 w-4 -translate-y-1/2 text-muted-foreground" /><Input value={form.search} onChange={(event) => setForm({ ...form, search: event.target.value })} aria-label="Cari layanan" placeholder="Cari nama atau kode layanan..." className="h-10 rounded-xl pl-9 sm:h-11" /></div><button className="h-10 rounded-xl bg-primary px-3 text-xs font-semibold text-primary-foreground sm:h-11 sm:px-4 sm:text-sm">Cari</button></form><button type="button" onClick={exportExcel} disabled={exporting} className="neo-raised active:neo-recessed inline-flex h-10 w-full items-center justify-center gap-2 rounded-xl border border-border bg-card px-4 text-xs font-semibold text-primary disabled:opacity-50 sm:h-11 sm:w-auto sm:text-sm"><Download className={`h-4 w-4 ${exporting ? 'animate-pulse' : ''}`} />{exporting ? 'Menyiapkan File...' : 'Export Excel'}</button></div>

        {services.data.length ? <><div className="hidden overflow-x-auto md:block"><table className="w-full text-left text-sm"><thead><tr className="border-b text-xs text-muted-foreground"><th className="p-3">Layanan</th><th className="p-3 text-center">Kunjungan</th><th className="p-3 text-center">Janji Temu</th><th className="p-3 text-center">Total</th><th className="p-3">Rating</th><th className="p-3">Evaluasi</th></tr></thead><tbody>{services.data.map((service) => <tr key={service.id} className="border-b border-border/50 hover:bg-muted/20"><td className="p-3"><Link href={`/monitoring-layanan/${service.id}?start_date=${filters.start_date}&end_date=${filters.end_date}`} className="font-semibold hover:text-primary">{service.name}</Link><p className="text-xs text-muted-foreground">{service.code}</p></td><td className="p-3 text-center">{service.direct_visits}</td><td className="p-3 text-center">{service.appointments}</td><td className="p-3 text-center font-bold">{service.total_activity}</td><td className="p-3">{service.rating_average ? `${service.rating_average} (${service.feedback_count})` : '—'}</td><td className={`p-3 font-medium ${evaluation[service.evaluation as keyof typeof evaluation][1]}`}>{evaluation[service.evaluation as keyof typeof evaluation][0]}</td></tr>)}</tbody></table></div>
        <div className="space-y-3 md:hidden">{services.data.map((service) => { const status = evaluation[service.evaluation as keyof typeof evaluation]; return <article key={service.id} className="rounded-xl border border-border bg-card p-3 neo-sunken"><div className="flex items-start justify-between gap-3"><div className="min-w-0"><h2 className="break-words text-sm font-semibold leading-snug">{service.name}</h2><p className="mt-0.5 text-[10px] font-medium tracking-wide text-muted-foreground">{service.code}</p></div><div className="shrink-0 text-right"><p className="text-xl font-bold tabular-nums">{service.total_activity}</p><p className="text-[9px] text-muted-foreground uppercase">Total</p></div></div><div className="mt-3 grid grid-cols-2 gap-2"><div className="rounded-lg border border-border/70 bg-card px-3 py-2"><p className="text-[10px] text-muted-foreground">Kunjungan</p><p className="font-semibold tabular-nums">{service.direct_visits}</p></div><div className="rounded-lg border border-border/70 bg-card px-3 py-2"><p className="text-[10px] text-muted-foreground">Janji Temu</p><p className="font-semibold tabular-nums">{service.appointments}</p></div></div><div className="mt-3 flex flex-wrap items-center justify-between gap-2"><span className="inline-flex items-center gap-1 text-xs font-medium"><Star className="h-3.5 w-3.5 fill-amber-400 text-amber-400" />{service.rating_average ?? '—'}<span className="text-muted-foreground">({service.feedback_count})</span></span><span className={`rounded-full border border-border px-2.5 py-1 text-[10px] font-semibold ${status[1]} ${status[2]}`}>{status[0]}</span></div><Link href={`/monitoring-layanan/${service.id}?start_date=${filters.start_date}&end_date=${filters.end_date}`} className="mt-3 flex min-h-10 items-center justify-end border-t border-border/70 pt-2 text-xs font-semibold text-primary transition-colors hover:text-primary/80 focus-visible:outline-none">Lihat Detail →</Link></article>; })}</div>
        <Pagination className="mt-4 max-w-full" links={services.links} from={services.from} to={services.to} total={services.total} /></> : <div className="py-12 text-center"><Layers className="mx-auto mb-2 h-7 w-7 text-muted-foreground" /><p className="font-semibold">Layanan tidak ditemukan</p><p className="text-xs text-muted-foreground">Ubah filter atau kata pencarian.</p></div>}</section>
    </div></AdminDashboardLayout>;
}
