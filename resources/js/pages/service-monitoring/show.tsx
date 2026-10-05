import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarDays,
    ClipboardCheck,
    Star,
    Users,
} from 'lucide-react';
import { useState } from 'react';
import { MonitoringFilters } from '@/components/monitoring-filters';
import { Pagination } from '@/components/pagination';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { show as monitoringShow } from '@/routes/service-monitoring';
import type { PaginatedData } from '@/types';
import type {
    MonitoringActivity,
    MonitoringFilters as Filters,
    MonitoringTeam,
} from '@/types/service-monitoring';

type Props = {
    service: {
        id: string;
        name: string;
        code: string;
        direct_visits: number;
        appointments: number;
        total_activity: number;
        rating_average: number | null;
        feedback_count: number;
        rating_distribution: Record<string, number>;
        staff: { id: string; name: string }[];
        teams: string[];
        activities: PaginatedData<MonitoringActivity>;
        trend: {
            date: string;
            direct_visits: number;
            appointments: number;
            total: number;
        }[];
    };
    filters: Filters;
    teams: MonitoringTeam[];
    return_to: string;
    layout_variant: 'admin' | 'front_office';
};

export default function MonitoringShow({
    service,
    filters,
    teams,
    return_to,
    layout_variant,
}: Props) {
    const [loading, setLoading] = useState(false);
    const max = Math.max(1, ...service.trend.map((day) => day.total));
    const enoughFeedback = service.feedback_count > 0;
    const evaluation =
        !service.total_activity && !enoughFeedback
            ? 'Belum terdapat cukup data untuk memberikan indikasi evaluasi layanan.'
            : !enoughFeedback
              ? 'Aktivitas tersedia, namun belum terdapat feedback untuk memberikan indikasi kualitas layanan.'
              : service.rating_average! < 3
                ? 'Berdasarkan data yang tersedia, rating rata-rata layanan perlu perhatian.'
                : 'Berdasarkan data yang tersedia, aktivitas dan feedback layanan menunjukkan indikasi baik.';

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title={`Monitoring ${service.name}`} />
            <div className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                <section className="neo-subtle rounded-xl border border-border bg-card px-4 py-4">
                    <Link
                        href={return_to}
                        className="mb-3 inline-flex items-center gap-1 text-xs font-medium text-primary"
                    >
                        <ArrowLeft className="h-3.5 w-3.5" />
                        Kembali
                    </Link>
                    <h1 className="text-xl font-bold sm:text-2xl">
                        {service.name}
                    </h1>
                    <p className="text-xs text-muted-foreground">
                        {service.code} · {filters.start_date} sampai{' '}
                        {filters.end_date} WIB
                    </p>
                </section>
                <MonitoringFilters
                    key={JSON.stringify(filters)}
                    filters={filters}
                    teams={teams}
                    disabled={loading}
                    onApply={(next) =>
                        router.get(
                            monitoringShow.url(service.id),
                            { ...next, return_to, page: 1 },
                            {
                                preserveScroll: true,
                                preserveState: true,
                                replace: true,
                                onStart: () => setLoading(true),
                                onFinish: () => setLoading(false),
                            },
                        )
                    }
                />
                <section className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                    {[
                        [service.total_activity, 'Total Aktivitas', Users],
                        [service.direct_visits, 'Kunjungan', ClipboardCheck],
                        [service.appointments, 'Janji Temu', CalendarDays],
                    ].map(([value, label, Icon]) => {
                        const Component = Icon as typeof Users;

                        return (
                            <div
                                key={label as string}
                                className="neo-subtle rounded-xl border border-border bg-card p-3 last:col-span-2 sm:last:col-span-1"
                            >
                                <Component className="mb-2 h-4 w-4 text-primary" />
                                <p className="text-xl font-bold">
                                    {value as number}
                                </p>
                                <p className="truncate text-[10px] text-muted-foreground sm:text-xs">
                                    {label as string}
                                </p>
                            </div>
                        );
                    })}
                </section>
                <section className="neo-sunken min-w-0 overflow-hidden rounded-xl border border-border bg-card p-4">
                    <h2 className="mb-4 font-semibold">
                        Aktivitas Berdasarkan Waktu
                    </h2>
                    {service.trend.some((day) => day.total) ? (
                        <div
                            className="flex h-48 min-w-0 items-end gap-0.5 overflow-hidden border-b border-border px-1 sm:gap-1"
                            role="img"
                            aria-label="Grafik tren aktivitas per hari"
                        >
                            {service.trend.map((day) => (
                                <div
                                    key={day.date}
                                    className="group flex min-w-0 flex-1 flex-col items-center justify-end"
                                >
                                    <span className="mb-1 hidden text-[9px] group-hover:block">
                                        {day.total}
                                    </span>
                                    <div
                                        title={`${day.date}: ${day.total} aktivitas`}
                                        className="w-full max-w-8 rounded-t bg-primary/70 hover:bg-primary"
                                        style={{
                                            height: `${Math.max(4, (day.total / max) * 160)}px`,
                                        }}
                                    />
                                    <span className="mt-1 hidden text-[8px] text-muted-foreground min-[400px]:block">
                                        {day.date.slice(8)}
                                    </span>
                                </div>
                            ))}
                        </div>
                    ) : (
                        <p className="py-12 text-center text-sm text-muted-foreground">
                            Belum ada aktivitas pada periode ini.
                        </p>
                    )}
                </section>
                <section
                    className="neo-sunken min-w-0 rounded-xl border border-border bg-card p-4"
                    aria-busy={loading}
                >
                    <h2 className="font-semibold">Detail Aktivitas Internal</h2>
                    <p className="mt-2 text-sm break-words text-muted-foreground">
                        Team: {service.teams.join(', ') || '—'}
                    </p>
                    {service.activities.data.length === 0 ? (
                        <p className="py-8 text-center text-sm text-muted-foreground">
                            Belum ada aktivitas sesuai filter.
                        </p>
                    ) : (
                        <div className="mt-4 grid min-w-0 gap-3 lg:grid-cols-2">
                            {service.activities.data.map((activity) => (
                                <article
                                    key={`${activity.type}-${activity.id}`}
                                    className="min-w-0 rounded-xl border border-border p-3"
                                >
                                    <h3 className="font-semibold break-words">
                                        {activity.visitor}
                                    </h3>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {activity.date} WIB ·{' '}
                                        {activity.type === 'visit'
                                            ? 'Kunjungan Langsung'
                                            : 'Janji Temu'}
                                    </p>
                                    <dl className="mt-3 grid min-w-0 grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                                        {[
                                            ['Layanan', activity.service],
                                            ['Team', activity.team],
                                            [
                                                'Pegawai Pelaksana',
                                                activity.staff,
                                            ],
                                            [
                                                'Status Assignment',
                                                {
                                                    unassigned:
                                                        'Belum ditugaskan',
                                                    legacy: 'Legacy',
                                                    assigned: 'Ditugaskan',
                                                }[activity.assignment_status],
                                            ],
                                            ['Status', activity.status],
                                            [
                                                'Rating',
                                                activity.rating === null
                                                    ? '—'
                                                    : `${activity.rating} / 5`,
                                            ],
                                            ['Keperluan', activity.purpose],
                                            [
                                                'Hasil Pertemuan',
                                                activity.meeting_result,
                                            ],
                                            [
                                                'Tindak Lanjut',
                                                activity.follow_up,
                                            ],
                                            [
                                                'Status Tindak Lanjut',
                                                activity.follow_up_status,
                                            ],
                                            [
                                                'Pencatat Hasil',
                                                activity.result_recorder,
                                            ],
                                        ].map(([label, value]) => (
                                            <div
                                                key={label}
                                                className="min-w-0"
                                            >
                                                <dt className="text-xs text-muted-foreground">
                                                    {label}
                                                </dt>
                                                <dd className="mt-1 break-words whitespace-pre-wrap">
                                                    {value || '—'}
                                                </dd>
                                            </div>
                                        ))}
                                    </dl>
                                </article>
                            ))}
                        </div>
                    )}
                    <Pagination
                        links={service.activities.links}
                        from={service.activities.from}
                        to={service.activities.to}
                        total={service.activities.total}
                        className="mt-4"
                    />
                </section>
                <div className="grid gap-4 lg:grid-cols-2">
                    <section className="neo-subtle rounded-xl border border-border bg-card p-4">
                        <h2 className="mb-3 flex items-center gap-2 font-semibold">
                            <Star className="h-4 w-4 text-amber-500" />
                            Feedback
                        </h2>
                        <p className="text-2xl font-bold">
                            {service.rating_average ?? '—'}{' '}
                            <span className="text-sm font-normal text-muted-foreground">
                                / 5 ({service.feedback_count} feedback)
                            </span>
                        </p>
                        <div className="mt-4 space-y-2">
                            {[5, 4, 3, 2, 1].map((rating) => (
                                <div
                                    key={rating}
                                    className="flex items-center gap-2 text-xs"
                                >
                                    <span className="w-4">{rating}</span>
                                    <div className="h-2 flex-1 overflow-hidden rounded bg-muted">
                                        <div
                                            className="h-full bg-amber-400"
                                            style={{
                                                width: `${service.feedback_count ? (service.rating_distribution[String(rating)] / service.feedback_count) * 100 : 0}%`,
                                            }}
                                        />
                                    </div>
                                    <span className="w-6 text-right">
                                        {
                                            service.rating_distribution[
                                                String(rating)
                                            ]
                                        }
                                    </span>
                                </div>
                            ))}
                        </div>
                    </section>
                    <section className="neo-subtle rounded-xl border border-border bg-card p-4">
                        <h2 className="mb-3 font-semibold">
                            Evaluasi & Pegawai
                        </h2>
                        <p className="neo-sunken rounded-xl border border-border p-3 text-sm text-muted-foreground">
                            {evaluation}
                        </p>
                        <p className="mt-4 text-xs font-semibold">
                            Pegawai terkait
                        </p>
                        <div className="mt-2 flex flex-wrap gap-2">
                            {service.staff.length ? (
                                service.staff.map((staff) => (
                                    <span
                                        key={staff.id}
                                        className="rounded-full border border-border px-3 py-1 text-xs"
                                    >
                                        {staff.name}
                                    </span>
                                ))
                            ) : (
                                <span className="text-xs text-muted-foreground">
                                    Belum ada pegawai ditugaskan.
                                </span>
                            )}
                        </div>
                    </section>
                </div>
            </div>
        </AdminDashboardLayout>
    );
}
