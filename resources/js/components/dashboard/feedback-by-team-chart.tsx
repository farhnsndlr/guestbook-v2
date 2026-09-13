import { BarChart3 } from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import type { FeedbackByTeam } from '@/types';

type Props = {
    data: FeedbackByTeam[] | null;
};

type SortMode = 'rating_asc' | 'rating_desc' | 'count_desc';

export default function FeedbackByTeamChart({ data }: Props) {
    const [sortMode, setSortMode] = useState<SortMode>('rating_asc');

    const chartData = useMemo(() => {
        if (!data || data.length === 0) {
            return [];
        }

        const sorted = [...data].slice(0, 8);

        if (sortMode === 'rating_asc') {
            return sorted.sort((a, b) => {
                if (a.average_rating !== b.average_rating) {
                    return a.average_rating - b.average_rating;
                }

                return b.count - a.count;
            });
        }

        if (sortMode === 'rating_desc') {
            return sorted.sort((a, b) => {
                if (b.average_rating !== a.average_rating) {
                    return b.average_rating - a.average_rating;
                }

                return b.count - a.count;
            });
        }

        return sorted.sort((a, b) => {
            if (b.count !== a.count) {
                return b.count - a.count;
            }

            return a.average_rating - b.average_rating;
        });
    }, [data, sortMode]);

    const yAxisTicks = [5.0, 4.0, 3.0, 2.0, 1.0, 0.0];

    return (
        <section
            aria-labelledby="feedback-evaluation-title"
            className="neo-subtle flex min-w-0 flex-col rounded-xl border border-white/60 bg-card p-3 sm:p-4 lg:p-3 xl:p-4"
        >
            {/* Header & Controls */}
            <div className="mb-3 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <div className="min-w-0">
                    <h2
                        id="feedback-evaluation-title"
                        className="flex items-center gap-2 text-sm font-semibold text-foreground sm:gap-2.5"
                    >
                        <span
                            className="neo-subtle flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-white/60 bg-secondary text-primary"
                            aria-hidden="true"
                        >
                            <BarChart3 className="h-4 w-4" />
                        </span>
                        <span className="leading-snug break-words">
                            Evaluasi Kualitas Layanan
                        </span>
                    </h2>
                    <p className="mt-1 pl-10 text-xs text-muted-foreground sm:pl-[42px]">
                        Perbandingan penilaian layanan berdasarkan feedback
                        pengunjung.
                    </p>
                </div>

                {data && data.length > 0 && (
                    <div className="flex shrink-0 items-center gap-2 self-end sm:self-auto">
                        <label
                            htmlFor="sort-feedback"
                            className="hidden text-xs text-muted-foreground sm:inline"
                        >
                            Urutan:
                        </label>
                        <select
                            id="sort-feedback"
                            value={sortMode}
                            onChange={(e) =>
                                setSortMode(e.target.value as SortMode)
                            }
                            className="h-8 rounded-lg border border-border bg-background px-2.5 text-xs text-foreground focus:border-primary focus:ring-1 focus:ring-primary/20 focus:outline-none"
                            aria-label="Pilih urutan evaluasi"
                        >
                            <option value="rating_asc">Rating Terendah</option>
                            <option value="rating_desc">
                                Rating Tertinggi
                            </option>
                            <option value="count_desc">
                                Feedback Terbanyak
                            </option>
                        </select>
                    </div>
                )}
            </div>

            {data === null ? (
                <div className="neo-subtle flex min-h-32 flex-1 flex-col items-center justify-center rounded-xl bg-secondary/30 p-4 text-center">
                    <BarChart3
                        className="mb-2 h-7 w-7 text-muted-foreground/40"
                        aria-hidden="true"
                    />
                    <p className="text-xs font-medium text-muted-foreground">
                        Data evaluasi feedback tidak dapat dimuat.
                    </p>
                </div>
            ) : chartData.length === 0 ? (
                <div className="neo-subtle flex min-h-32 flex-1 flex-col items-center justify-center rounded-xl bg-secondary/30 p-4 text-center">
                    <BarChart3
                        className="mb-2 h-8 w-8 text-muted-foreground/40"
                        aria-hidden="true"
                    />
                    <p className="text-xs font-semibold text-foreground">
                        Belum Ada Data Evaluasi
                    </p>
                    <p className="mt-1 max-w-sm text-xs text-muted-foreground">
                        Data penilaian dari feedback pengunjung akan ditampilkan
                        di sini untuk evaluasi kualitas layanan.
                    </p>
                </div>
            ) : (
                <div className="neo-subtle flex min-h-[270px] flex-1 flex-col rounded-xl bg-secondary/30 p-3 sm:p-4">
                    <div className="flex min-w-0 flex-1">
                        {/* Y-Axis Label */}
                        <div className="flex h-44 shrink-0 items-center sm:h-52">
                            <span className="-rotate-180 text-[10px] font-medium tracking-wide text-muted-foreground [writing-mode:vertical-rl]">
                                Skala Rating (1–5)
                            </span>
                        </div>

                        {/* Chart Area */}
                        <div className="ml-1.5 flex min-w-0 flex-1 sm:ml-2.5">
                            {/* Y-Axis Ticks */}
                            <div
                                className="flex h-44 w-6 shrink-0 flex-col justify-between pr-1.5 text-right text-[10px] leading-none font-medium text-muted-foreground tabular-nums sm:h-52 sm:w-7"
                                aria-hidden="true"
                            >
                                {yAxisTicks.map((tick) => (
                                    <span key={tick}>{tick.toFixed(1)}</span>
                                ))}
                            </div>

                            {/* Bars & Grid Lines */}
                            <div className="min-w-0 flex-1">
                                <div className="relative h-44 border-b border-border/80 sm:h-52">
                                    {/* Horizontal Grid Lines */}
                                    <div
                                        className="pointer-events-none absolute inset-0 flex flex-col justify-between"
                                        aria-hidden="true"
                                    >
                                        {yAxisTicks.map((tick) => (
                                            <span
                                                key={tick}
                                                className="block border-t border-border/40 first:border-border/60"
                                            />
                                        ))}
                                    </div>

                                    {/* Vertical Bars */}
                                    <ol
                                        className="absolute inset-0 grid items-end gap-2 px-1 sm:gap-3 sm:px-2"
                                        style={{
                                            gridTemplateColumns: `repeat(${chartData.length}, minmax(0, 1fr))`,
                                        }}
                                        aria-label="Grafik batang evaluasi rating setiap unit kerja"
                                    >
                                        {chartData.map((item) => {
                                            const ratingPercent = Math.min(
                                                Math.max(
                                                    (item.average_rating /
                                                        5.0) *
                                                        100,
                                                    5,
                                                ),
                                                100,
                                            );
                                            const isNeedsEvaluation =
                                                item.average_rating < 3.0;
                                            const dist = item.distribution ?? {
                                                1: 0,
                                                2: 0,
                                                3: 0,
                                                4: 0,
                                                5: 0,
                                            };

                                            return (
                                                <li
                                                    key={item.team}
                                                    className="flex h-full min-w-0 items-end justify-center"
                                                >
                                                    <Tooltip>
                                                        <TooltipTrigger asChild>
                                                            <div
                                                                className={cn(
                                                                    'group relative w-full max-w-9 cursor-pointer rounded-t-[4px] transition-opacity duration-150 hover:opacity-90 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:max-w-11',
                                                                    isNeedsEvaluation
                                                                        ? 'bg-rose-600 dark:bg-rose-500'
                                                                        : 'bg-primary',
                                                                )}
                                                                style={{
                                                                    height: `${ratingPercent}%`,
                                                                }}
                                                                role="progressbar"
                                                                tabIndex={0}
                                                                aria-label={`${item.team}: Rata-rata ${item.average_rating.toFixed(2)} dari ${item.count} ulasan`}
                                                                aria-valuemin={
                                                                    0
                                                                }
                                                                aria-valuemax={
                                                                    5
                                                                }
                                                                aria-valuenow={
                                                                    item.average_rating
                                                                }
                                                            >
                                                                {/* Floating Label above Bar */}
                                                                <div className="absolute -top-7 left-1/2 flex -translate-x-1/2 flex-col items-center text-center whitespace-nowrap">
                                                                    <span
                                                                        className={cn(
                                                                            'text-xs font-semibold tabular-nums',
                                                                            isNeedsEvaluation
                                                                                ? 'font-bold text-rose-600 dark:text-rose-400'
                                                                                : 'text-foreground',
                                                                        )}
                                                                    >
                                                                        {item.average_rating.toFixed(
                                                                            1,
                                                                        )}
                                                                    </span>
                                                                    <span className="text-[10px] text-muted-foreground tabular-nums">
                                                                        {
                                                                            item.count
                                                                        }{' '}
                                                                        ulasan
                                                                    </span>
                                                                </div>
                                                            </div>
                                                        </TooltipTrigger>
                                                        <TooltipContent
                                                            side="top"
                                                            className="neo-subtle min-w-[200px] rounded-lg border border-border bg-popover p-3 text-popover-foreground"
                                                        >
                                                            <div className="space-y-2">
                                                                <div className="border-b border-border/50 pb-1.5">
                                                                    <p className="text-xs leading-snug font-semibold text-foreground">
                                                                        {
                                                                            item.team
                                                                        }
                                                                    </p>
                                                                </div>

                                                                <div className="space-y-1 text-xs">
                                                                    <div className="flex items-center justify-between gap-3">
                                                                        <span className="text-muted-foreground">
                                                                            Rata-rata
                                                                            Rating
                                                                        </span>
                                                                        <span
                                                                            className={cn(
                                                                                'font-semibold tabular-nums',
                                                                                isNeedsEvaluation
                                                                                    ? 'text-rose-600 dark:text-rose-400'
                                                                                    : 'text-foreground',
                                                                            )}
                                                                        >
                                                                            {item.average_rating.toFixed(
                                                                                2,
                                                                            )}{' '}
                                                                            /
                                                                            5.0
                                                                        </span>
                                                                    </div>
                                                                    <div className="flex items-center justify-between gap-3">
                                                                        <span className="text-muted-foreground">
                                                                            Total
                                                                            Feedback
                                                                        </span>
                                                                        <span className="font-medium text-foreground tabular-nums">
                                                                            {
                                                                                item.count
                                                                            }{' '}
                                                                            ulasan
                                                                        </span>
                                                                    </div>
                                                                    {isNeedsEvaluation && (
                                                                        <div className="mt-1 rounded bg-rose-50 px-2 py-0.5 text-[11px] font-medium text-rose-700 dark:bg-rose-950/40 dark:text-rose-300">
                                                                            Perlu
                                                                            evaluasi
                                                                            layanan
                                                                        </div>
                                                                    )}
                                                                </div>

                                                                {/* Distribution Table */}
                                                                <div className="border-t border-border/50 pt-2">
                                                                    <p className="mb-1 text-[10px] font-medium tracking-wider text-muted-foreground uppercase">
                                                                        Distribusi
                                                                        Nilai
                                                                    </p>
                                                                    <div className="space-y-0.5 text-[11px]">
                                                                        {[
                                                                            5,
                                                                            4,
                                                                            3,
                                                                            2,
                                                                            1,
                                                                        ].map(
                                                                            (
                                                                                star,
                                                                            ) => (
                                                                                <div
                                                                                    key={
                                                                                        star
                                                                                    }
                                                                                    className="flex items-center justify-between text-muted-foreground"
                                                                                >
                                                                                    <span>
                                                                                        Nilai{' '}
                                                                                        {
                                                                                            star
                                                                                        }
                                                                                    </span>
                                                                                    <span className="font-mono text-foreground tabular-nums">
                                                                                        {dist[
                                                                                            star as keyof typeof dist
                                                                                        ] ??
                                                                                            0}
                                                                                    </span>
                                                                                </div>
                                                                            ),
                                                                        )}
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </TooltipContent>
                                                    </Tooltip>
                                                </li>
                                            );
                                        })}
                                    </ol>
                                </div>

                                {/* X-Axis Labels */}
                                <ol
                                    className="mt-2.5 grid gap-2 px-1 sm:gap-3 sm:px-2"
                                    style={{
                                        gridTemplateColumns: `repeat(${chartData.length}, minmax(0, 1fr))`,
                                    }}
                                    aria-label="Nama unit kerja pada sumbu X"
                                >
                                    {chartData.map((item) => (
                                        <li
                                            key={item.team}
                                            className="line-clamp-2 min-w-0 text-center text-[10px] leading-tight font-medium text-foreground/80"
                                            title={item.team}
                                        >
                                            {item.team}
                                        </li>
                                    ))}
                                </ol>
                            </div>
                        </div>
                    </div>

                    {/* Footer Legend */}
                    <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-border/40 pt-2.5 text-xs text-muted-foreground">
                        <div className="flex flex-wrap items-center gap-4">
                            <span className="flex items-center gap-1.5">
                                <span className="h-2.5 w-2.5 rounded-xs bg-primary" />
                                <span>Performa Standar / Baik (≥ 3.0)</span>
                            </span>
                            <span className="flex items-center gap-1.5">
                                <span className="h-2.5 w-2.5 rounded-xs bg-rose-600 dark:bg-rose-500" />
                                <span>Perlu Evaluasi (&lt; 3.0)</span>
                            </span>
                        </div>
                        <span className="hidden text-[11px] text-muted-foreground/70 sm:inline">
                            Arahkan kursor pada batang untuk melihat distribusi
                            nilai
                        </span>
                    </div>
                </div>
            )}
        </section>
    );
}
