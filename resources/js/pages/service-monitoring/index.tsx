import { Head, Link, router } from '@inertiajs/react';
import { motion, useReducedMotion } from 'framer-motion';
import {
    Activity,
    CalendarRange,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Download,
    Eye,
    LoaderCircle,
    Star,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import { useId, useState } from 'react';
import { toast } from 'sonner';
import { MonitoringFilters } from '@/components/monitoring-filters';
import { Pagination } from '@/components/pagination';
import { Button } from '@/components/ui/button';
import { DatePicker } from '@/components/ui/date-time-picker';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import {
    index as monitoringIndex,
    show as monitoringShow,
    exportMethod,
} from '@/routes/service-monitoring';
import type { PaginatedData } from '@/types';
import type {
    MonitoringFilters as Filters,
    MonitoringTeam,
} from '@/types/service-monitoring';

type ServiceRow = {
    registrations: number;
    official_tickets: number;
    waiting_pic: number;
    waiting_service: number;
    in_service: number;
    finished: number;
    cancelled: number;
    id: string;
    name: string;
    teams: string[];
    direct_visits: number;
    appointments: number;
    total_activity: number;
    rating_average: number | null;
    feedback_count: number;
};
type TrendItem = { label: string; direct_visits: number; appointments: number };
type Props = {
    summary: {
        total_activity: number;
        direct_visits: number;
        appointments: number;
        average_rating: number | null;
        feedback_count: number;
        rating_distribution: Record<string, number>;
    };
    services: PaginatedData<ServiceRow>;
    teams: MonitoringTeam[];
    activityServices: Pick<
        ServiceRow,
        'id' | 'name' | 'direct_visits' | 'appointments' | 'total_activity'
    >[];
    trend: { grouping: 'hour' | 'day' | 'week' | 'month'; items: TrendItem[] };
    filters: Filters;
    layout_variant: 'admin' | 'front_office';
};
type PeriodMode = 'today' | 'week' | 'month' | 'year' | 'custom';

const shortcuts: [PeriodMode, string][] = [
    ['today', 'Hari Ini'],
    ['week', '7 Hari'],
    ['month', 'Bulan Ini'],
    ['year', 'Tahun Ini'],
    ['custom', 'Pilih Periode'],
];
const pad = (value: number) => String(value).padStart(2, '0');
const localDate = (date: Date) =>
    `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
const parseDate = (value: string) => new Date(`${value}T00:00:00`);
const formatDate = (value: string, options?: Intl.DateTimeFormatOptions) =>
    new Intl.DateTimeFormat(
        'id-ID',
        options ?? { day: 'numeric', month: 'long', year: 'numeric' },
    ).format(parseDate(value));
const percentage = (value: number, total: number) =>
    total === 0 ? 0 : (value / total) * 100;

function Entrance({ order, children }: { order: number; children: ReactNode }) {
    const reducedMotion = useReducedMotion();

    return (
        <motion.div
            initial={reducedMotion ? false : { opacity: 0, y: 7 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{
                duration: reducedMotion ? 0 : 0.32,
                delay: reducedMotion ? 0 : order * 0.06,
            }}
        >
            {children}
        </motion.div>
    );
}

function periodMode(filters: Filters): PeriodMode {
    const today = localDate(new Date());
    const week = new Date();
    week.setDate(week.getDate() - 6);

    if (filters.start_date === today && filters.end_date === today) {
        return 'today';
    }

    if (filters.start_date === localDate(week) && filters.end_date === today) {
        return 'week';
    }

    if (
        filters.start_date === `${today.slice(0, 8)}01` &&
        filters.end_date === today
    ) {
        return 'month';
    }

    if (
        filters.start_date === `${today.slice(0, 4)}-01-01` &&
        filters.end_date === today
    ) {
        return 'year';
    }

    return 'custom';
}

function periodLabel(filters: Filters, mode: PeriodMode): string {
    if (mode === 'today') {
        return formatDate(filters.start_date);
    }

    if (mode === 'month') {
        return formatDate(filters.start_date, {
            month: 'long',
            year: 'numeric',
        });
    }

    if (mode === 'year') {
        return filters.start_date.slice(0, 4);
    }

    return `${formatDate(filters.start_date)}–${formatDate(filters.end_date)}`;
}

function integerTicks(maximum: number, desired = 4): number[] {
    if (maximum <= desired) {
        return Array.from({ length: maximum + 1 }, (_, index) => index);
    }

    const step = Math.ceil(maximum / desired);
    const ticks = Array.from(
        { length: Math.ceil(maximum / step) + 1 },
        (_, index) => index * step,
    );

    if (ticks.at(-1) !== maximum) {
        ticks.push(maximum);
    }

    return [...new Set(ticks)];
}

function Summary({ summary }: Pick<Props, 'summary'>) {
    const cards = [
        {
            label: 'Total Aktivitas',
            value: summary.total_activity,
            icon: Activity,
            color: 'text-primary',
        },
        {
            label: 'Kunjungan Langsung',
            value: summary.direct_visits,
            icon: CalendarRange,
            color: 'text-emerald-600',
        },
        {
            label: 'Janji Temu',
            value: summary.appointments,
            icon: CalendarRange,
            color: 'text-amber-500',
        },
    ];

    return (
        <section aria-labelledby="summary-title">
            <h2 id="summary-title" className="mb-2 text-sm font-bold">
                Ringkasan
            </h2>
            <div className="neo-sunken grid grid-cols-2 gap-2 rounded-xl bg-background p-2 sm:grid-cols-3 sm:gap-3 sm:p-0 sm:shadow-none">
                {cards.map(({ label, value, icon: Icon, color }, index) => (
                    <div
                        key={label}
                        className={`neo-sunken flex min-h-24 items-center gap-3 rounded-xl bg-background p-3 sm:p-4 ${index === 0 ? 'col-span-2 sm:col-span-1' : ''}`}
                    >
                        <Icon className={`size-5 shrink-0 ${color}`} />
                        <div className="min-w-0">
                            <strong className="block text-2xl font-bold text-foreground tabular-nums sm:text-3xl">
                                {value}
                            </strong>
                            <span className="text-xs leading-snug text-muted-foreground sm:text-sm">
                                {label}
                            </span>
                        </div>
                    </div>
                ))}
            </div>
        </section>
    );
}

function PopularityChart({
    services,
    total,
}: {
    services: Props['activityServices'];
    total: number;
}) {
    const reducedMotion = useReducedMotion();
    const [selected, setSelected] = useState<string | null>(null);
    const rows = services
        .filter((service) => service.total_activity > 0)
        .slice(0, 5);
    const maximum = Math.max(
        ...rows.map((service) => service.total_activity),
        0,
    );
    const ticks = integerTicks(maximum);

    if (rows.length === 0) {
        return (
            <EmptyState text="Belum ada aktivitas layanan pada periode ini." />
        );
    }

    return (
        <div className="min-w-0 space-y-5">
            {rows.map((service, index) => (
                <div
                    key={service.id}
                    className="relative"
                    onPointerLeave={() => setSelected(null)}
                >
                    <div className="mb-2 flex min-w-0 items-start justify-between gap-3">
                        <div className="min-w-0">
                            <p className="font-semibold break-words">
                                {service.name}
                            </p>
                            <p className="mt-0.5 flex flex-wrap gap-x-3 text-xs text-muted-foreground">
                                <span>
                                    <i className="mr-1 inline-block size-2 rounded-full bg-primary" />
                                    {service.direct_visits} kunjungan
                                </span>
                                <span>
                                    <i className="mr-1 inline-block size-2 rounded-full bg-amber-500" />
                                    {service.appointments} janji temu
                                </span>
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        className="relative block h-7 w-full overflow-visible rounded-sm bg-muted/50 text-left focus-visible:outline-2 focus-visible:outline-primary"
                        onPointerEnter={() => setSelected(service.id)}
                        onClick={() =>
                            setSelected(
                                selected === service.id ? null : service.id,
                            )
                        }
                        aria-label={`${service.name}, total ${service.total_activity} aktivitas`}
                    >
                        <span className="pointer-events-none absolute inset-0 flex justify-between">
                            {ticks.map((tick) => (
                                <i
                                    key={tick}
                                    className="h-full border-l border-border/50"
                                />
                            ))}
                        </span>
                        <motion.span
                            className="relative block h-full rounded-sm bg-primary"
                            initial={reducedMotion ? false : { width: 0 }}
                            animate={{
                                width: `${percentage(service.total_activity, maximum)}%`,
                            }}
                            transition={{
                                duration: reducedMotion ? 0 : 0.45,
                                delay: reducedMotion ? 0 : index * 0.05,
                            }}
                        />
                        <strong
                            className="absolute top-1/2 text-xs tabular-nums"
                            style={{
                                left: `min(calc(${percentage(service.total_activity, maximum)}% + 8px), calc(100% - 20px))`,
                                transform: 'translateY(-50%)',
                            }}
                        >
                            {service.total_activity}
                        </strong>
                    </button>
                    {selected === service.id && (
                        <Tooltip>
                            <strong>{service.name}</strong>
                            <p>Total: {service.total_activity}</p>
                            <p>Kunjungan langsung: {service.direct_visits}</p>
                            <p>Janji temu: {service.appointments}</p>
                            <p>
                                Kontribusi:{' '}
                                {percentage(
                                    service.total_activity,
                                    total,
                                ).toLocaleString('id-ID', {
                                    maximumFractionDigits: 1,
                                })}
                                %
                            </p>
                        </Tooltip>
                    )}
                </div>
            ))}
            <div className="flex justify-between border-t border-border/50 pt-1 text-[10px] text-muted-foreground">
                {ticks.map((tick) => (
                    <span key={tick}>{tick}</span>
                ))}
            </div>
        </div>
    );
}

function CompositionDonut({
    direct,
    appointments,
}: {
    direct: number;
    appointments: number;
}) {
    const total = direct + appointments;
    const directPercent = percentage(direct, total);
    const circumference = 2 * Math.PI * 42;

    return (
        <div className="flex flex-col items-center justify-center">
            <div className="relative size-44">
                <svg
                    viewBox="0 0 100 100"
                    className="size-full -rotate-90"
                    role="img"
                    aria-label={`Komposisi: ${direct} kunjungan langsung dan ${appointments} janji temu`}
                >
                    <circle
                        cx="50"
                        cy="50"
                        r="42"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="12"
                        className="text-muted/60"
                    />
                    {total > 0 && (
                        <>
                            <circle
                                cx="50"
                                cy="50"
                                r="42"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="12"
                                strokeDasharray={`${(directPercent / 100) * circumference} ${circumference}`}
                                className="text-primary"
                            />
                            <circle
                                cx="50"
                                cy="50"
                                r="42"
                                fill="none"
                                stroke="currentColor"
                                strokeWidth="12"
                                strokeDasharray={`${(percentage(appointments, total) / 100) * circumference} ${circumference}`}
                                strokeDashoffset={
                                    -((directPercent / 100) * circumference)
                                }
                                className="text-amber-500"
                            />
                        </>
                    )}
                </svg>
                <div className="absolute inset-0 flex flex-col items-center justify-center">
                    <strong className="text-2xl tabular-nums">{total}</strong>
                    <span className="text-[11px] text-muted-foreground">
                        Total Aktivitas
                    </span>
                </div>
            </div>
            <div className="mt-3 w-full space-y-2 text-xs">
                <Legend
                    color="bg-primary"
                    label="Kunjungan Langsung"
                    value={direct}
                    percent={directPercent}
                />
                <Legend
                    color="bg-amber-500"
                    label="Janji Temu"
                    value={appointments}
                    percent={percentage(appointments, total)}
                />
            </div>
        </div>
    );
}

function Legend({
    color,
    label,
    value,
    percent,
}: {
    color: string;
    label: string;
    value: number;
    percent: number;
}) {
    return (
        <div className="flex items-center gap-2">
            <i className={`size-2.5 rounded-full ${color}`} />
            <span className="min-w-0 flex-1">{label}</span>
            <strong className="tabular-nums">
                {value} ·{' '}
                {percent.toLocaleString('id-ID', { maximumFractionDigits: 1 })}%
            </strong>
        </div>
    );
}

function TrendChart({ trend }: { trend: Props['trend'] }) {
    const reducedMotion = useReducedMotion();
    const gradientId = useId();
    const [selected, setSelected] = useState<number | null>(null);
    const values = trend.items.map(
        (item) => item.direct_visits + item.appointments,
    );
    const maximum = Math.max(...values, 1);
    const width = 700;
    const height = 220;
    const left = 34;
    const right = 10;
    const top = 12;
    const bottom = 34;
    const plotWidth = width - left - right;
    const plotHeight = height - top - bottom;
    const point = (value: number, index: number) => ({
        x:
            left +
            (trend.items.length === 1
                ? plotWidth / 2
                : (index / (trend.items.length - 1)) * plotWidth),
        y: top + plotHeight - (value / maximum) * plotHeight,
    });
    const points = values.map(point);
    const line = points
        .map(({ x, y }, index) => `${index === 0 ? 'M' : 'L'} ${x} ${y}`)
        .join(' ');
    const area = points.length
        ? `${line} L ${points.at(-1)?.x} ${top + plotHeight} L ${points[0].x} ${top + plotHeight} Z`
        : '';
    const ticks = integerTicks(maximum);
    const labelEvery = Math.max(1, Math.ceil(trend.items.length / 6));

    return (
        <div className="relative h-[230px] w-full touch-manipulation">
            <svg
                viewBox={`0 0 ${width} ${height}`}
                preserveAspectRatio="none"
                className="size-full overflow-visible"
                role="img"
                aria-label="Grafik tren total aktivitas"
            >
                <defs>
                    <linearGradient id={gradientId} x1="0" y1="0" x2="0" y2="1">
                        <stop
                            offset="0"
                            stopColor="hsl(var(--primary))"
                            stopOpacity="0.2"
                        />
                        <stop
                            offset="1"
                            stopColor="hsl(var(--primary))"
                            stopOpacity="0.02"
                        />
                    </linearGradient>
                </defs>
                {ticks.map((tick) => {
                    const y = top + plotHeight - (tick / maximum) * plotHeight;

                    return (
                        <g key={tick}>
                            <line
                                x1={left}
                                x2={width - right}
                                y1={y}
                                y2={y}
                                className="stroke-border/60"
                                vectorEffect="non-scaling-stroke"
                            />
                            <text
                                x={left - 8}
                                y={y + 3}
                                textAnchor="end"
                                className="fill-muted-foreground text-[9px]"
                            >
                                {tick}
                            </text>
                        </g>
                    );
                })}
                {area && (
                    <motion.path
                        d={area}
                        fill={`url(#${gradientId})`}
                        initial={reducedMotion ? false : { opacity: 0 }}
                        animate={{ opacity: 1 }}
                    />
                )}
                {line && (
                    <motion.path
                        d={line}
                        fill="none"
                        stroke="hsl(var(--primary))"
                        strokeWidth="2.5"
                        vectorEffect="non-scaling-stroke"
                        initial={reducedMotion ? false : { pathLength: 0 }}
                        animate={{ pathLength: 1 }}
                        transition={{ duration: reducedMotion ? 0 : 0.55 }}
                    />
                )}
                {points.map(({ x, y }, index) => (
                    <g
                        key={`${trend.items[index].label}-${index}`}
                        onClick={() => setSelected(index)}
                        className="cursor-pointer"
                    >
                        <circle cx={x} cy={y} r="12" fill="transparent" />
                        <circle
                            cx={x}
                            cy={y}
                            r={
                                values[index] > 0 || selected === index
                                    ? 3.5
                                    : 0
                            }
                            fill="hsl(var(--primary))"
                            vectorEffect="non-scaling-stroke"
                        />
                        {(index % labelEvery === 0 ||
                            index === points.length - 1) && (
                            <text
                                x={x}
                                y={height - 10}
                                textAnchor="middle"
                                className="fill-muted-foreground text-[9px]"
                            >
                                {trend.items[index].label}
                            </text>
                        )}
                    </g>
                ))}
            </svg>
            {selected !== null && (
                <Tooltip>
                    <strong>{trend.items[selected].label}</strong>
                    <p>Total: {values[selected]}</p>
                    <p>
                        Kunjungan langsung:{' '}
                        {trend.items[selected].direct_visits}
                    </p>
                    <p>Janji temu: {trend.items[selected].appointments}</p>
                </Tooltip>
            )}
        </div>
    );
}

