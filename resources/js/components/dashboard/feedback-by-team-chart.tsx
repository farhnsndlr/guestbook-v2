import { AlertCircle, MessageSquare } from 'lucide-react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { FeedbackByTeam } from '@/types';

type Props = {
    data: FeedbackByTeam[] | null;
};

export default function FeedbackByTeamChart({ data }: Props) {
    const chartData = data?.slice(0, 5) ?? [];
    const maxCount =
        chartData.length > 0
            ? Math.max(...chartData.map((item) => item.count))
            : 0;
    const tickInterval = Math.max(Math.ceil(maxCount / 4), 1);
    const axisMaximum = tickInterval * 4;
    const yAxisTicks = Array.from(
        { length: 5 },
        (_, index) => axisMaximum - index * tickInterval,
    );

    return (
        <section
            aria-labelledby="feedback-by-team-title"
            className="neo-raised flex min-w-0 flex-col rounded-2xl border border-white/60 bg-card p-3 sm:p-4 lg:p-3 xl:p-4"
        >
            <div className="mb-3 min-w-0">
                <h2
                    id="feedback-by-team-title"
                    className="flex items-center gap-2 text-sm font-semibold text-foreground sm:gap-2.5"
                >
                    <span
                        className="neo-subtle flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-white/60 bg-secondary text-primary"
                        aria-hidden="true"
                    >
                        <MessageSquare className="h-4 w-4" />
                    </span>
                    <span className="truncate">Feedback Terbanyak</span>
                </h2>
                <p className="mt-1 pl-10 text-[11px] leading-relaxed text-muted-foreground sm:pl-[42px]">
                    Tim kerja dengan jumlah feedback terbanyak
                </p>
            </div>

            {data === null ? (
                <div className="neo-subtle flex min-h-[260px] flex-1 flex-col items-center justify-center rounded-2xl bg-secondary/50 p-4 text-center">
                    <span
                        className="neo-raised mb-2 flex h-9 w-9 items-center justify-center rounded-full border border-white/50 bg-card text-destructive/70"
                        aria-hidden="true"
                    >
                        <AlertCircle className="h-4 w-4" />
                    </span>
                    <p className="text-xs font-medium text-muted-foreground">
                        Data feedback tidak dapat dimuat.
                    </p>
                </div>
            ) : chartData.length === 0 ? (
                <div className="neo-subtle flex min-h-[260px] flex-1 flex-col items-center justify-center rounded-2xl bg-secondary/50 p-4 text-center">
                    <span
                        className="neo-raised mb-2 flex h-9 w-9 items-center justify-center rounded-full border border-white/50 bg-card text-primary/60"
                        aria-hidden="true"
                    >
                        <MessageSquare className="h-4 w-4" />
                    </span>
                    <p className="text-xs font-medium text-muted-foreground">
                        Belum ada feedback
                    </p>
                </div>
            ) : (
                <div className="neo-subtle min-h-[260px] flex-1 rounded-2xl bg-secondary/50 px-2.5 pt-4 pb-3 sm:min-h-[290px] sm:px-4 sm:pt-5">
                    <div className="flex min-w-0">
                        <div className="flex h-44 shrink-0 items-center sm:h-52">
                            <span className="-rotate-180 text-[9px] font-medium tracking-wide text-muted-foreground [writing-mode:vertical-rl] sm:text-[10px]">
                                Jumlah feedback
                            </span>
                        </div>

                        <div className="ml-1 flex min-w-0 flex-1 sm:ml-2">
                            <div
                                className="flex h-44 w-6 shrink-0 flex-col justify-between pr-1 text-right text-[9px] leading-none text-muted-foreground tabular-nums sm:h-52 sm:w-7 sm:text-[10px]"
                                aria-hidden="true"
                            >
                                {yAxisTicks.map((tick) => (
                                    <span key={tick}>{tick}</span>
                                ))}
                            </div>

                            <div className="min-w-0 flex-1">
                                <div className="relative h-44 border-b border-foreground/20 sm:h-52">
                                    <div
                                        className="pointer-events-none absolute inset-0 flex flex-col justify-between"
                                        aria-hidden="true"
                                    >
                                        {yAxisTicks.map((tick) => (
                                            <span
                                                key={tick}
                                                className="block border-t border-foreground/[0.07] first:border-foreground/10"
                                            />
                                        ))}
                                    </div>

                                    <ol
                                        className="absolute inset-0 grid items-end gap-1.5 px-1 sm:gap-2 sm:px-2"
                                        style={{
                                            gridTemplateColumns: `repeat(${chartData.length}, minmax(0, 1fr))`,
                                        }}
                                        aria-label="Peringkat lima tim kerja berdasarkan jumlah feedback"
                                    >
                                        {chartData.map((item) => {
                                            const percentage = Math.max(
                                                (item.count / axisMaximum) *
                                                    100,
                                                5,
                                            );

                                            return (
                                                <li
                                                    key={item.team}
                                                    className="flex h-full min-w-0 items-end justify-center"
                                                >
                                                    <Tooltip>
                                                        <TooltipTrigger asChild>
                                                            <div
                                                                className="group relative w-full max-w-10 cursor-default rounded-t-md bg-primary shadow-sm transition-[filter,transform,box-shadow] duration-200 ease-out hover:scale-x-[1.04] hover:shadow-md hover:brightness-105 focus-visible:scale-x-[1.04] focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:ring-offset-secondary focus-visible:outline-none motion-reduce:transition-none sm:max-w-12"
                                                                style={{
                                                                    height: `${percentage}%`,
                                                                }}
                                                                role="progressbar"
                                                                tabIndex={0}
                                                                aria-label={`${item.team}: ${item.count} feedback`}
                                                                aria-valuemin={
                                                                    0
                                                                }
                                                                aria-valuemax={
                                                                    axisMaximum
                                                                }
                                                                aria-valuenow={
                                                                    item.count
                                                                }
                                                            >
                                                                <span className="absolute -top-5 left-1/2 -translate-x-1/2 text-[10px] font-bold text-primary tabular-nums sm:text-xs">
                                                                    {item.count}
                                                                </span>
                                                            </div>
                                                        </TooltipTrigger>
                                                        <TooltipContent side="top">
                                                            <p className="font-medium">
                                                                {item.team}
                                                            </p>
                                                            <p>
                                                                {item.count}{' '}
                                                                feedback
                                                            </p>
                                                        </TooltipContent>
                                                    </Tooltip>
                                                </li>
                                            );
                                        })}
                                    </ol>
                                </div>

                                <ol
                                    className="mt-2 grid gap-1.5 px-1 sm:gap-2 sm:px-2"
                                    style={{
                                        gridTemplateColumns: `repeat(${chartData.length}, minmax(0, 1fr))`,
                                    }}
                                    aria-label="Nama tim kerja pada sumbu X"
                                >
                                    {chartData.map((item) => (
                                        <li
                                            key={item.team}
                                            className="line-clamp-2 min-w-0 text-center text-[9px] leading-tight font-medium break-words text-foreground/80 sm:text-[10px]"
                                            title={item.team}
                                        >
                                            {item.team}
                                        </li>
                                    ))}
                                </ol>

                                <p className="mt-2 text-center text-[9px] font-medium tracking-wide text-muted-foreground sm:text-[10px]">
                                    Tim kerja
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            )}
        </section>
    );
}
