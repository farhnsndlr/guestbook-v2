import { Award, Layers } from 'lucide-react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { cn } from '@/lib/utils';
import type { PopularServiceItem } from '@/types/analytics';

type Props = {
    data: PopularServiceItem[] | null | undefined;
    periodLabel?: string;
    compact?: boolean;
    className?: string;
};

export default function PopularServicesChart({
    data,
    periodLabel,
    compact = false,
    className,
}: Props) {
    const items = data ?? [];
    const maxActivity = Math.max(...items.map((i) => i.total_activity), 1);
    const totalAllActivities = items.reduce(
        (acc, curr) => acc + curr.total_activity,
        0,
    );

    return (
        <section
            aria-labelledby="popular-services-title"
            className={cn(
                'neo-subtle flex min-w-0 flex-col rounded-xl border border-border bg-card p-4',
                className,
            )}
        >
            {/* Header */}
            <div className="mb-3 flex items-start justify-between gap-2">
                <div className="min-w-0">
                    <h2
                        id="popular-services-title"
                        className="flex items-center gap-2 text-sm font-semibold text-foreground"
                    >
                        <span
                            className="neo-subtle flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-border bg-secondary text-primary"
                            aria-hidden="true"
                        >
                            <Award className="h-4 w-4" />
                        </span>
                        <span className="leading-snug break-words">
                            Layanan Terpopuler
                        </span>
                    </h2>
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        5 layanan teratas berdasarkan total aktivitas
                        pengunjung.
                    </p>
                </div>
            </div>

            {items.length === 0 ? (
                <div className="neo-sunken flex min-h-36 flex-1 flex-col items-center justify-center rounded-xl border border-border bg-card py-6 text-center">
                    <Layers
                        className="mb-2 h-7 w-7 text-muted-foreground/40"
                        aria-hidden="true"
                    />
                    <p className="text-xs font-semibold text-foreground">
                        Belum ada data untuk periode ini
                    </p>
                    <p className="mt-1 max-w-xs text-xs text-muted-foreground">
                        Tidak ada aktivitas kunjungan langsung maupun janji temu
                        pada periode waktu yang dipilih.
                    </p>
                </div>
            ) : (
                <div className="flex flex-1 flex-col justify-between space-y-3">
                    <div className="space-y-2.5">
                        {items.map((item, index) => {
                            const directPercent =
                                (item.direct_visits / maxActivity) * 100;
                            const apptPercent =
                                (item.appointments / maxActivity) * 100;

                            return (
                                <div
                                    key={item.service_id}
                                    className="min-w-0 space-y-1"
                                >
                                    <div className="flex items-baseline justify-between gap-2 text-xs">
                                        <div className="flex min-w-0 items-center gap-1.5">
                                            <span className="flex h-4 w-4 shrink-0 items-center justify-center rounded-full bg-secondary/80 text-[10px] font-bold text-muted-foreground tabular-nums">
                                                {index + 1}
                                            </span>
                                            <span
                                                className="line-clamp-2 font-semibold break-words text-foreground hover:text-primary"
                                                title={item.service_name}
                                            >
                                                {item.service_name}
                                            </span>
                                            {item.service_code &&
                                                item.service_code !== '-' && (
                                                    <span className="py-0.2 hidden rounded bg-muted px-1.5 text-[10px] font-medium text-muted-foreground sm:inline">
                                                        {item.service_code}
                                                    </span>
                                                )}
                                        </div>
                                        <span className="shrink-0 font-bold text-foreground tabular-nums">
                                            {item.total_activity}{' '}
                                            <span className="text-[11px] font-normal text-muted-foreground">
                                                aktivitas
                                            </span>
                                        </span>
                                    </div>

                                    {/* Stacked Horizontal Bar */}
                                    <Tooltip>
                                        <TooltipTrigger asChild>
                                            <div
                                                tabIndex={0}
                                                role="progressbar"
                                                aria-label={`${item.service_name}: ${item.total_activity} aktivitas (${item.direct_visits} kunjungan langsung, ${item.appointments} janji temu)`}
                                                aria-valuenow={
                                                    item.total_activity
                                                }
                                                aria-valuemin={0}
                                                aria-valuemax={maxActivity}
                                                className="group neo-sunken relative flex h-5 w-full cursor-pointer overflow-hidden rounded-md border border-border bg-secondary/30"
                                            >
                                                {item.direct_visits > 0 && (
                                                    <div
                                                        style={{
                                                            width: `${Math.max(directPercent, 2)}%`,
                                                        }}
                                                        className="h-full bg-primary transition-all duration-300 group-hover:opacity-90"
                                                    />
                                                )}
                                                {item.appointments > 0 && (
                                                    <div
                                                        style={{
                                                            width: `${Math.max(apptPercent, 2)}%`,
                                                        }}
                                                        className="h-full bg-amber-500 transition-all duration-300 group-hover:opacity-90"
                                                    />
                                                )}
                                            </div>
                                        </TooltipTrigger>
                                        <TooltipContent
                                            side="top"
                                            className="text-xs"
                                        >
                                            <p className="font-semibold">
                                                {item.service_name}
                                            </p>
                                            <div className="mt-1 space-y-0.5 text-[11px]">
                                                <p className="flex justify-between gap-3 text-muted-foreground">
                                                    <span>
                                                        Kunjungan Langsung:
                                                    </span>
                                                    <strong className="text-foreground">
                                                        {item.direct_visits}
                                                    </strong>
                                                </p>
                                                <p className="flex justify-between gap-3 text-muted-foreground">
                                                    <span>Janji Temu:</span>
                                                    <strong className="text-foreground">
                                                        {item.appointments}
                                                    </strong>
                                                </p>
                                                <p className="flex justify-between gap-3 border-t border-border/50 pt-0.5 font-semibold text-foreground">
                                                    <span>Total:</span>
                                                    <span>
                                                        {item.total_activity}
                                                    </span>
                                                </p>
                                            </div>
                                        </TooltipContent>
                                    </Tooltip>

                                    {/* Numbers summary */}
                                    {!compact && (
                                        <div className="flex items-center gap-3 text-[10px] text-muted-foreground">
                                            <span className="flex items-center gap-1">
                                                <span className="h-1.5 w-1.5 rounded-full bg-primary" />
                                                <span>
                                                    Kunjungan:{' '}
                                                    {item.direct_visits}
                                                </span>
                                            </span>
                                            <span className="flex items-center gap-1">
                                                <span className="h-1.5 w-1.5 rounded-full bg-amber-500" />
                                                <span>
                                                    Janji Temu:{' '}
                                                    {item.appointments}
                                                </span>
                                            </span>
                                        </div>
                                    )}
                                </div>
                            );
                        })}
                    </div>

                    {/* Legend & Footer */}
                    <div className="mt-2 border-t border-border/40 pt-2.5">
                        <div className="flex flex-wrap items-center justify-between gap-2 text-[11px] text-muted-foreground">
                            <div className="flex items-center gap-3">
                                <span className="flex items-center gap-1.5">
                                    <span className="h-2.5 w-2.5 rounded-xs bg-primary" />
                                    <span>Kunjungan Langsung</span>
                                </span>
                                <span className="flex items-center gap-1.5">
                                    <span className="h-2.5 w-2.5 rounded-xs bg-amber-500" />
                                    <span>Janji Temu</span>
                                </span>
                            </div>
                            <span className="tabular-nums">
                                Total: <strong>{totalAllActivities}</strong>{' '}
                                aktivitas
                            </span>
                        </div>
                        {periodLabel && (
                            <p className="mt-1 text-[10px] text-muted-foreground/70">
                                Data berdasarkan periode: {periodLabel}
                            </p>
                        )}
                    </div>
                </div>
            )}
        </section>
    );
}
