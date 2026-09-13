import { TrendingUp } from 'lucide-react';
import { useId } from 'react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import type { ActivityTrendItem, AnalyticsGrouping } from '@/types/analytics';

type Props = {
    data: ActivityTrendItem[] | null | undefined;
    grouping: AnalyticsGrouping;
    className?: string;
};

const groupingLabels: Record<AnalyticsGrouping, string> = {
    day: 'Per Hari',
    week: 'Per Minggu',
    month: 'Per Bulan',
};

export default function ActivityTrendChart({
    data,
    grouping,
    className,
}: Props) {
    const rawItems = data ?? [];
    const gradientIdDirect = useId();
    const gradientIdAppt = useId();

    const hasData = rawItems.some((i) => i.total > 0);
    const maxVal = Math.max(
        ...rawItems.map((i) => Math.max(i.direct_visits, i.appointments)),
        3,
    );

    // SVG coordinate space
    const svgWidth = 540;
    const svgHeight = 210;
    const padLeft = 32;
    const padRight = 16;
    const padTop = 20;
    const padBottom = 30;

    const plotWidth = svgWidth - padLeft - padRight;
    const plotHeight = svgHeight - padTop - padBottom;

    const getX = (index: number) => {
        if (rawItems.length <= 1) {
            return padLeft + plotWidth / 2;
        }

        return padLeft + (index / (rawItems.length - 1)) * plotWidth;
    };

    const getY = (val: number) => {
        const ratio = Math.min(Math.max(val / maxVal, 0), 1);

        return padTop + plotHeight - ratio * plotHeight;
    };

    // Paths
    const directPoints = rawItems.map((item, idx) => ({
        x: getX(idx),
        y: getY(item.direct_visits),
        item,
    }));
    const apptPoints = rawItems.map((item, idx) => ({
        x: getX(idx),
        y: getY(item.appointments),
        item,
    }));

    const makeLinePath = (points: Array<{ x: number; y: number }>) => {
        if (points.length === 0) {
            return '';
        }

        return points.reduce(
            (acc, curr, i) =>
                i === 0
                    ? `M ${curr.x} ${curr.y}`
                    : `${acc} L ${curr.x} ${curr.y}`,
            '',
        );
    };

    const makeAreaPath = (points: Array<{ x: number; y: number }>) => {
        if (points.length === 0) {
            return '';
        }

        const line = makeLinePath(points);
        const last = points[points.length - 1];
        const first = points[0];
        const bottom = padTop + plotHeight;

        return `${line} L ${last.x} ${bottom} L ${first.x} ${bottom} Z`;
    };

    const directLine = makeLinePath(directPoints);
    const directArea = makeAreaPath(directPoints);

    const apptLine = makeLinePath(apptPoints);
    const apptArea = makeAreaPath(apptPoints);

    // Select evenly spaced indices for X-axis labels (max 5)
    const labelIndices = (() => {
        const count = rawItems.length;

        if (count <= 5) {
            return rawItems.map((_, i) => i);
        }

        return [
            0,
            Math.floor(count * 0.25),
            Math.floor(count * 0.5),
            Math.floor(count * 0.75),
            count - 1,
        ];
    })();

    const yTicks = [maxVal, Math.round(maxVal / 2), 0];

    return (
        <section
            aria-labelledby="activity-trend-title"
            className={cn(
                'neo-subtle flex min-w-0 flex-col rounded-xl border border-border bg-card p-4',
                className,
            )}
        >
            {/* Header */}
            <div className="mb-3 flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <div className="flex items-center gap-2">
                        <span
                            className="neo-subtle flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-border bg-secondary text-primary"
                            aria-hidden="true"
                        >
                            <TrendingUp className="h-4 w-4" />
                        </span>
                        <h2
                            id="activity-trend-title"
                            className="text-sm leading-snug font-semibold break-words text-foreground"
                        >
                            Tren Aktivitas
                        </h2>
                        <span className="neo-subtle rounded-full bg-secondary px-2 py-0.5 text-[10px] font-semibold text-muted-foreground">
                            {groupingLabels[grouping]}
                        </span>
                    </div>
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        Perkembangan kunjungan langsung & janji temu pada
                        periode yang dipilih.
                    </p>
                </div>
            </div>

            {!hasData ? (
                <div className="neo-sunken flex min-h-36 flex-1 flex-col items-center justify-center rounded-xl border border-border bg-card py-6 text-center">
                    <TrendingUp
                        className="mb-2 h-7 w-7 text-muted-foreground/40"
                        aria-hidden="true"
                    />
                    <p className="text-xs font-semibold text-foreground">
                        Belum ada data untuk periode ini
                    </p>
                    <p className="mt-1 max-w-xs text-xs text-muted-foreground">
                        Belum terdapat aktivitas layanan pada rentang waktu ini.
                    </p>
                </div>
            ) : (
                <div className="flex flex-1 flex-col justify-between">
                    <div className="relative w-full overflow-hidden">
                        <svg
                            viewBox={`0 0 ${svgWidth} ${svgHeight}`}
                            className="h-44 w-full overflow-visible sm:h-52"
                            preserveAspectRatio="none"
                            aria-hidden="true"
                        >
                            <defs>
                                <linearGradient
                                    id={gradientIdDirect}
                                    x1="0"
                                    y1="0"
                                    x2="0"
                                    y2="1"
                                >
                                    <stop
                                        offset="0%"
                                        stopColor="#067ac1"
                                        stopOpacity="0.25"
                                    />
                                    <stop
                                        offset="100%"
                                        stopColor="#067ac1"
                                        stopOpacity="0.0"
                                    />
                                </linearGradient>
                                <linearGradient
                                    id={gradientIdAppt}
                                    x1="0"
                                    y1="0"
                                    x2="0"
                                    y2="1"
                                >
                                    <stop
                                        offset="0%"
                                        stopColor="#f59e0b"
                                        stopOpacity="0.25"
                                    />
                                    <stop
                                        offset="100%"
                                        stopColor="#f59e0b"
                                        stopOpacity="0.0"
                                    />
                                </linearGradient>
                            </defs>

                            {/* Horizontal Grid lines */}
                            {yTicks.map((tick) => {
                                const yPos = getY(tick);

                                return (
                                    <g key={tick}>
                                        <line
                                            x1={padLeft}
                                            y1={yPos}
                                            x2={padLeft + plotWidth}
                                            y2={yPos}
                                            stroke="currentColor"
                                            className="text-border/50"
                                            strokeDasharray="3 3"
                                            strokeWidth="1"
                                        />
                                        <text
                                            x={padLeft - 6}
                                            y={yPos + 3}
                                            textAnchor="end"
                                            className="fill-muted-foreground text-[10px] font-medium tabular-nums"
                                        >
                                            {tick}
                                        </text>
                                    </g>
                                );
                            })}

                            {/* Areas */}
                            <path
                                d={directArea}
                                fill={`url(#${gradientIdDirect})`}
                            />
                            <path
                                d={apptArea}
                                fill={`url(#${gradientIdAppt})`}
                            />

                            {/* Lines */}
                            <path
                                d={directLine}
                                fill="none"
                                stroke="#067ac1"
                                strokeWidth="2.5"
                                strokeLinecap="round"
                                strokeLinejoin="round"
                            />
                            <path
                                d={apptLine}
                                fill="none"
                                stroke="#f59e0b"
                                strokeWidth="2.5"
                                strokeLinecap="round"
                                strokeLinejoin="round"
                            />

                            {/* X-axis Labels */}
                            {labelIndices.map((idx) => {
                                const item = rawItems[idx];

                                if (!item) {
                                    return null;
                                }

                                const x = getX(idx);
                                const isFirst = idx === 0;
                                const isLast = idx === rawItems.length - 1;
                                const anchor = isFirst
                                    ? 'start'
                                    : isLast
                                      ? 'end'
                                      : 'middle';

                                return (
                                    <text
                                        key={idx}
                                        x={x}
                                        y={padTop + plotHeight + 18}
                                        textAnchor={anchor}
                                        className="fill-muted-foreground text-[10px] font-medium"
                                    >
                                        {item.label}
                                    </text>
                                );
                            })}
                        </svg>

                        {/* Interactive Data Points overlay */}
                        <div
                            className="pointer-events-none absolute inset-0"
                            style={{
                                left: `${(padLeft / svgWidth) * 100}%`,
                                right: `${(padRight / svgWidth) * 100}%`,
                                top: `${(padTop / svgHeight) * 100}%`,
                                bottom: `${(padBottom / svgHeight) * 100}%`,
                            }}
                        >
                            <div className="relative h-full w-full">
                                {rawItems.map((item, idx) => {
                                    const leftPct =
                                        rawItems.length <= 1
                                            ? 50
                                            : (idx / (rawItems.length - 1)) *
                                              100;

                                    return (
                                        <div
                                            key={item.period_key}
                                            style={{ left: `${leftPct}%` }}
                                            className="pointer-events-auto absolute top-0 bottom-0 -ml-2.5 flex w-5 cursor-pointer items-center justify-center hover:bg-foreground/5"
                                        >
                                            <Tooltip>
                                                <TooltipTrigger asChild>
                                                    <div className="h-full w-full" />
                                                </TooltipTrigger>
                                                <TooltipContent
                                                    side="top"
                                                    className="text-xs"
                                                >
                                                    <p className="font-semibold">
                                                        {item.label}
                                                    </p>
                                                    <div className="mt-1 space-y-0.5 text-[11px]">
                                                        <p className="flex justify-between gap-3 text-muted-foreground">
                                                            <span className="flex items-center gap-1.5">
                                                                <span className="h-2 w-2 rounded-full bg-primary" />
                                                                Kunjungan:
                                                            </span>
                                                            <strong className="text-foreground">
                                                                {
                                                                    item.direct_visits
                                                                }
                                                            </strong>
                                                        </p>
                                                        <p className="flex justify-between gap-3 text-muted-foreground">
                                                            <span className="flex items-center gap-1.5">
                                                                <span className="h-2 w-2 rounded-full bg-amber-500" />
                                                                Janji Temu:
                                                            </span>
                                                            <strong className="text-foreground">
                                                                {
                                                                    item.appointments
                                                                }
                                                            </strong>
                                                        </p>
                                                        <p className="flex justify-between gap-3 border-t border-border/50 pt-0.5 font-semibold text-foreground">
                                                            <span>Total:</span>
                                                            <span>
                                                                {item.total}
                                                            </span>
                                                        </p>
                                                    </div>
                                                </TooltipContent>
                                            </Tooltip>
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    </div>

                    {/* Legend */}
                    <div className="mt-2 flex flex-wrap items-center justify-between gap-2 border-t border-border/40 pt-2.5 text-[11px] text-muted-foreground">
                        <div className="flex items-center gap-4">
                            <span className="flex items-center gap-1.5">
                                <span className="h-2.5 w-2.5 rounded-full bg-primary" />
                                <span>Kunjungan Langsung</span>
                            </span>
                            <span className="flex items-center gap-1.5">
                                <span className="h-2.5 w-2.5 rounded-full bg-amber-500" />
                                <span>Janji Temu</span>
                            </span>
                        </div>
                        <span className="hidden text-[10px] text-muted-foreground/70 sm:inline">
                            Arahkan kursor pada grafik untuk detail
                        </span>
                    </div>
                </div>
            )}
        </section>
    );
}
