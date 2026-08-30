import { Link } from '@inertiajs/react';
import {
    ArrowRight,
    CalendarCheck2,
    CalendarClock,
    CalendarDays,
    ChevronLeft,
    ChevronRight,
    MessageSquare,
    Users,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import { appointmentStatusConfig } from '@/lib/appointment-status';
import { visitStatusConfig } from '@/lib/visit-status';
import { Spinner } from '@/components/ui/spinner';
import type { CalendarEvent, CalendarMonthResponse } from '@/types';
import { cn } from '@/lib/utils';

const WEEKDAYS = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

const dayKey = (year: number, month: number, day: number): string =>
    `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;

function StatusPill({ event }: { event: CalendarEvent }) {
    const config = event.type === 'appointment'
        ? appointmentStatusConfig(event.status)
        : visitStatusConfig(event.status);

    return (
        <span
            className="inline-flex items-center gap-1.5 rounded-full border border-white/60 bg-secondary px-2.5 py-0.5 text-[11px] font-medium neo-subtle"
        >
            <span className={cn('h-1.5 w-1.5 shrink-0 rounded-full', config.dotColor)} />
            <span className={config.textColor}>{config.label}</span>
        </span>
    );
}

function DayPanel({ dateLabel, events }: { dateLabel: string; events: CalendarEvent[] }) {
    const sorted = useMemo(
        () => [...events].sort((a, b) => a.time.localeCompare(b.time)),
        [events],
    );

    if (events.length === 0) {
        return (
            <div className="flex h-full min-h-[112px] flex-col items-center justify-center rounded-2xl bg-secondary/50 p-3 text-center neo-subtle sm:min-h-[120px]">
                <span
                    className="mb-2 flex h-9 w-9 items-center justify-center rounded-full border border-white/50 bg-card text-primary/60 neo-raised"
                    aria-hidden="true"
                >
                    <CalendarDays className="h-5 w-5" />
                </span>
                <p className="text-xs font-medium text-muted-foreground">
                    Tidak ada pertemuan pada tanggal ini.
                </p>
            </div>
        );
    }

    return (
        <div className="flex min-h-0 flex-col">
            <div className="mb-2 flex items-center justify-between gap-2">
                <p className="text-sm font-semibold text-foreground">{dateLabel}</p>
                <span className="inline-flex items-center rounded-full border border-white/60 bg-secondary px-2 py-0.5 text-[11px] font-medium text-muted-foreground neo-subtle">
                    {events.length} pertemuan
                </span>
            </div>
            <ul className="max-h-60 space-y-2 overflow-y-auto pr-1">
                {sorted.map((event) => {
                    const isAppointment = event.type === 'appointment';
                    const TypeIcon = isAppointment ? CalendarClock : Users;

                    return (
                        <li
                            key={`${event.type}-${event.id}`}
                            className="rounded-2xl border border-white/60 bg-card p-3 neo-subtle transition-all duration-150 hover:bg-white/40"
                        >
                            <div className="flex items-start justify-between gap-2">
                                <div className="flex items-center gap-1.5 text-xs font-semibold text-primary">
                                    <TypeIcon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                                    <span className="tabular-nums font-bold">{event.time}</span>
                                    <span className="text-muted-foreground/40">•</span>
                                    <span className="font-medium text-foreground">
                                        {isAppointment ? 'Janji Temu' : 'Kunjungan'}
                                    </span>
                                </div>
                                <StatusPill event={event} />
                            </div>

                            <div className="mt-2 min-w-0">
                                <p className="truncate text-sm font-semibold text-foreground">
                                    {event.title ?? '-'}
                                </p>
                                <p className="mt-0.5 truncate text-xs text-muted-foreground">
                                    {event.service ?? '-'}
                                </p>
                            </div>

                            <div className="mt-2 flex items-center justify-end">
                                <Link
                                    href={event.url}
                                    className="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-semibold text-primary transition-all duration-150 hover:bg-primary/10 active:bg-primary/15"
                                    aria-label={`Lihat detail ${event.title ?? 'pertemuan'}`}
                                >
                                    Detail
                                    <ArrowRight className="h-3.5 w-3.5" />
                                </Link>
                            </div>
                        </li>
                    );
                })}
            </ul>
        </div>
    );
}

/**
 * Staff-dashboard meeting calendar. Fetches one month of events from
 * /dashboard/calendar on mount and on month navigation; the backend scopes the
 * data to the authenticated staff. Pure client fetch — navigating the calendar
 * never re-renders the page and never touches notification state, so opening
 * it cannot mark notifications read.
 *
 * Soft neo/glass styling: transparent date buttons separated by whitespace, a
 * tinted (not solid) selected state, accent event dots, and raised meeting
 * cards. Layout is compact and responsive: the calendar and reserved feedback
 * area share a desktop row and stack on smaller screens, while selected-day
 * detail remains within the calendar card. Calendar behavior is unchanged.
 */
export default function MeetingCalendar() {
    const [cursor, setCursor] = useState(() => {
        const now = new Date();
        return new Date(now.getFullYear(), now.getMonth(), 1);
    });
    const [selectedDate, setSelectedDate] = useState(() => dayKey(
        new Date().getFullYear(),
        new Date().getMonth(),
        new Date().getDate(),
    ));
    const [events, setEvents] = useState<CalendarEvent[]>([]);
    const [status, setStatus] = useState<'loading' | 'ready' | 'error'>('loading');
    const [errorMessage, setErrorMessage] = useState('');

    const year = cursor.getFullYear();
    const month = cursor.getMonth();
    const monthKey = `${year}-${String(month + 1).padStart(2, '0')}`;

    useEffect(() => {
        const controller = new AbortController();
        setStatus('loading');
        setErrorMessage('');

        fetch(`/dashboard/calendar?month=${monthKey}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        })
            .then((res) => {
                if (! res.ok) {
                    throw new Error(`HTTP ${res.status}`);
                }
                return res.json() as Promise<CalendarMonthResponse>;
            })
            .then((data) => {
                setEvents(data.events);
                setStatus('ready');
            })
            .catch((error: unknown) => {
                if (error instanceof DOMException && error.name === 'AbortError') {
                    return;
                }
                setEvents([]);
                setStatus('error');
                setErrorMessage('Gagal memuat jadwal. Coba lagi nanti.');
            });

        return () => controller.abort();
    }, [monthKey]);

    const eventsByDay = useMemo(() => {
        const map = new Map<string, CalendarEvent[]>();
        for (const event of events) {
            const list = map.get(event.date);
            if (list) {
                list.push(event);
            } else {
                map.set(event.date, [event]);
            }
        }
        return map;
    }, [events]);

    const leading = (new Date(year, month, 1).getDay() + 6) % 7; // Monday-first
    const daysInMonth = new Date(year, month + 1, 0).getDate();
    const todayKey = dayKey(new Date().getFullYear(), new Date().getMonth(), new Date().getDate());

    const cells = useMemo(() => {
        const out: ({ key: string; day: number } | null)[] = [];
        for (let i = 0; i < leading; i++) out.push(null);
        for (let d = 1; d <= daysInMonth; d++) out.push({ key: dayKey(year, month, d), day: d });
        return out;
    }, [leading, daysInMonth, year, month]);

    const goToMonth = (offset: number) => setCursor(new Date(year, month + offset, 1));

    const goToday = () => {
        const now = new Date();
        setCursor(new Date(now.getFullYear(), now.getMonth(), 1));
        setSelectedDate(dayKey(now.getFullYear(), now.getMonth(), now.getDate()));
    };

    const monthLabel = cursor.toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });

    const selectedDateLabel = (() => {
        const [y, m, d] = selectedDate.split('-').map(Number);
        return new Date(y, m - 1, d).toLocaleDateString('id-ID', {
            weekday: 'long',
            day: 'numeric',
            month: 'long',
            year: 'numeric',
        });
    })();

    return (
        <div className="grid min-w-0 grid-cols-1 gap-4 lg:grid-cols-2">
        <section className="min-w-0 rounded-2xl border border-white/60 bg-card p-3 neo-raised sm:p-4 lg:p-3 xl:p-4">
            <div className="mb-3 flex items-center justify-between gap-2">
                <h2 className="flex items-center gap-2 text-sm font-semibold text-foreground sm:gap-2.5">
                    <span
                        className="flex h-8 w-8 items-center justify-center rounded-xl border border-white/60 bg-secondary text-primary neo-subtle shrink-0"
                        aria-hidden="true"
                    >
                        <CalendarCheck2 className="h-4 w-4" />
                    </span>
                    <span className="truncate">Jadwal Pertemuan</span>
                </h2>
                <div className="flex items-center gap-1 sm:gap-1.5">
                    <button
                        type="button"
                        onClick={() => goToMonth(-1)}
                        aria-label="Bulan sebelumnya"
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-foreground transition-all duration-150 hover:bg-secondary hover:text-primary hover:neo-subtle active:neo-recessed"
                    >
                        <ChevronLeft className="h-4 w-4" />
                    </button>
                    <button
                        type="button"
                        onClick={goToday}
                        aria-label="Hari ini"
                        className="inline-flex h-8 shrink-0 items-center justify-center rounded-xl border border-white/60 bg-secondary px-2.5 sm:px-3 text-xs font-semibold text-primary neo-subtle transition-all duration-150 hover:bg-[#e0e8ee] hover:text-[#0568a5] active:neo-recessed"
                    >
                        Hari Ini
                    </button>
                    <button
                        type="button"
                        onClick={() => goToMonth(1)}
                        aria-label="Bulan berikutnya"
                        className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl text-foreground transition-all duration-150 hover:bg-secondary hover:text-primary hover:neo-subtle active:neo-recessed"
                    >
                        <ChevronRight className="h-4 w-4" />
                    </button>
                </div>
            </div>

            <div className="mb-2 text-center text-sm font-bold tracking-tight text-foreground">
                {monthLabel}
            </div>

            {status === 'loading' ? (
                <div className="flex min-h-[200px] items-center justify-center rounded-2xl bg-secondary/50 py-6 neo-subtle sm:min-h-[220px]">
                    <Spinner className="h-5 w-5 text-primary" />
                </div>
            ) : status === 'error' ? (
                <div className="flex min-h-[200px] flex-col items-center justify-center gap-2.5 rounded-2xl bg-secondary/50 p-4 text-center neo-subtle sm:min-h-[220px]">
                    <p className="text-xs font-medium text-muted-foreground">{errorMessage}</p>
                    <button
                        type="button"
                        onClick={() => setCursor((prev) => new Date(prev.getFullYear(), prev.getMonth(), 1))}
                        className="inline-flex h-8 items-center justify-center rounded-xl border border-white/60 bg-secondary px-3.5 text-xs font-semibold text-primary neo-subtle transition-[color,background-color,box-shadow] duration-150 hover:bg-[#e0e8ee] active:neo-recessed"
                    >
                        Muat Ulang
                    </button>
                </div>
            ) : (
                <div className="space-y-3">
                    {/* Calendar grid — date buttons on a shared canvas, whitespace as separator */}
                    <div>
                        <div className="grid grid-cols-7 gap-y-0.5">
                            {WEEKDAYS.map((day) => (
                                <div
                                    key={day}
                                    className="pb-1.5 text-center text-[11px] font-medium tracking-wider text-muted-foreground/70"
                                >
                                    {day}
                                </div>
                            ))}

                            {cells.map((cell, index) => {
                                if (! cell) {
                                    return <div key={`empty-${index}`} aria-hidden="true" />;
                                }
                                const count = eventsByDay.get(cell.key)?.length ?? 0;
                                const isToday = cell.key === todayKey;
                                const isSelected = cell.key === selectedDate;
                                const ariaDate = new Date(year, month, cell.day).toLocaleDateString('id-ID', {
                                    day: 'numeric',
                                    month: 'long',
                                    year: 'numeric',
                                });

                                return (
                                    <button
                                        key={cell.key}
                                        type="button"
                                        onClick={() => setSelectedDate(cell.key)}
                                        aria-pressed={isSelected}
                                        aria-label={`${ariaDate}${count ? `, ${count} pertemuan` : ', tidak ada pertemuan'}`}
                                        className={cn(
                                            'relative mx-auto flex h-8 w-8 min-[380px]:h-9 min-[380px]:w-9 sm:h-10 sm:w-10 lg:h-8 lg:w-8 xl:h-9 xl:w-9 2xl:h-10 2xl:w-10 flex-col items-center justify-center rounded-xl text-xs min-[380px]:text-sm tabular-nums transition-[color,background-color,box-shadow] duration-150 ease-out',
                                            isSelected
                                                ? 'bg-primary/12 font-bold text-primary shadow-[inset_2px_2px_5px_#c5d2dd,inset_-2px_-2px_5px_#ffffff]'
                                                : 'text-foreground hover:bg-secondary/70 hover:shadow-[inset_2px_2px_4px_#c9d3dd,inset_-2px_-2px_4px_#ffffff] active:bg-[#e0e8ee]',
                                            isToday && ! isSelected && 'bg-primary/[0.06] font-semibold text-primary',
                                        )}
                                    >
                                        <span className="leading-none">{cell.day}</span>
                                        {count > 0 && (
                                            <span
                                                aria-hidden="true"
                                                className={cn(
                                                    'mt-0.5 flex h-[5px] items-center gap-0.5',
                                                    isSelected ? 'text-primary' : 'text-primary/80',
                                                )}
                                            >
                                                {count > 1 ? (
                                                    <>
                                                        <span className="block h-[4px] w-[4px] rounded-full bg-current" />
                                                        <span className="block h-[4px] w-[4px] rounded-full bg-current" />
                                                    </>
                                                ) : (
                                                    <span className="block h-[4.5px] w-[4.5px] rounded-full bg-current" />
                                                )}
                                            </span>
                                        )}
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    {/* Selected-day detail */}
                    <div className="min-w-0 border-t border-white/60 pt-3">
                        <DayPanel dateLabel={selectedDateLabel} events={eventsByDay.get(selectedDate) ?? []} />
                    </div>
                </div>
            )}
        </section>

        <section
            aria-labelledby="feedback-visualization-title"
            className="flex min-w-0 flex-col rounded-2xl border border-white/60 bg-card p-3 neo-raised sm:p-4"
        >
            <h2
                id="feedback-visualization-title"
                className="mb-3 flex items-center gap-2 text-sm font-semibold text-foreground sm:gap-2.5"
            >
                <span
                    className="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-white/60 bg-secondary text-primary neo-subtle"
                    aria-hidden="true"
                >
                    <MessageSquare className="h-4 w-4" />
                </span>
                <span>Feedback Terbanyak per Tim Kerja</span>
            </h2>

            <div className="flex min-h-[180px] flex-1 flex-col items-center justify-center rounded-2xl bg-secondary/50 p-4 text-center neo-subtle">
                <span
                    className="mb-2 flex h-9 w-9 items-center justify-center rounded-full border border-white/50 bg-card text-primary/60 neo-raised"
                    aria-hidden="true"
                >
                    <MessageSquare className="h-4 w-4" />
                </span>
                <p className="max-w-xs text-xs font-medium leading-relaxed text-muted-foreground">
                    Area visualisasi feedback akan tersedia di sini.
                </p>
            </div>
        </section>
        </div>
    );

}
