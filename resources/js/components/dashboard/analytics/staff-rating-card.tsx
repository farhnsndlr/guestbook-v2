import { CalendarDays, Star, UserCheck, Users } from 'lucide-react';
import { cn } from '@/lib/utils';
import type { StaffInsight } from '@/types/analytics';

type Props = {
    insight: StaffInsight | null | undefined;
    periodLabel?: string;
    className?: string;
};

export default function StaffRatingCard({
    insight,
    periodLabel,
    className,
}: Props) {
    const totalVisits = insight?.total_visits ?? 0;
    const totalAppointments = insight?.total_appointments ?? 0;
    const totalActivity = insight?.total_activity ?? 0;
    const feedbackCount = insight?.feedback_count ?? 0;
    const avgRating = insight?.average_rating;
    const distribution = insight?.distribution ?? {
        1: 0,
        2: 0,
        3: 0,
        4: 0,
        5: 0,
    };

    return (
        <section
            aria-labelledby="staff-rating-title"
            className={cn(
                'neo-subtle flex min-w-0 flex-col rounded-xl border border-border bg-card p-4',
                className,
            )}
        >
            {/* Header */}
            <div className="mb-3 flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <h2
                        id="staff-rating-title"
                        className="flex items-center gap-2 text-sm font-semibold text-foreground"
                    >
                        <span
                            className="neo-subtle flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-border bg-secondary text-primary"
                            aria-hidden="true"
                        >
                            <UserCheck className="h-4 w-4" />
                        </span>
                        <span className="leading-snug break-words">
                            Performa & Rating Saya
                        </span>
                    </h2>
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        Ringkasan aktivitas layanan dan kepuasan pengunjung yang
                        Anda tangani.
                    </p>
                </div>
            </div>

            <div className="flex flex-1 flex-col justify-between space-y-4">
                {/* 2 Sub-Cards: Rating Saya & Aktivitas Saya */}
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    {/* Rating Saya */}
                    <div className="neo-sunken flex flex-col items-center justify-center rounded-xl border border-border bg-secondary/30 p-4 text-center">
                        <p className="text-xs font-semibold text-muted-foreground">
                            Rating Saya
                        </p>
                        <div className="mt-2 flex items-baseline gap-1">
                            <Star className="h-6 w-6 fill-amber-400 text-amber-400" />
                            <span className="text-3xl font-extrabold tracking-tight text-foreground tabular-nums">
                                {avgRating !== null && avgRating !== undefined
                                    ? avgRating.toFixed(1)
                                    : '—'}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                / 5.0
                            </span>
                        </div>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {feedbackCount > 0 ? (
                                <>
                                    Berdasarkan{' '}
                                    <strong className="font-semibold text-foreground tabular-nums">
                                        {feedbackCount}
                                    </strong>{' '}
                                    feedback
                                </>
                            ) : (
                                'Belum ada feedback pada periode ini'
                            )}
                        </p>
                    </div>

                    {/* Aktivitas yang Ditangani */}
                    <div className="neo-sunken flex flex-col justify-between rounded-xl border border-border bg-secondary/30 p-3">
                        <p className="text-xs font-semibold text-muted-foreground">
                            Aktivitas Saya
                        </p>
                        <div className="my-2 grid grid-cols-2 gap-2">
                            <div className="rounded-lg border border-border/70 bg-card p-2 text-center">
                                <div className="flex items-center justify-center gap-1 text-[11px] text-muted-foreground">
                                    <Users className="h-3 w-3 text-primary" />
                                    <span>Kunjungan</span>
                                </div>
                                <p className="mt-1 text-base font-bold text-foreground tabular-nums">
                                    {totalVisits}
                                </p>
                            </div>
                            <div className="rounded-lg border border-border/70 bg-card p-2 text-center">
                                <div className="flex items-center justify-center gap-1 text-[11px] text-muted-foreground">
                                    <CalendarDays className="h-3 w-3 text-amber-500" />
                                    <span>Janji Temu</span>
                                </div>
                                <p className="mt-1 text-base font-bold text-foreground tabular-nums">
                                    {totalAppointments}
                                </p>
                            </div>
                        </div>
                        <p className="text-right text-[11px] font-medium text-muted-foreground">
                            Total:{' '}
                            <strong className="font-semibold text-foreground tabular-nums">
                                {totalActivity}
                            </strong>{' '}
                            layanan ditangani
                        </p>
                    </div>
                </div>

                {/* Rating breakdown if feedback exists */}
                {feedbackCount > 0 && (
                    <div className="space-y-1.5 border-t border-border/40 pt-2.5">
                        <p className="text-[11px] font-semibold text-muted-foreground">
                            Distribusi Penilaian Pengunjung
                        </p>
                        {[5, 4, 3, 2, 1].map((star) => {
                            const count =
                                distribution[
                                    star as keyof typeof distribution
                                ] ?? 0;
                            const pct =
                                feedbackCount > 0
                                    ? (count / feedbackCount) * 100
                                    : 0;

                            return (
                                <div
                                    key={star}
                                    className="flex items-center gap-2 text-xs"
                                >
                                    <span className="flex w-12 shrink-0 items-center gap-1 text-[11px] text-muted-foreground">
                                        <span>{star}</span>
                                        <Star className="h-2.5 w-2.5 fill-amber-400 text-amber-400" />
                                    </span>
                                    <div className="neo-sunken relative h-2 flex-1 overflow-hidden rounded-full border border-border/50 bg-secondary/40">
                                        <div
                                            style={{ width: `${pct}%` }}
                                            className="h-full rounded-full bg-amber-400 transition-all duration-300"
                                        />
                                    </div>
                                    <span className="w-12 shrink-0 text-right text-[10px] text-muted-foreground tabular-nums">
                                        {count}
                                    </span>
                                </div>
                            );
                        })}
                    </div>
                )}

                {periodLabel && (
                    <p className="border-t border-border/40 pt-2 text-[10px] text-muted-foreground/70">
                        Data performa Anda pada periode: {periodLabel}
                    </p>
                )}
            </div>
        </section>
    );
}