function QualityPanel({ summary }: Pick<Props, 'summary'>) {
    const maximum = Math.max(...Object.values(summary.rating_distribution), 1);
    const rating = summary.average_rating ?? 0;

    return (
        <section className="neo-sunken h-full rounded-xl bg-background p-4 sm:p-5">
            <header>
                <h2 className="font-bold">Kualitas Layanan</h2>
                <p className="mt-1 text-xs text-muted-foreground">
                    Sebaran penilaian feedback pengunjung.
                </p>
            </header>
            <div className="mt-5 flex items-end gap-3">
                <strong className="text-4xl tabular-nums">
                    {summary.average_rating?.toLocaleString('id-ID', {
                        maximumFractionDigits: 2,
                    }) ?? '—'}
                </strong>
                <span className="pb-1 text-xs text-muted-foreground">
                    dari 5
                </span>
            </div>
            <div
                className="mt-2 flex gap-1"
                aria-label={`Rating rata-rata ${rating} dari 5`}
            >
                {[1, 2, 3, 4, 5].map((star) => (
                    <span key={star} className="relative size-5">
                        <Star className="absolute size-5 text-muted-foreground/25" />
                        <span
                            className="absolute overflow-hidden"
                            style={{
                                width: `${Math.max(0, Math.min(1, rating - star + 1)) * 100}%`,
                            }}
                        >
                            <Star className="size-5 fill-amber-400 text-amber-400" />
                        </span>
                    </span>
                ))}
            </div>
            <p className="mt-2 text-sm text-muted-foreground">
                <strong className="text-foreground">
                    {summary.feedback_count}
                </strong>{' '}
                feedback{' '}
                {summary.feedback_count > 0 && summary.feedback_count < 3 && (
                    <span className="ml-1 font-medium text-amber-600">
                        Data terbatas
                    </span>
                )}
            </p>
            <div className="mt-5 space-y-2.5">
                {[5, 4, 3, 2, 1].map((star) => {
                    const value =
                        summary.rating_distribution[String(star)] ?? 0;

                    return (
                        <div
                            key={star}
                            className="grid grid-cols-[28px_minmax(0,1fr)_24px] items-center gap-2 text-xs"
                        >
                            <span>{star} ★</span>
                            <div className="h-2.5 rounded-full bg-muted/60">
                                <div
                                    className="h-full rounded-full bg-amber-500"
                                    style={{
                                        width: `${percentage(value, maximum)}%`,
                                    }}
                                />
                            </div>
                            <strong className="text-right tabular-nums">
                                {value}
                            </strong>
                        </div>
                    );
                })}
            </div>
        </section>
    );
}

