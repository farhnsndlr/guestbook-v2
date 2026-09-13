import { CalendarCheck2, ChevronLeft, ChevronRight } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { Spinner } from '@/components/ui/spinner';
import { cn } from '@/lib/utils';
import type { CalendarEvent, CalendarMonthResponse } from '@/types';

const WEEKDAYS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

const dayKey = (year: number, month: number, day: number): string =>
    `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;

type Props = {
    activeDate: string;
    onDateChange: (date: string) => void;
};

export default function MeetingCalendar({ activeDate, onDateChange }: Props) {
    const initialDate = new Date(`${activeDate}T00:00:00`);
    const [cursor, setCursor] = useState(
        () => new Date(initialDate.getFullYear(), initialDate.getMonth(), 1),
    );
    const [events, setEvents] = useState<CalendarEvent[]>([]);
    const [status, setStatus] = useState<'loading' | 'ready' | 'error'>(
        'loading',
    );

    const year = cursor.getFullYear();
    const month = cursor.getMonth();
    const monthKey = `${year}-${String(month + 1).padStart(2, '0')}`;

    useEffect(() => {
        const controller = new AbortController();

        fetch(`/dashboard/calendar?month=${monthKey}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((response) => {
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                return response.json() as Promise<CalendarMonthResponse>;
            })
            .then((data) => {
                setEvents(data.events);
                setStatus('ready');
            })
            .catch((error: unknown) => {
                if (
                    error instanceof DOMException &&
                    error.name === 'AbortError'
                ) {
                    return;
                }

                setEvents([]);
                setStatus('error');
            });

        return () => controller.abort();
    }, [monthKey]);

    const activeDays = useMemo(
        () => new Set(events.map((event) => event.date)),
        [events],
    );
    const leading = (new Date(year, month, 1).getDay() + 6) % 7;
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const cells = useMemo(
        () => [
            ...Array.from({ length: leading }, () => null),
            ...Array.from({ length: daysInMonth }, (_, index) => ({
                key: dayKey(year, month, index + 1),
                day: index + 1,
            })),
        ],
        [daysInMonth, leading, month, year],
    );
    const now = new Date();
    const todayKey = dayKey(now.getFullYear(), now.getMonth(), now.getDate());

    const goToday = () => {
        setStatus('loading');
        setCursor(new Date(now.getFullYear(), now.getMonth(), 1));
        onDateChange(todayKey);
    };

    return (
        <section className="neo-sunken w-full min-w-0 rounded-xl bg-background p-3 sm:p-4">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                <h2 className="flex min-w-0 items-center gap-2 text-sm font-semibold break-words text-foreground">
                    <span className="flex size-8 shrink-0 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <CalendarCheck2 className="size-4" aria-hidden="true" />
                    </span>
                    <span className="break-words">Jadwal & Aktivitas</span>
                </h2>
                <div className="ml-auto flex shrink-0 items-center gap-1">
                    <button
                        type="button"
                        onClick={() => {
                            setStatus('loading');
                            setCursor(new Date(year, month - 1, 1));
                        }}
                        aria-label="Bulan sebelumnya"
                        className="neo-raised flex size-11 items-center justify-center rounded-xl bg-background hover:text-primary sm:size-9"
                    >
                        <ChevronLeft className="size-4" />
                    </button>
                    <button
                        type="button"
                        onClick={goToday}
                        className="neo-raised min-h-11 rounded-xl bg-background px-3 text-xs font-semibold text-primary sm:min-h-9"
                    >
                        Hari Ini
                    </button>
                    <button
                        type="button"
                        onClick={() => {
                            setStatus('loading');
                            setCursor(new Date(year, month + 1, 1));
                        }}
                        aria-label="Bulan berikutnya"
                        className="neo-raised flex size-11 items-center justify-center rounded-xl bg-background hover:text-primary sm:size-9"
                    >
                        <ChevronRight className="size-4" />
                    </button>
                </div>
            </div>

            <p className="mb-2 text-center text-sm font-bold text-foreground capitalize">
                {cursor.toLocaleDateString('id-ID', {
                    month: 'long',
                    year: 'numeric',
                })}
            </p>

            {status === 'loading' ? (
                <div className="flex min-h-64 items-center justify-center">
                    <Spinner className="size-5 text-primary" />
                </div>
            ) : status === 'error' ? (
                <div className="flex min-h-64 items-center justify-center text-center text-xs text-muted-foreground">
                    Gagal memuat aktivitas kalender.
                </div>
            ) : (
                <div className="grid grid-cols-7 gap-y-1">
                    {WEEKDAYS.map((day) => (
                        <div
                            key={day}
                            className="pb-1 text-center text-[11px] font-medium text-muted-foreground"
                        >
                            {day}
                        </div>
                    ))}
                    {cells.map((cell, index) =>
                        cell ? (
                            <button
                                key={cell.key}
                                type="button"
                                onClick={() => onDateChange(cell.key)}
                                aria-pressed={cell.key === activeDate}
                                aria-label={new Date(
                                    year,
                                    month,
                                    cell.day,
                                ).toLocaleDateString('id-ID', {
                                    day: 'numeric',
                                    month: 'long',
                                    year: 'numeric',
                                })}
                                className={cn(
                                    'relative mx-auto flex size-9 items-center justify-center rounded-xl text-sm tabular-nums min-[360px]:size-10 sm:size-11',
                                    cell.key === activeDate
                                        ? 'neo-raised bg-primary font-bold text-primary-foreground'
                                        : 'text-foreground hover:bg-secondary',
                                    cell.key === todayKey &&
                                        cell.key !== activeDate &&
                                        'font-semibold text-primary',
                                )}
                            >
                                {cell.day}
                                {activeDays.has(cell.key) ? (
                                    <span
                                        aria-hidden="true"
                                        className={cn(
                                            'absolute bottom-1 size-1 rounded-full',
                                            cell.key === activeDate
                                                ? 'bg-primary-foreground'
                                                : 'bg-primary',
                                        )}
                                    />
                                ) : null}
                            </button>
                        ) : (
                            <div key={`empty-${index}`} aria-hidden="true" />
                        ),
                    )}
                </div>
            )}
        </section>
    );
}
