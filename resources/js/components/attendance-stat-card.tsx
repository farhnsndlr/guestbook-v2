import { Check, Circle, UsersRound, X } from 'lucide-react';
import type { ComponentType } from 'react';

type AttendanceTone = 'blue' | 'green' | 'red' | 'amber';

const ICONS: Record<AttendanceTone, ComponentType<{ className?: string }>> = {
    blue: UsersRound,
    green: Check,
    red: X,
    amber: Circle,
};

const COLORS: Record<AttendanceTone, string> = {
    blue: 'text-blue-700 dark:text-blue-300',
    green: 'text-emerald-700 dark:text-emerald-300',
    red: 'text-rose-700 dark:text-rose-300',
    amber: 'text-amber-700 dark:text-amber-300',
};

export function AttendanceStatCard({
    value,
    label,
    tone,
}: {
    value: number;
    label: string;
    tone: AttendanceTone;
}) {
    const Icon = ICONS[tone];
    const color = COLORS[tone];

    return (
        <article className="neo-sunken flex min-h-20 items-center gap-3 rounded-xl bg-background px-4 py-3">
            <span
                className={`flex size-9 shrink-0 items-center justify-center ${color}`}
            >
                <Icon className="size-4" aria-hidden="true" />
            </span>
            <div>
                <strong className="block text-2xl leading-none font-bold text-foreground tabular-nums">
                    {value}
                </strong>
                <span className="mt-1 block text-[13px] font-medium text-foreground/75">
                    {label}
                </span>
            </div>
        </article>
    );
}