function DetailData({
    services,
    filters,
}: {
    services: PaginatedData<ServiceRow>;
    filters: Filters;
}) {
    const returnTo = monitoringIndex.url({
        query: { ...filters, page: services.current_page },
    });
    const href = (id: string) =>
        monitoringShow.url(id, { query: { ...filters, return_to: returnTo } });

    return (
        <details className="neo-sunken overflow-hidden rounded-xl bg-background">
            <summary className="flex min-h-12 cursor-pointer list-none items-center justify-between gap-3 p-4 font-semibold text-primary">
                Lihat Detail Data <ChevronDown className="size-4 shrink-0" />
            </summary>
            <div className="border-t border-border">
                {services.data.length === 0 && (
                    <EmptyState text="Belum ada layanan sesuai filter." />
                )}
                <div className="hidden overflow-x-auto md:block">
                    <table className="w-full table-fixed text-left text-sm">
                        <thead>
                            <tr className="bg-muted/30 text-xs text-muted-foreground uppercase">
                                <th className="px-4 py-3">Peringkat</th>
                                <th className="w-1/5 px-4 py-3">Layanan</th>
                                <th className="w-1/5 px-4 py-3">Team</th>
                                <th className="px-3 py-3 text-center">
                                    Kunjungan
                                </th>
                                <th className="px-3 py-3 text-center">
                                    Janji Temu
                                </th>
                                <th className="px-3 py-3 text-center">Total</th>
                                <th className="px-3 py-3 text-center">
                                    Rating
                                </th>
                                <th className="px-4 py-3 text-right">Detail</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border/50">
                            {services.data.map((service, index) => (
                                <tr key={service.id}>
                                    <td className="px-4 py-3">
                                        {(services.from ?? 1) + index}
                                    </td>
                                    <td className="px-4 py-3 font-medium break-words">
                                        {service.name}
                                        <dl className="mt-2 space-y-1 text-xs font-normal text-muted-foreground">
                                            {(
                                                [
                                                    [
                                                        'Registrasi',
                                                        service.registrations,
                                                    ],
                                                    [
                                                        'Tiket resmi',
                                                        service.official_tickets,
                                                    ],
                                                    [
                                                        'Menunggu PIC',
                                                        service.waiting_pic,
                                                    ],
                                                    [
                                                        'Menunggu layanan',
                                                        service.waiting_service,
                                                    ],
                                                    [
                                                        'Sedang dilayani',
                                                        service.in_service,
                                                    ],
                                                    [
                                                        'Selesai',
                                                        service.finished,
                                                    ],
                                                    [
                                                        'Batal',
                                                        service.cancelled,
                                                    ],
                                                ] as const
                                            ).map(([label, count]) => (
                                                <div
                                                    key={label}
                                                    className="flex justify-between gap-2"
                                                >
                                                    <dt>{label}</dt>
                                                    <dd>{count}</dd>
                                                </div>
                                            ))}
                                        </dl>
                                    </td>
                                    <td className="px-4 py-3 break-words whitespace-normal">
                                        {service.teams.join(', ') || '—'}
                                    </td>
                                    <td className="px-3 py-3 text-center tabular-nums">
                                        {service.direct_visits}
                                    </td>
                                    <td className="px-3 py-3 text-center tabular-nums">
                                        {service.appointments}
                                    </td>
                                    <td className="px-3 py-3 text-center font-bold tabular-nums">
                                        {service.total_activity}
                                    </td>
                                    <td className="px-3 py-3 text-center tabular-nums">
                                        {service.rating_average ?? '—'}
                                    </td>
                                    <td className="px-4 py-3 text-right">
                                        <Link
                                            href={href(service.id)}
                                            className="neo-raised inline-flex h-9 items-center gap-1.5 rounded-lg px-3 text-xs font-medium text-primary"
                                        >
                                            <Eye className="size-3.5" /> Detail
                                        </Link>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <div className="divide-y divide-border/50 md:hidden">
                    {services.data.map((service, index) => (
                        <div
                            key={service.id}
                            className="grid grid-cols-[28px_minmax(0,1fr)_auto] items-center gap-2 p-3 text-xs"
                        >
                            <strong>{(services.from ?? 1) + index}</strong>
                            <div className="min-w-0">
                                <p className="font-semibold break-words">
                                    {service.name}
                                </p>
                                <p className="mt-1 break-words text-muted-foreground">
                                    Team: {service.teams.join(', ') || '—'}
                                </p>
                                <p className="mt-1 text-muted-foreground">
                                    {service.direct_visits} kunjungan ·{' '}
                                    {service.appointments} janji ·{' '}
                                    {service.rating_average ?? '—'} ★
                                </p>
                            </div>
                            <Link
                                href={href(service.id)}
                                aria-label={`Detail ${service.name}`}
                                className="neo-raised inline-flex size-9 items-center justify-center rounded-lg text-primary"
                            >
                                <Eye className="size-4" />
                            </Link>
                        </div>
                    ))}
                </div>
                <Pagination
                    links={services.links}
                    from={services.from}
                    to={services.to}
                    total={services.total}
                    className="border-t border-border p-4"
                />
            </div>
        </details>
    );
}

function Tooltip({ children }: { children: ReactNode }) {
    return (
        <div className="absolute top-full right-0 z-20 mt-2 w-56 rounded-lg border border-border bg-popover p-3 text-xs leading-relaxed text-popover-foreground shadow-md">
            {children}
        </div>
    );
}
function EmptyState({ text }: { text: string }) {
    return (
        <div className="flex min-h-40 flex-col items-center justify-center text-center">
            <Activity className="size-8 text-muted-foreground/40" />
            <p className="mt-3 text-sm text-muted-foreground">{text}</p>
        </div>
    );
}
function ChartSkeleton() {
    return (
        <div
            className="animate-pulse space-y-4"
            aria-label="Memuat visualisasi"
        >
            <div className="h-5 w-40 rounded bg-muted" />
            {[80, 62, 44].map((width) => (
                <div key={width} className="space-y-2">
                    <div className="h-3 w-32 rounded bg-muted" />
                    <div
                        className="h-7 rounded bg-muted"
                        style={{ width: `${width}%` }}
                    />
                </div>
            ))}
        </div>
    );
}

export default function MonitoringIndex({
    summary,
    services,
    activityServices,
    teams,
    trend,
    filters,
    layout_variant,
}: Props) {
    const [form, setForm] = useState(filters);
    const [customOpen, setCustomOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const [exporting, setExporting] = useState(false);
    const mode = periodMode(filters);
    const today = localDate(new Date());
    const interval = {
        hour: 'Per jam',
        day: 'Per hari',
        week: 'Per minggu',
        month: 'Per bulan',
    }[trend.grouping];

    const apply = (next: Filters) =>
        router.get(
            monitoringIndex.url(),
            { ...next, page: 1 },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            },
        );
    const shortcut = (type: Exclude<PeriodMode, 'custom'>) => {
        const end = new Date();
        const start = new Date(end);

        if (type === 'week') {
            start.setDate(end.getDate() - 6);
        }

        if (type === 'month') {
            start.setDate(1);
        }

        if (type === 'year') {
            start.setMonth(0, 1);
        }

        const next = {
            ...form,
            start_date: localDate(start),
            end_date: localDate(end),
        };
        setForm(next);
        apply(next);
    };
    const navigatePeriod = (direction: -1 | 1) => {
        if (!['today', 'month', 'year'].includes(mode)) {
            return;
        }

        const start = parseDate(filters.start_date);
        const end = parseDate(filters.end_date);

        if (mode === 'today') {
            start.setDate(start.getDate() + direction);
            end.setDate(end.getDate() + direction);
        } else if (mode === 'month') {
            start.setMonth(start.getMonth() + direction, 1);
            end.setMonth(end.getMonth() + direction + 1, 0);
        } else {
            start.setFullYear(start.getFullYear() + direction, 0, 1);
            end.setFullYear(end.getFullYear() + direction, 11, 31);
        }

        const cappedEnd = end > new Date() ? new Date() : end;
        const next = {
            ...form,
            start_date: localDate(start),
            end_date: localDate(cappedEnd),
        };
        setForm(next);
        apply(next);
    };
    const submitCustom = (event: FormEvent) => {
        event.preventDefault();

        if (form.start_date > form.end_date) {
            toast.error('Tanggal mulai tidak boleh setelah tanggal selesai.');

            return;
        }

        setCustomOpen(false);
        apply(form);
    };
    const exportExcel = async () => {
        setExporting(true);

        try {
            const response = await fetch(exportMethod.url({ query: filters }));

            if (!response.ok) {
                throw new Error();
            }

            const blob = await response.blob();
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = 'Monitoring-Layanan.xlsx';
            link.click();
            URL.revokeObjectURL(url);
        } catch {
            toast.error('Gagal mengekspor data. Silakan coba kembali.');
        } finally {
            setExporting(false);
        }
    };

    return (
        <AdminDashboardLayout variant={layout_variant}>
            <Head title="Monitoring Layanan" />
            <main className="flex w-full min-w-0 flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                <Entrance order={0}>
                    <header className="neo-subtle rounded-xl bg-background p-4">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h1 className="text-xl font-bold sm:text-2xl">
                                    Monitoring Layanan
                                </h1>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Pantau aktivitas kunjungan dan kualitas
                                    layanan berdasarkan feedback pengunjung.
                                </p>
                            </div>
                            <Button
                                onClick={exportExcel}
                                disabled={exporting || loading}
                                variant="outline"
                                className="neo-raised h-10 w-full gap-2 sm:w-auto"
                            >
                                <>
                                    {exporting ? (
                                        <LoaderCircle className="size-4 animate-spin" />
                                    ) : (
                                        <Download className="size-4" />
                                    )}{' '}
                                    Export Excel
                                </>
                            </Button>
                        </div>
                    </header>
                </Entrance>
                <Entrance order={1}>
                    <section className="neo-sunken rounded-xl bg-background p-3">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <label className="sm:hidden">
                                <span className="sr-only">Pilih periode</span>
                                <select
                                    value={mode}
                                    disabled={loading}
                                    onChange={(event) => {
                                        const value = event.target
                                            .value as PeriodMode;

                                        if (value === 'custom') {
                                            setCustomOpen(true);
                                        } else {
                                            shortcut(value);
                                        }
                                    }}
                                    className="neo-recessed h-10 w-full rounded-lg bg-background px-3 text-sm font-semibold"
                                >
                                    {shortcuts.map(([value, label]) => (
                                        <option key={value} value={value}>
                                            {label}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <div className="hidden flex-wrap gap-1 sm:flex">
                                {shortcuts.map(([value, label]) => (
                                    <button
                                        key={value}
                                        type="button"
                                        disabled={loading}
                                        onClick={() =>
                                            value === 'custom'
                                                ? setCustomOpen(true)
                                                : shortcut(value)
                                        }
                                        className={`min-h-9 rounded-lg px-3 text-xs font-semibold ${mode === value ? 'neo-recessed bg-primary/10 text-primary' : ''}`}
                                    >
                                        {label}
                                    </button>
                                ))}
                            </div>
                            <div className="flex items-center justify-between gap-2 sm:justify-end">
                                {['today', 'month', 'year'].includes(mode) && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-9"
                                        onClick={() => navigatePeriod(-1)}
                                        aria-label="Periode sebelumnya"
                                    >
                                        <ChevronLeft className="size-4" />
                                    </Button>
                                )}
                                <strong className="text-center text-xs sm:text-sm">
                                    {periodLabel(filters, mode)}
                                </strong>
                                {['today', 'month', 'year'].includes(mode) && (
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="size-9"
                                        disabled={filters.end_date >= today}
                                        onClick={() => navigatePeriod(1)}
                                        aria-label="Periode berikutnya"
                                    >
                                        <ChevronRight className="size-4" />
                                    </Button>
                                )}
                            </div>
                        </div>
                    </section>
                </Entrance>
                <MonitoringFilters
                    key={JSON.stringify(filters)}
                    filters={filters}
                    teams={teams}
                    disabled={loading}
                    onApply={(next) => {
                        setForm(next);
                        apply(next);
                    }}
                />
                <Sheet open={customOpen} onOpenChange={setCustomOpen}>
                    <SheetContent side="bottom">
                        <SheetHeader>
                            <SheetTitle>Pilih Periode</SheetTitle>
                            <SheetDescription>
                                Tentukan tanggal mulai dan selesai.
                            </SheetDescription>
                        </SheetHeader>
                        <form
                            onSubmit={submitCustom}
                            className="grid gap-4 p-4 sm:grid-cols-2"
                        >
                            <DatePicker
                                id="monitoring_start"
                                label="Tanggal Mulai"
                                value={form.start_date}
                                onChange={(value) =>
                                    setForm({ ...form, start_date: value })
                                }
                                minDate={null}
                                allowedDays={[0, 1, 2, 3, 4, 5, 6]}
                                clearable={false}
                            />
                            <DatePicker
                                id="monitoring_end"
                                label="Tanggal Selesai"
                                value={form.end_date}
                                onChange={(value) =>
                                    setForm({ ...form, end_date: value })
                                }
                                minDate={parseDate(form.start_date)}
                                allowedDays={[0, 1, 2, 3, 4, 5, 6]}
                                clearable={false}
                            />
                            <Button
                                disabled={
                                    loading ||
                                    form.start_date > form.end_date ||
                                    form.end_date > today
                                }
                                className="sm:col-span-2"
                            >
                                Terapkan
                            </Button>
                        </form>
                    </SheetContent>
                </Sheet>
                <div aria-busy={loading} className="space-y-4">
                    <Entrance order={2}>
                        <Summary summary={summary} />
                    </Entrance>
                    <Entrance order={3}>
                        <section aria-labelledby="popularity-title">
                            <h2
                                id="popularity-title"
                                className="mb-2 text-sm font-bold"
                            >
                                Popularitas Layanan
                            </h2>
                            <div className="neo-sunken grid gap-6 rounded-xl bg-background p-4 sm:p-5 lg:grid-cols-[minmax(0,1fr)_240px]">
                                <div className="min-w-0">
                                    <header className="mb-5">
                                        <h3 className="font-bold">
                                            Popularitas Layanan
                                        </h3>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            Layanan dengan aktivitas terbanyak
                                            pada periode aktif.
                                        </p>
                                    </header>
                                    {loading ? (
                                        <ChartSkeleton />
                                    ) : (
                                        <PopularityChart
                                            services={activityServices}
                                            total={summary.total_activity}
                                        />
                                    )}
                                </div>
                                <aside className="border-t border-border pt-5 lg:border-t-0 lg:border-l lg:pt-0 lg:pl-6">
                                    <h3 className="text-sm font-bold">
                                        Komposisi Aktivitas
                                    </h3>
                                    <CompositionDonut
                                        direct={summary.direct_visits}
                                        appointments={summary.appointments}
                                    />
                                </aside>
                            </div>
                        </section>
                    </Entrance>
                    <Entrance order={4}>
                        <section aria-labelledby="trend-quality-title">
                            <h2
                                id="trend-quality-title"
                                className="mb-2 text-sm font-bold"
                            >
                                Tren Aktivitas dan Kualitas
                            </h2>
                            <div className="grid gap-4 lg:grid-cols-12">
                                <div className="neo-sunken rounded-xl bg-background p-4 sm:p-5 lg:col-span-8">
                                    <header className="flex flex-wrap items-start justify-between gap-2">
                                        <div>
                                            <h3 className="font-bold">
                                                Tren Aktivitas
                                            </h3>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                Perubahan jumlah aktivitas
                                                sepanjang periode.
                                            </p>
                                        </div>
                                        <span className="rounded-full bg-primary/10 px-2.5 py-1 text-xs font-medium text-primary">
                                            {interval}
                                        </span>
                                    </header>
                                    <div className="mt-4">
                                        {loading ? (
                                            <ChartSkeleton />
                                        ) : (
                                            <TrendChart trend={trend} />
                                        )}
                                    </div>
                                </div>
                                <div className="lg:col-span-4">
                                    <QualityPanel summary={summary} />
                                </div>
                            </div>
                        </section>
                    </Entrance>
                    <Entrance order={5}>
                        <DetailData services={services} filters={filters} />
                    </Entrance>
                </div>
            </main>
        </AdminDashboardLayout>
    );
}
