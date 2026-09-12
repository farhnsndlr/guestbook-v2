import { Head, Link, router } from '@inertiajs/react';
import { Download, Eye, Filter, History as HistoryIcon, Search } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { Pagination } from '@/components/pagination';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { appointmentStatusConfig } from '@/lib/appointment-status';
import { cn } from '@/lib/utils';
import { visitStatusConfig } from '@/lib/visit-status';
import type { PaginationLink } from '@/types';

type Option = { id: string; name: string };
type Row = { id: string; type: 'visit' | 'appointment'; type_label: string; reference: string; activity_at: string; scheduled_at: string | null; started_at: string | null; completed_at: string | null; start_timing: { label: string; minutes: number } | null; visitor: Option; service: Option; staff: Option | null; status: string };
type Props = {
    history: { data: Row[]; links: PaginationLink[]; from: number | null; to: number | null; total: number };
    summary: { total: number; visits: number; appointments: number };
    filters: Record<string, string>;
    services: Option[];
    staff: Option[];
    staffContext: Option | null;
    layout_variant: 'admin' | 'front_office' | 'staff';
};

const fieldClass = 'h-10 rounded-xl border-border bg-card text-sm';
const dateTime = (value: string) => new Date(value).toLocaleString('id-ID', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Jakarta' }).replace(' pukul ', ' · ') + ' WIB';

export default function HistoryIndex({ history, summary, filters, services, staff, staffContext, layout_variant }: Props) {
    const [form, setForm] = useState({ search: filters.search ?? '', type: filters.type ?? 'all', service_id: filters.service_id ?? 'all', staff_id: filters.staff_id ?? 'all', period: filters.period ?? 'all', start_date: filters.start_date ?? '', end_date: filters.end_date ?? '', sort_direction: filters.sort_direction ?? 'desc', per_page: filters.per_page ?? '20' });
    const [loading, setLoading] = useState(false);
    const query = () => Object.fromEntries(Object.entries(form).filter(([, value]) => value && value !== 'all'));
    const submit = (event: FormEvent) => {
        event.preventDefault();
        router.get('/riwayat', query(), { preserveState: true, preserveScroll: true, onStart: () => setLoading(true), onFinish: () => setLoading(false) });
    };
    const update = (key: string, value: string) => setForm((current) => ({ ...current, [key]: value }));

    return <AdminDashboardLayout variant={layout_variant}>
        <Head title="Riwayat Pertemuan" />
        <div className="flex min-w-0 flex-col gap-4 p-3 sm:p-4 md:p-6">
            <header className="neo-raised flex flex-col gap-3 rounded-xl border border-border bg-card p-4 sm:flex-row sm:items-center sm:justify-between">
                <div><h1 className="text-xl font-bold sm:text-2xl">Riwayat Pertemuan</h1><p className="mt-1 text-sm text-muted-foreground">Pantau riwayat kunjungan langsung dan janji temu pengunjung.</p>{staffContext && <p className="mt-1 text-xs font-medium text-primary">Menampilkan riwayat untuk: {staffContext.name}</p>}</div>
                <a href={`/riwayat/export?${new URLSearchParams(query()).toString()}`} className="inline-flex h-10 items-center justify-center gap-2 rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground"><Download className="size-4" />Export Excel</a>
            </header>

            <form onSubmit={submit} className="neo-raised rounded-xl border border-border bg-card p-3 sm:p-4">
                <div className="mb-3 flex items-center gap-2 text-sm font-semibold"><Filter className="size-4" />Filter Riwayat Pertemuan</div>
                <div className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                    <div className="relative"><Search className="absolute top-3 left-3 size-4 text-muted-foreground" /><Input aria-label="Cari pengunjung" placeholder="Cari pengunjung..." value={form.search} onChange={(e) => update('search', e.target.value)} className={`${fieldClass} pl-9`} /></div>
                    <FilterSelect value={form.type} onChange={(v) => update('type', v)} placeholder="Jenis Aktivitas" items={[['all', 'Semua Aktivitas'], ['visit', 'Kunjungan Langsung'], ['appointment', 'Janji Temu']]} />
                    <FilterSelect value={form.service_id} onChange={(v) => update('service_id', v)} placeholder="Layanan" items={[['all', 'Semua Layanan'], ...services.map((x) => [x.id, x.name] as [string, string])]} />
                    {!staffContext && <FilterSelect value={form.staff_id} onChange={(v) => update('staff_id', v)} placeholder="Pegawai" items={[['all', 'Semua Pegawai'], ...staff.map((x) => [x.id, x.name] as [string, string])]} />}
                    <FilterSelect value={form.period} onChange={(v) => update('period', v)} placeholder="Periode" items={[['all', 'Semua Tanggal'], ['today', 'Hari Ini'], ['7_days', '7 Hari'], ['this_month', 'Bulan Ini'], ['this_year', 'Tahun Ini'], ['custom', 'Pilih Periode']]} />
                    <FilterSelect value={form.sort_direction} onChange={(v) => update('sort_direction', v)} placeholder="Urutan" items={[['desc', 'Tanggal Terbaru'], ['asc', 'Tanggal Terlama']]} />
                </div>
                {form.period === 'custom' && <div className="mt-3 grid gap-2 sm:grid-cols-2"><Input aria-label="Tanggal Mulai" type="date" value={form.start_date} onChange={(e) => update('start_date', e.target.value)} className={fieldClass} /><Input aria-label="Tanggal Akhir" type="date" value={form.end_date} onChange={(e) => update('end_date', e.target.value)} className={fieldClass} /></div>}
                <button type="submit" className="mt-3 inline-flex h-10 w-full items-center justify-center rounded-xl bg-primary px-4 text-sm font-semibold text-primary-foreground sm:w-auto">Cari</button>
            </form>

            <section className="grid grid-cols-3 gap-2">{[['Total Aktivitas', summary.total], ['Kunjungan Langsung', summary.visits], ['Janji Temu', summary.appointments]].map(([label, value]) => <div key={label} className="neo-raised rounded-xl border border-border bg-card p-3"><p className="text-xl font-bold tabular-nums">{value}</p><p className="text-xs text-muted-foreground">{label}</p></div>)}</section>

            <section className={cn('neo-raised min-w-0 rounded-xl border border-border bg-card transition-opacity', loading && 'opacity-60')}>
                {loading ? <div className="space-y-2 p-4">{[1,2,3,4].map((x) => <div key={x} className="h-20 animate-pulse rounded-xl bg-muted" />)}</div> : history.data.length === 0 ? <div className="p-10 text-center"><HistoryIcon className="mx-auto size-9 text-muted-foreground" /><h2 className="mt-3 font-semibold">{Object.keys(filters).length ? 'Riwayat Pertemuan Tidak Ditemukan' : 'Belum Ada Riwayat Pertemuan'}</h2><p className="mt-1 text-sm text-muted-foreground">Tidak ada aktivitas yang sesuai dengan filter yang dipilih.</p></div> : <>
                    <div className="hidden overflow-hidden md:block"><table className="w-full table-fixed text-left text-sm"><thead className="border-b bg-muted/40 text-xs text-muted-foreground"><tr>{['PENGUNJUNG','JENIS','LAYANAN','PEGAWAI','TANGGAL','STATUS','AKSI'].map((x) => <th key={x} className="px-3 py-3 font-semibold">{x}</th>)}</tr></thead><tbody>{history.data.map((row) => <HistoryRow key={`${row.type}-${row.id}`} row={row} />)}</tbody></table></div>
                    <div className="space-y-2 p-3 md:hidden">{history.data.map((row) => <HistoryCard key={`${row.type}-${row.id}`} row={row} />)}</div>
                </>}
                <Pagination links={history.links} from={history.from} to={history.to} total={history.total} className="border-t p-3" />
            </section>
        </div>
    </AdminDashboardLayout>;
}

function FilterSelect({ value, onChange, placeholder, items }: { value: string; onChange: (value: string) => void; placeholder: string; items: [string,string][] }) { return <Select value={value} onValueChange={onChange}><SelectTrigger className={fieldClass}><SelectValue placeholder={placeholder} /></SelectTrigger><SelectContent>{items.map(([id,name]) => <SelectItem key={id} value={id}>{name}</SelectItem>)}</SelectContent></Select>; }
function badge(row: Row) { return row.type === 'appointment' ? appointmentStatusConfig(row.status) : visitStatusConfig(row.status); }
function detail(row: Row) { return row.type === 'appointment' ? `/appointments/${row.id}` : `/visits/${row.id}`; }
function HistoryRow({ row }: { row: Row }) { const status = badge(row); return <tr className="border-b last:border-0"><td className="px-3 py-3"><p className="font-semibold break-words">{row.visitor.name}</p><p className="text-xs text-muted-foreground">{row.reference}</p></td><td className="px-3 py-3"><TypeBadge row={row} /></td><td className="px-3 py-3 break-words">{row.service.name}</td><td className="px-3 py-3 break-words">{row.staff?.name ?? '-'}</td><td className="px-3 py-3 text-xs"><Timing row={row} /></td><td className={cn('px-3 py-3 text-xs font-semibold', status.textColor)}>{status.label}</td><td className="px-3 py-3"><Link href={detail(row)} className="inline-flex items-center gap-1 font-semibold text-primary"><Eye className="size-4" />Detail</Link></td></tr>; }
function HistoryCard({ row }: { row: Row }) { const status = badge(row); return <article className="rounded-xl border p-3"><div className="flex flex-wrap items-center justify-between gap-2"><TypeBadge row={row} /><span className={cn('text-xs font-semibold', status.textColor)}>{status.label}</span></div><p className="mt-3 font-semibold">{row.visitor.name}</p><p className="text-sm text-muted-foreground">{row.service.name}</p><p className="text-xs text-muted-foreground">{row.staff?.name ?? '-'}</p><div className="mt-2"><Timing row={row} /></div><Link href={detail(row)} className="mt-3 inline-flex min-h-10 items-center gap-1 text-sm font-semibold text-primary">Lihat Detail →</Link></article>; }
function Timing({ row }: { row: Row }) { if (row.type === 'visit') return <p className="text-muted-foreground">Aktual: {dateTime(row.activity_at)}</p>; return <div className="space-y-1"><p><span className="text-muted-foreground">Jadwal:</span> {dateTime(row.scheduled_at ?? row.activity_at)}</p><p><span className="text-muted-foreground">Mulai:</span> {row.started_at ? dateTime(row.started_at) : '—'}</p><p><span className="text-muted-foreground">Selesai:</span> {row.completed_at ? dateTime(row.completed_at) : '—'}</p>{row.start_timing && <span className="inline-flex rounded-full border border-border bg-muted px-2 py-0.5 font-semibold text-foreground">{row.start_timing.label}</span>}</div>; }
function TypeBadge({ row }: { row: Row }) { return <span className={cn('inline-flex rounded-full border px-2 py-1 text-xs font-semibold', row.type === 'appointment' ? 'border-violet-200 bg-violet-50 text-violet-700' : 'border-blue-200 bg-blue-50 text-blue-700')}>{row.type_label}</span>; }
