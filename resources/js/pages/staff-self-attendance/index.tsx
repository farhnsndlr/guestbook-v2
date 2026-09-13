import { Head, router } from '@inertiajs/react';
import { Check, Circle, X } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { AttendanceStatCard } from '@/components/attendance-stat-card';
import {
    MobileFilterActions,
    MobileFilterSheet,
} from '@/components/mobile-filter-sheet';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';

type Attendance = {
    id: string;
    attendance_date: string;
    status: 'present' | 'absent';
    recorded_at: string;
    recorded_by: string;
    notes: string | null;
};
type Props = {
    today: Attendance | null;
    summary: {
        total: number;
        present: number;
        absent: number;
        percentage: number | null;
    };
    attendances: {
        data: Attendance[];
        links: Array<{ url: string | null; label: string; active: boolean }>;
    };
    filters: { period: string; start_date: string; end_date: string };
};

const date = (value: string) =>
    new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'full',
        timeZone: 'Asia/Jakarta',
    }).format(new Date(`${value}T00:00:00+07:00`));
const time = (value: string) =>
    new Intl.DateTimeFormat('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        timeZone: 'Asia/Jakarta',
    }).format(new Date(value)) + ' WIB';

export default function StaffSelfAttendance({
    today,
    summary,
    attendances,
    filters,
}: Props) {
    const [period, setPeriod] = useState(filters.period);
    const [startDate, setStartDate] = useState(filters.start_date);
    const [endDate, setEndDate] = useState(filters.end_date);
    const [processing, setProcessing] = useState(false);
    const apply = () =>
        router.get(
            '/pegawai/absen',
            {
                period,
                start_date: period === 'custom' ? startDate : undefined,
                end_date: period === 'custom' ? endDate : undefined,
            },
            { preserveScroll: true, preserveState: true, replace: true },
        );
    const checkIn = () => {
        setProcessing(true);
        router.post(
            '/pegawai/absen',
            {},
            {
                preserveScroll: true,
                onSuccess: () => toast.success('Absensi berhasil dicatat.'),
                onFinish: () => setProcessing(false),
            },
        );
    };
    const filterFields = (
        <>
            <div>
                <Label>Periode</Label>
                <Select value={period} onValueChange={setPeriod}>
                    <SelectTrigger className="neo-recessed mt-1">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="current_month">Bulan Ini</SelectItem>
                        <SelectItem value="previous_month">
                            Bulan Sebelumnya
                        </SelectItem>
                        <SelectItem value="current_year">Tahun Ini</SelectItem>
                        <SelectItem value="custom">Pilih Periode</SelectItem>
                    </SelectContent>
                </Select>
            </div>
            {period === 'custom' && (
                <div className="grid grid-cols-2 gap-3">
                    <div>
                        <Label htmlFor="start-date">Tanggal Mulai</Label>
                        <Input
                            id="start-date"
                            type="date"
                            value={startDate}
                            onChange={(event) =>
                                setStartDate(event.target.value)
                            }
                        />
                    </div>
                    <div>
                        <Label htmlFor="end-date">Tanggal Akhir</Label>
                        <Input
                            id="end-date"
                            type="date"
                            value={endDate}
                            min={startDate}
                            onChange={(event) => setEndDate(event.target.value)}
                        />
                    </div>
                </div>
            )}
        </>
    );

    return (
        <AdminDashboardLayout variant="staff">
            <Head title="Absensi Saya" />
            <main className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                <header className="neo-subtle rounded-xl bg-card p-5">
                    <h1 className="text-xl font-bold text-foreground">
                        Absensi Saya
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Lakukan absensi dan pantau riwayat kehadiran Anda.
                    </p>
                </header>
                <section className="neo-sunken rounded-xl bg-card p-5">
                    <div className="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p className="text-sm font-semibold">
                                Absensi Hari Ini
                            </p>
                            <p className="mt-1 text-sm text-muted-foreground">
                                {new Intl.DateTimeFormat('id-ID', {
                                    dateStyle: 'full',
                                    timeZone: 'Asia/Jakarta',
                                }).format(new Date())}
                            </p>
                            <p
                                className={`mt-4 flex items-center gap-2 font-semibold ${today?.status === 'present' ? 'text-emerald-700' : today?.status === 'absent' ? 'text-rose-700' : 'text-amber-700'}`}
                            >
                                {today?.status === 'present' ? (
                                    <Check />
                                ) : today?.status === 'absent' ? (
                                    <X />
                                ) : (
                                    <Circle />
                                )}
                                {today?.status === 'present'
                                    ? 'Hadir'
                                    : today?.status === 'absent'
                                      ? 'Tidak Hadir'
                                      : 'Belum Absen'}
                            </p>
                            {today?.recorded_at && (
                                <p className="mt-1 text-xs text-muted-foreground">
                                    {time(today.recorded_at)}
                                </p>
                            )}
                            {today?.status === 'absent' && (
                                <p className="mt-2 text-xs text-muted-foreground">
                                    Perubahan harus dilakukan petugas berwenang.
                                </p>
                            )}
                        </div>
                        <Button
                            disabled={processing || today !== null}
                            onClick={checkIn}
                            className="neo-raised active:neo-recessed w-full sm:w-auto"
                        >
                            {processing && <Spinner />}
                            {today ? 'Sudah Absen' : 'Absen Sekarang'}
                        </Button>
                    </div>
                </section>
                <section className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <AttendanceStatCard
                        value={summary.total}
                        label="Total Hari Tercatat"
                        tone="blue"
                    />
                    <AttendanceStatCard
                        value={summary.present}
                        label="Hadir"
                        tone="green"
                    />
                    <AttendanceStatCard
                        value={summary.absent}
                        label="Tidak Hadir"
                        tone="red"
                    />
                    <AttendanceStatCard
                        value={summary.percentage ?? 0}
                        label={
                            summary.percentage === null
                                ? 'Belum ada data'
                                : 'Persentase Kehadiran (%)'
                        }
                        tone="amber"
                    />
                </section>
                <section className="neo-recessed hidden items-end gap-3 rounded-xl bg-card p-4 md:flex">
                    <div className="flex-1 space-y-3">{filterFields}</div>
                    <Button onClick={apply}>Terapkan Filter</Button>
                </section>
                <div className="flex items-center justify-between gap-3 md:hidden">
                    <p className="text-xs text-muted-foreground">
                        {filters.start_date} – {filters.end_date}
                    </p>
                    <MobileFilterSheet
                        title="Filter Rekap"
                        activeCount={period === 'current_month' ? 0 : 1}
                    >
                        {filterFields}
                        <MobileFilterActions
                            onApply={apply}
                            onReset={() => setPeriod('current_month')}
                        />
                    </MobileFilterSheet>
                </div>
                <section className="neo-sunken overflow-hidden rounded-xl bg-card">
                    <div className="hidden overflow-x-auto md:block">
                        <table className="w-full text-left text-sm">
                            <thead className="text-xs text-muted-foreground uppercase">
                                <tr>
                                    <th className="p-4">Tanggal</th>
                                    <th>Status</th>
                                    <th>Waktu Absen</th>
                                    <th>Dicatat Oleh</th>
                                    <th>Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                {attendances.data.map((item) => (
                                    <tr
                                        key={item.id}
                                        className="border-t border-border"
                                    >
                                        <td className="p-4">
                                            {date(item.attendance_date)}
                                        </td>
                                        <td>
                                            <span className="flex items-center gap-2">
                                                <i
                                                    className={`size-2 rounded-full ${item.status === 'present' ? 'bg-emerald-500' : 'bg-rose-500'}`}
                                                />
                                                {item.status === 'present'
                                                    ? 'Hadir'
                                                    : 'Tidak Hadir'}
                                            </span>
                                        </td>
                                        <td>{time(item.recorded_at)}</td>
                                        <td>{item.recorded_by}</td>
                                        <td className="max-w-xs break-words">
                                            {item.notes || '—'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <div className="divide-y divide-border md:hidden">
                        {attendances.data.map((item) => (
                            <article key={item.id} className="p-4">
                                <div className="flex justify-between gap-3">
                                    <strong>
                                        {date(item.attendance_date)}
                                    </strong>
                                    <span>
                                        {item.status === 'present'
                                            ? 'Hadir'
                                            : 'Tidak Hadir'}
                                    </span>
                                </div>
                                <p className="mt-2 text-xs text-muted-foreground">
                                    {time(item.recorded_at)} ·{' '}
                                    {item.recorded_by}
                                </p>
                                {item.notes && (
                                    <details className="mt-2 text-sm">
                                        <summary>Keterangan</summary>
                                        <p className="mt-1 break-words">
                                            {item.notes}
                                        </p>
                                    </details>
                                )}
                            </article>
                        ))}
                    </div>
                    {attendances.data.length === 0 && (
                        <p className="p-8 text-center text-sm text-muted-foreground">
                            Belum ada data
                        </p>
                    )}
                </section>
                <Pagination links={attendances.links} />
            </main>
        </AdminDashboardLayout>
    );
}
