import {
    AlertCircle,
    CheckCircle2,
    MessageSquare,
    Star,
    ThumbsUp,
} from 'lucide-react';
import { cn } from '@/lib/utils';
import type { FeedbackSummary } from '@/types/analytics';

type Props = {
    summary: FeedbackSummary | null | undefined;
    periodLabel?: string;
    className?: string;
};

export default function FeedbackRatingCard({
    summary,
    periodLabel,
    className,
}: Props) {
    const total = summary?.total_feedback ?? 0;
    const avg = summary?.average_rating;
    const distribution = summary?.distribution ?? {
        1: 0,
        2: 0,
        3: 0,
        4: 0,
        5: 0,
    };
    const topService = summary?.top_service;
    const attentionService = summary?.attention_service;

    return (
        <section
            aria-labelledby="feedback-rating-title"
            className={cn(
                'neo-subtle flex min-w-0 flex-col rounded-xl border border-border bg-card p-4',
                className,
            )}
        >
            {/* Header */}
            <div className="mb-3 flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <h2
                        id="feedback-rating-title"
                        className="flex items-center gap-2 text-sm font-semibold text-foreground"
                    >
                        <span
                            className="neo-subtle flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-border bg-secondary text-primary"
                            aria-hidden="true"
                        >
                            <Star className="h-4 w-4 fill-amber-400 text-amber-400" />
                        </span>
                        <span className="leading-snug break-words">
                            Rating & Kepuasan Pengunjung
                        </span>
                    </h2>
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        Ringkasan evaluasi kepuasan layanan berdasarkan ulasan
                        pengunjung.
                    </p>
                </div>
            </div>

            {total === 0 || avg === null || avg === undefined ? (
                <div className="neo-sunken flex min-h-36 flex-1 flex-col items-center justify-center rounded-xl border border-border bg-card py-6 text-center">
                    <MessageSquare
                        className="mb-2 h-7 w-7 text-muted-foreground/40"
                        aria-hidden="true"
                    />
                    <p className="text-xs font-semibold text-foreground">
                        Belum ada feedback untuk periode ini
                    </p>
                    <p className="mt-1 max-w-xs text-xs text-muted-foreground">
                        Belum terdapat formulir feedback yang diisi pengunjung
                        pada periode waktu yang dipilih.
                    </p>
                </div>
            ) : (
                <div className="flex flex-1 flex-col justify-between space-y-4">
                    {/* Main Stats Grid */}
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-12 sm:items-center">
                        {/* Rating Score Box */}
                        <div className="neo-sunken flex flex-col items-center justify-center rounded-xl border border-border bg-secondary/30 p-4 text-center sm:col-span-5">
                            <span className="text-4xl font-extrabold tracking-tight text-foreground tabular-nums sm:text-5xl">
                                {avg.toFixed(1)}
                            </span>
                            <div className="mt-1.5 flex items-center gap-1">
                                {[1, 2, 3, 4, 5].map((s) => (
                                    <Star
                                        key={s}
                                        className={cn(
                                            'h-4 w-4',
                                            s <= Math.round(avg)
                                                ? 'fill-amber-400 text-amber-400'
                                                : 'text-muted-foreground/30',
                                        )}
                                    />
                                ))}
                            </div>
                            <span className="mt-2 text-xs font-medium text-muted-foreground">
                                Berdasarkan{' '}
                                <strong className="font-semibold text-foreground tabular-nums">
                                    {total}
                                </strong>{' '}
                                ulasan
                            </span>
                        </div>

                        {/* Distribution Breakdown */}
                        <div className="space-y-1.5 sm:col-span-7">
                            {[5, 4, 3, 2, 1].map((star) => {
                                const count =
                                    distribution[
                                        star as keyof typeof distribution
                                    ] ?? 0;
                                const pct =
                                    total > 0 ? (count / total) * 100 : 0;

                                return (
                                    <div
                                        key={star}
                                        className="flex items-center gap-2 text-xs"
                                    >
                                        <span className="flex w-12 shrink-0 items-center gap-1 text-muted-foreground">
                                            <span>{star}</span>
                                            <Star className="h-3 w-3 fill-amber-400 text-amber-400" />
                                        </span>
                                        <div className="neo-sunken relative h-2.5 flex-1 overflow-hidden rounded-full border border-border/50 bg-secondary/40">
                                            <div
                                                style={{ width: `${pct}%` }}
                                                className="h-full rounded-full bg-amber-400 transition-all duration-300"
                                            />
                                        </div>
                                        <span className="w-14 shrink-0 text-right text-[11px] text-muted-foreground tabular-nums">
                                            {count}{' '}
                                            <span className="text-[10px] text-muted-foreground/60">
                                                ({pct.toFixed(0)}%)
                                            </span>
                                        </span>
                                    </div>
                                );
                            })}
                        </div>
                    </div>

                    {/* Insights: Top Service & Attention Needed */}
                    <div className="grid grid-cols-1 gap-2.5 pt-1 sm:grid-cols-2">
                        {/* Highest rated service */}
                        <div className="neo-subtle rounded-xl border border-emerald-500/20 bg-emerald-50/40 p-3 dark:bg-emerald-950/20">
                            <div className="flex items-center gap-1.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                                <ThumbsUp className="h-3.5 w-3.5" />
                                <span>Rating Tertinggi</span>
                            </div>
                            {topService ? (
                                <div className="mt-1.5">
                                    <p
                                        className="line-clamp-2 text-xs leading-snug font-semibold break-words text-foreground"
                                        title={topService.name}
                                    >
                                        {topService.name}
                                    </p>
                                    <p className="mt-0.5 text-[11px] text-muted-foreground">
                                        ★{' '}
                                        <strong className="font-semibold text-foreground">
                                            {topService.average_rating.toFixed(
                                                1,
                                            )}
                                        </strong>{' '}
                                        dari {topService.feedback_count} ulasan
                                    </p>
                                </div>
                            ) : (
                                <p className="mt-1.5 text-[11px] text-muted-foreground">
                                    {total < 3
                                        ? 'Perlu minimal 3 ulasan per layanan untuk evaluasi representatif.'
                                        : 'Belum ada layanan dengan data yang mencukupi.'}
                                </p>
                            )}
                        </div>

                        {/* Needs attention */}
                        <div
                            className={cn(
                                'neo-subtle rounded-xl border p-3',
                                attentionService
                                    ? 'border-rose-500/20 bg-rose-50/40 dark:bg-rose-950/20'
                                    : 'border-border bg-secondary/20',
                            )}
                        >
                            <div className="flex items-center gap-1.5 text-xs font-semibold">
                                {attentionService ? (
                                    <>
                                        <AlertCircle className="h-3.5 w-3.5 text-rose-600 dark:text-rose-400" />
                                        <span className="text-rose-700 dark:text-rose-300">
                                            Perlu Perhatian
                                        </span>
                                    </>
                                ) : (
                                    <>
                                        <CheckCircle2 className="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400" />
                                        <span className="text-foreground">
                                            Evaluasi Layanan
                                        </span>
                                    </>
                                )}
                            </div>
                            {attentionService ? (
                                <div className="mt-1.5">
                                    <p
                                        className="line-clamp-2 text-xs leading-snug font-semibold break-words text-foreground"
                                        title={attentionService.name}
                                    >
                                        {attentionService.name}
                                    </p>
                                    <p className="mt-0.5 text-[11px] text-rose-600 dark:text-rose-400">
                                        ★{' '}
                                        {attentionService.average_rating.toFixed(
                                            1,
                                        )}{' '}
                                        ({attentionService.feedback_count}{' '}
                                        ulasan) — di bawah standar (3.0)
                                    </p>
                                </div>
                            ) : (
                                <p className="mt-1.5 text-[11px] text-muted-foreground">
                                    {total < 3
                                        ? 'Data feedback belum cukup representatif.'
                                        : 'Semua layanan dengan ulasan representatif memiliki performa baik (≥ 3.0).'}
                                </p>
                            )}
                        </div>
                    </div>

                    {periodLabel && (
                        <p className="border-t border-border/40 pt-2 text-[10px] text-muted-foreground/70">
                            Data ulasan berdasarkan periode: {periodLabel}
                        </p>
                    )}
                </div>
            )}
        </section>
    );
}
