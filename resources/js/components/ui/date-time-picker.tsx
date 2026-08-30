import React, { useEffect, useMemo, useRef, useState } from 'react';
import { Calendar as CalendarIcon, ChevronLeft, ChevronRight, Clock, X } from 'lucide-react';
import { cn } from '@/lib/utils';

const MONTH_NAMES = [
    'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
    'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember',
];

const WEEKDAY_NAMES = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

// Presets for official meeting hours
const TIME_SLOTS = [
    { label: 'Pagi', slots: ['08:00', '08:30', '09:00', '09:30', '10:00', '10:30', '11:00', '11:30'] },
    { label: 'Siang & Sore', slots: ['13:00', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00'] },
];

const HOURS = Array.from({ length: 11 }, (_, i) => String(i + 8).padStart(2, '0')); // 08:00 - 18:00
const MINUTES = ['00', '15', '30', '45'];

function formatDateIndo(dateStr: string): string {
    if (!dateStr) return '';
    const [yearStr, monthStr, dayStr] = dateStr.split('-');
    const year = parseInt(yearStr, 10);
    const month = parseInt(monthStr, 10) - 1;
    const day = parseInt(dayStr, 10);

    if (isNaN(year) || isNaN(month) || isNaN(day)) return dateStr;

    const date = new Date(year, month, day);
    const dayName = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][date.getDay()];
    return `${dayName}, ${day} ${MONTH_NAMES[month]} ${year}`;
}

export interface DatePickerProps {
    id?: string;
    value?: string; // YYYY-MM-DD
    onChange: (date: string) => void;
    minDate?: Date | null;
    allowedDays?: number[]; // default [1, 2, 3, 4] (Senin-Kamis)
    disabled?: boolean;
    error?: string;
    label?: string;
    required?: boolean;
    placeholder?: string;
    className?: string;
    inputClassName?: string;
}

export function DatePicker({
    id = 'date-picker',
    value = '',
    onChange,
    minDate = new Date(),
    allowedDays = [1, 2, 3, 4], // Monday (1) to Thursday (4)
    disabled = false,
    error,
    label = 'Tanggal Pertemuan',
    required = true,
    placeholder = 'Pilih tanggal...',
    className,
    inputClassName,
}: DatePickerProps) {
    const [isOpen, setIsOpen] = useState(false);
    const containerRef = useRef<HTMLDivElement>(null);

    // Initial calendar month view based on selected value or current date
    const initialDate = useMemo(() => {
        if (value) {
            const [y, m, d] = value.split('-').map(Number);
            if (!isNaN(y) && !isNaN(m) && !isNaN(d)) {
                return new Date(y, m - 1, d);
            }
        }
        return new Date();
    }, [value]);

    const [viewYear, setViewYear] = useState(initialDate.getFullYear());
    const [viewMonth, setViewMonth] = useState(initialDate.getMonth());

    // Sync view with selected date if it changes externally
    useEffect(() => {
        if (value) {
            const [y, m] = value.split('-').map(Number);
            if (!isNaN(y) && !isNaN(m)) {
                setViewYear(y);
                setViewMonth(m - 1);
            }
        }
    }, [value]);

    // Close dropdown on outside click or Escape
    useEffect(() => {
        if (!isOpen) return;

        const handleClickOutside = (e: MouseEvent | TouchEvent) => {
            if (containerRef.current && !containerRef.current.contains(e.target as Node)) {
                setIsOpen(false);
            }
        };

        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                setIsOpen(false);
            }
        };

        document.addEventListener('mousedown', handleClickOutside);
        document.addEventListener('touchstart', handleClickOutside);
        document.addEventListener('keydown', handleKeyDown);

        return () => {
            document.removeEventListener('mousedown', handleClickOutside);
            document.removeEventListener('touchstart', handleClickOutside);
            document.removeEventListener('keydown', handleKeyDown);
        };
    }, [isOpen]);

    const handlePrevMonth = (e: React.MouseEvent) => {
        e.stopPropagation();
        if (viewMonth === 0) {
            setViewMonth(11);
            setViewYear((prev) => prev - 1);
        } else {
            setViewMonth((prev) => prev - 1);
        }
    };

    const handleNextMonth = (e: React.MouseEvent) => {
        e.stopPropagation();
        if (viewMonth === 11) {
            setViewMonth(0);
            setViewYear((prev) => prev + 1);
        } else {
            setViewMonth((prev) => prev + 1);
        }
    };

    // Calendar matrix calculation
    const calendarDays = useMemo(() => {
        const firstDayOfMonth = new Date(viewYear, viewMonth, 1).getDay(); // 0 = Sunday
        const daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();

        const today = new Date();
        today.setHours(0, 0, 0, 0);

        const minDateTime = minDate ? new Date(minDate) : null;
        if (minDateTime) {
            minDateTime.setHours(0, 0, 0, 0);
        }

        const days = [];

        // Empty padding cells before first day
        for (let i = 0; i < firstDayOfMonth; i++) {
            days.push(null);
        }

        // Days of month
        for (let d = 1; d <= daysInMonth; d++) {
            const dateObj = new Date(viewYear, viewMonth, d);
            dateObj.setHours(0, 0, 0, 0);

            const isPast = minDateTime ? dateObj < minDateTime : false;
            const dayOfWeek = dateObj.getDay();
            const isDayAllowed = allowedDays ? allowedDays.includes(dayOfWeek) : true;
            const isDisabled = isPast || !isDayAllowed;
            const isToday = dateObj.getTime() === today.getTime();
            const dateStr = `${viewYear}-${String(viewMonth + 1).padStart(2, '0')}-${String(d).padStart(2, '0')}`;
            const isSelected = value === dateStr;

            days.push({
                dayNumber: d,
                dateStr,
                isPast,
                isDayAllowed,
                isDisabled,
                isToday,
                isSelected,
            });
        }

        return days;
    }, [viewYear, viewMonth, minDate, allowedDays, value]);

    const isTodayAllowed = useMemo(() => {
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        const minDateTime = minDate ? new Date(minDate) : null;
        if (minDateTime) minDateTime.setHours(0, 0, 0, 0);
        const isPast = minDateTime ? today < minDateTime : false;
        return !isPast && (allowedDays ? allowedDays.includes(today.getDay()) : true);
    }, [minDate, allowedDays]);

    const isTomorrowAllowed = useMemo(() => {
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        tomorrow.setHours(0, 0, 0, 0);
        const minDateTime = minDate ? new Date(minDate) : null;
        if (minDateTime) minDateTime.setHours(0, 0, 0, 0);
        const isPast = minDateTime ? tomorrow < minDateTime : false;
        return !isPast && (allowedDays ? allowedDays.includes(tomorrow.getDay()) : true);
    }, [minDate, allowedDays]);

    const handleSelectDate = (dateStr: string) => {
        onChange(dateStr);
        setIsOpen(false);
    };

    const handleQuickSelectToday = (e: React.MouseEvent) => {
        e.stopPropagation();
        if (!isTodayAllowed) return;
        const today = new Date();
        const str = `${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`;
        handleSelectDate(str);
    };

    const handleQuickSelectTomorrow = (e: React.MouseEvent) => {
        e.stopPropagation();
        if (!isTomorrowAllowed) return;
        const tomorrow = new Date();
        tomorrow.setDate(tomorrow.getDate() + 1);
        const str = `${tomorrow.getFullYear()}-${String(tomorrow.getMonth() + 1).padStart(2, '0')}-${String(tomorrow.getDate()).padStart(2, '0')}`;
        handleSelectDate(str);
    };

    return (
        <div ref={containerRef} className={cn('relative flex flex-col gap-1.5', className)}>
            {label && (
                <label htmlFor={id} className="pl-1 text-xs font-semibold text-muted-foreground/70">
                    {label} {required && <span className="text-destructive">*</span>}
                </label>
            )}

            {/* Trigger Button */}
            <button
                type="button"
                id={id}
                disabled={disabled}
                onClick={() => setIsOpen((prev) => !prev)}
                aria-haspopup="dialog"
                aria-expanded={isOpen}
                aria-invalid={Boolean(error)}
                className={cn(
                    'flex h-11 w-full items-center justify-between gap-2.5 rounded-xl border bg-card px-4 py-2 text-left text-sm transition-all focus:outline-none focus:ring-2 focus:ring-ring',
                    'neo-sunken',
                    error
                        ? 'border-destructive/60 focus:ring-destructive/20'
                        : 'border-border hover:border-primary/40 focus:border-primary',
                    disabled && 'cursor-not-allowed opacity-50',
                    inputClassName,
                )}
            >
                <div className="flex items-center gap-2.5 min-w-0">
                    <CalendarIcon className={cn('h-4 w-4 shrink-0', value ? 'text-primary' : 'text-muted-foreground/60')} />
                    <span className={cn('truncate', !value && 'text-muted-foreground/60 font-normal')}>
                        {value ? formatDateIndo(value) : placeholder}
                    </span>
                </div>
                {value && !disabled && (
                    <span
                        role="button"
                        tabIndex={0}
                        aria-label="Hapus tanggal"
                        onClick={(e) => {
                            e.stopPropagation();
                            onChange('');
                        }}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' || e.key === ' ') {
                                e.stopPropagation();
                                onChange('');
                            }
                        }}
                        className="rounded-md p-0.5 text-muted-foreground/50 hover:bg-secondary hover:text-foreground"
                    >
                        <X className="h-3.5 w-3.5" />
                    </span>
                )}
            </button>

            {/* Calendar Popover */}
            {isOpen && (
                <div
                    role="dialog"
                    aria-label="Kalender Pilih Tanggal"
                    className="absolute left-0 top-[calc(100%+6px)] z-50 w-[300px] sm:w-[320px] rounded-2xl border border-border/80 bg-card p-4 shadow-xl neo-raised animate-in fade-in zoom-in-95 duration-150"
                >
                    {/* Header: Month & Year + Navigation */}
                    <div className="mb-3 flex items-center justify-between">
                        <button
                            type="button"
                            onClick={handlePrevMonth}
                            aria-label="Bulan sebelumnya"
                            className="flex h-8 w-8 items-center justify-center rounded-lg border border-border/60 bg-secondary/60 text-muted-foreground transition-all hover:bg-primary/10 hover:text-primary active:scale-95"
                        >
                            <ChevronLeft className="h-4 w-4" />
                        </button>
                        <span className="text-sm font-bold text-foreground">
                            {MONTH_NAMES[viewMonth]} {viewYear}
                        </span>
                        <button
                            type="button"
                            onClick={handleNextMonth}
                            aria-label="Bulan berikutnya"
                            className="flex h-8 w-8 items-center justify-center rounded-lg border border-border/60 bg-secondary/60 text-muted-foreground transition-all hover:bg-primary/10 hover:text-primary active:scale-95"
                        >
                            <ChevronRight className="h-4 w-4" />
                        </button>
                    </div>

                    {/* Weekday Labels */}
                    <div className="grid grid-cols-7 gap-1 text-center text-[11px] font-semibold text-muted-foreground/70 mb-1.5">
                        {WEEKDAY_NAMES.map((w, idx) => (
                            <div key={w} className={cn('py-1', idx === 0 && 'text-destructive/80')}>
                                {w}
                            </div>
                        ))}
                    </div>

                    {/* Day Matrix */}
                    <div className="grid grid-cols-7 gap-1">
                        {calendarDays.map((cell, idx) => {
                            if (!cell) {
                                return <div key={`empty-${idx}`} className="h-8.5 w-full" />;
                            }

                            const isSunday = idx % 7 === 0;

                            return (
                                <button
                                    key={cell.dateStr}
                                    type="button"
                                    disabled={cell.isDisabled}
                                    onClick={() => handleSelectDate(cell.dateStr)}
                                    className={cn(
                                        'flex h-8.5 w-full items-center justify-center rounded-xl text-xs font-medium transition-all',
                                        cell.isSelected
                                            ? 'bg-primary text-primary-foreground font-bold shadow-sm'
                                            : cell.isToday
                                            ? 'border border-primary/40 text-primary font-semibold hover:bg-primary/10'
                                            : cell.isDisabled
                                            ? 'cursor-not-allowed opacity-25 text-muted-foreground line-through decoration-muted-foreground/30'
                                            : isSunday
                                            ? 'text-destructive/90 hover:bg-secondary active:scale-95'
                                            : 'text-foreground hover:bg-secondary active:scale-95',
                                    )}
                                >
                                    {cell.dayNumber}
                                </button>
                            );
                        })}
                    </div>

                    {/* Quick Action Shortcuts */}
                    <div className="mt-3.5 flex items-center justify-between border-t border-border/60 pt-3 text-xs">
                        <button
                            type="button"
                            disabled={!isTodayAllowed}
                            onClick={handleQuickSelectToday}
                            className={cn(
                                'font-medium transition-colors',
                                isTodayAllowed
                                    ? 'text-primary hover:underline hover:text-primary/80 cursor-pointer'
                                    : 'text-muted-foreground/40 cursor-not-allowed',
                            )}
                        >
                            Hari Ini
                        </button>
                        <span className="text-[10px] text-muted-foreground/60">
                            (Senin–Kamis)
                        </span>
                        <button
                            type="button"
                            disabled={!isTomorrowAllowed}
                            onClick={handleQuickSelectTomorrow}
                            className={cn(
                                'font-medium transition-colors',
                                isTomorrowAllowed
                                    ? 'text-primary hover:underline hover:text-primary/80 cursor-pointer'
                                    : 'text-muted-foreground/40 cursor-not-allowed',
                            )}
                        >
                            Besok
                        </button>
                    </div>
                </div>
            )}

            {error && <p className="mt-1 pl-1 text-sm font-medium text-destructive">{error}</p>}
        </div>
    );
}

export interface TimePickerProps {
    id?: string;
    value?: string; // HH:mm
    onChange: (time: string) => void;
    disabled?: boolean;
    error?: string;
    label?: string;
    required?: boolean;
    placeholder?: string;
    className?: string;
    inputClassName?: string;
}

export function TimePicker({
    id = 'time-picker',
    value = '',
    onChange,
    disabled = false,
    error,
    label = 'Waktu Pertemuan',
    required = true,
    placeholder = 'Pilih jam...',
    className,
    inputClassName,
}: TimePickerProps) {
    const [isOpen, setIsOpen] = useState(false);
    const [selectedHour, setSelectedHour] = useState<string>(value ? value.split(':')[0] || '09' : '09');
    const [selectedMinute, setSelectedMinute] = useState<string>(value ? value.split(':')[1] || '00' : '00');
    const containerRef = useRef<HTMLDivElement>(null);

    // Sync state when value changes externally
    useEffect(() => {
        if (value && value.includes(':')) {
            const [h, m] = value.split(':');
            setSelectedHour(h || '09');
            setSelectedMinute(m || '00');
        }
    }, [value]);

    // Close on outside click or Escape
    useEffect(() => {
        if (!isOpen) return;

        const handleClickOutside = (e: MouseEvent | TouchEvent) => {
            if (containerRef.current && !containerRef.current.contains(e.target as Node)) {
                setIsOpen(false);
            }
        };

        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                setIsOpen(false);
            }
        };

        document.addEventListener('mousedown', handleClickOutside);
        document.addEventListener('touchstart', handleClickOutside);
        document.addEventListener('keydown', handleKeyDown);

        return () => {
            document.removeEventListener('mousedown', handleClickOutside);
            document.removeEventListener('touchstart', handleClickOutside);
            document.removeEventListener('keydown', handleKeyDown);
        };
    }, [isOpen]);

    const handleSelectSlot = (slot: string) => {
        onChange(slot);
        setIsOpen(false);
    };

    const handleApplyCustomTime = () => {
        const timeStr = `${selectedHour}:${selectedMinute}`;
        onChange(timeStr);
        setIsOpen(false);
    };

    return (
        <div ref={containerRef} className={cn('relative flex flex-col gap-1.5', className)}>
            {label && (
                <label htmlFor={id} className="pl-1 text-xs font-semibold text-muted-foreground/70">
                    {label} {required && <span className="text-destructive">*</span>}
                </label>
            )}

            {/* Trigger Button */}
            <button
                type="button"
                id={id}
                disabled={disabled}
                onClick={() => setIsOpen((prev) => !prev)}
                aria-haspopup="dialog"
                aria-expanded={isOpen}
                aria-invalid={Boolean(error)}
                className={cn(
                    'flex h-11 w-full items-center justify-between gap-2.5 rounded-xl border bg-card px-4 py-2 text-left text-sm transition-all focus:outline-none focus:ring-2 focus:ring-ring',
                    'neo-sunken',
                    error
                        ? 'border-destructive/60 focus:ring-destructive/20'
                        : 'border-border hover:border-primary/40 focus:border-primary',
                    disabled && 'cursor-not-allowed opacity-50',
                    inputClassName,
                )}
            >
                <div className="flex items-center gap-2.5 min-w-0">
                    <Clock className={cn('h-4 w-4 shrink-0', value ? 'text-primary' : 'text-muted-foreground/60')} />
                    <span className={cn('truncate font-mono', !value && 'font-sans text-muted-foreground/60 font-normal')}>
                        {value ? `${value} WIB` : placeholder}
                    </span>
                </div>
                {value && !disabled && (
                    <span
                        role="button"
                        tabIndex={0}
                        aria-label="Hapus waktu"
                        onClick={(e) => {
                            e.stopPropagation();
                            onChange('');
                        }}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' || e.key === ' ') {
                                e.stopPropagation();
                                onChange('');
                            }
                        }}
                        className="rounded-md p-0.5 text-muted-foreground/50 hover:bg-secondary hover:text-foreground"
                    >
                        <X className="h-3.5 w-3.5" />
                    </span>
                )}
            </button>

            {/* Time Popover */}
            {isOpen && (
                <div
                    role="dialog"
                    aria-label="Pilih Jam Pertemuan"
                    className="absolute right-0 sm:left-0 top-[calc(100%+6px)] z-50 w-[290px] sm:w-[310px] rounded-2xl border border-border/80 bg-card p-4 shadow-xl neo-raised animate-in fade-in zoom-in-95 duration-150"
                >
                    <div className="mb-2.5">
                        <span className="text-[11px] font-bold uppercase tracking-wider text-muted-foreground/70">
                            Pilihan Jam Layanan
                        </span>
                    </div>

                    {/* Preset Slots */}
                    <div className="space-y-2.5">
                        {TIME_SLOTS.map((group) => (
                            <div key={group.label}>
                                <span className="mb-1 block text-[10px] font-semibold text-muted-foreground/60">
                                    {group.label}
                                </span>
                                <div className="grid grid-cols-4 gap-1.5">
                                    {group.slots.map((slot) => {
                                        const isSelected = value === slot;
                                        return (
                                            <button
                                                key={slot}
                                                type="button"
                                                onClick={() => handleSelectSlot(slot)}
                                                className={cn(
                                                    'rounded-lg py-1.5 text-center font-mono text-xs font-medium transition-all active:scale-95',
                                                    isSelected
                                                        ? 'bg-primary text-primary-foreground font-bold shadow-xs'
                                                        : 'border border-border/70 bg-secondary/50 text-foreground hover:bg-secondary hover:border-primary/30',
                                                )}
                                            >
                                                {slot}
                                            </button>
                                        );
                                    })}
                                </div>
                            </div>
                        ))}
                    </div>

                    {/* Custom Time Selector */}
                    <div className="mt-3.5 border-t border-border/60 pt-3">
                        <span className="mb-2 block text-[10px] font-semibold text-muted-foreground/60">
                            Pilih Jam Kustom
                        </span>
                        <div className="flex items-center gap-2">
                            <div className="flex-1">
                                <label htmlFor="hour-select" className="sr-only">Jam</label>
                                <select
                                    id="hour-select"
                                    value={selectedHour}
                                    onChange={(e) => setSelectedHour(e.target.value)}
                                    className="w-full rounded-lg border border-border bg-secondary/60 px-2.5 py-1.5 font-mono text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
                                >
                                    {HOURS.map((h) => (
                                        <option key={h} value={h}>
                                            {h}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <span className="font-bold text-muted-foreground">:</span>
                            <div className="flex-1">
                                <label htmlFor="minute-select" className="sr-only">Menit</label>
                                <select
                                    id="minute-select"
                                    value={selectedMinute}
                                    onChange={(e) => setSelectedMinute(e.target.value)}
                                    className="w-full rounded-lg border border-border bg-secondary/60 px-2.5 py-1.5 font-mono text-xs text-foreground focus:outline-none focus:ring-1 focus:ring-ring"
                                >
                                    {MINUTES.map((m) => (
                                        <option key={m} value={m}>
                                            {m}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <button
                                type="button"
                                onClick={handleApplyCustomTime}
                                className="rounded-lg bg-primary px-3 py-1.5 text-xs font-semibold text-primary-foreground shadow-xs transition-colors hover:bg-primary/90 active:scale-95"
                            >
                                Terapkan
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {error && <p className="mt-1 pl-1 text-sm font-medium text-destructive">{error}</p>}
        </div>
    );
}

export interface DateTimePickerProps {
    value: string; // ISO or YYYY-MM-DDTHH:mm or YYYY-MM-DD HH:mm
    onChange: (isoValue: string) => void;
    error?: string;
    disabled?: boolean;
    minDate?: Date | null;
    allowedDays?: number[]; // default [1, 2, 3, 4] (Senin-Kamis)
    className?: string;
    inputClassName?: string;
}

export function DateTimePicker({
    value,
    onChange,
    error,
    disabled = false,
    minDate = new Date(),
    allowedDays = [1, 2, 3, 4],
    className,
    inputClassName,
}: DateTimePickerProps) {
    // Parse value into date & time components
    const { parsedDate, parsedTime } = useMemo(() => {
        if (!value) return { parsedDate: '', parsedTime: '' };
        const clean = value.replace(' ', 'T');
        const [d, t] = clean.split('T');
        const timeClean = t ? t.substring(0, 5) : '';
        return { parsedDate: d || '', parsedTime: timeClean || '' };
    }, [value]);

    // Client-side day check: Monday (1) to Thursday (4)
    const invalidDayError = useMemo(() => {
        if (!parsedDate) return null;
        const [y, m, d] = parsedDate.split('-').map(Number);
        if (isNaN(y) || isNaN(m) || isNaN(d)) return null;
        const dt = new Date(y, m - 1, d);
        const day = dt.getDay();
        if (allowedDays && !allowedDays.includes(day)) {
            return 'Pertemuan hanya dapat dijadwalkan pada hari Senin–Kamis.';
        }
        return null;
    }, [parsedDate, allowedDays]);

    const dateError = invalidDayError || (error && !parsedDate ? error : (error && (error.includes('Senin') || error.includes('Kamis')) ? error : undefined));
    const timeError = error && parsedDate && !parsedTime ? error : undefined;

    const handleDateChange = (newDate: string) => {
        if (!newDate) {
            onChange('');
            return;
        }
        const timeToUse = parsedTime || '09:00';
        onChange(`${newDate}T${timeToUse}`);
    };

    const handleTimeChange = (newTime: string) => {
        if (!newTime) {
            onChange('');
            return;
        }
        const dateToUse = parsedDate || new Date().toISOString().split('T')[0];
        onChange(`${dateToUse}T${newTime}`);
    };

    return (
        <div className={cn('grid grid-cols-1 gap-3 sm:grid-cols-2', className)}>
            <DatePicker
                id="meeting_date"
                value={parsedDate}
                onChange={handleDateChange}
                disabled={disabled}
                minDate={minDate}
                allowedDays={allowedDays}
                label="Tanggal Pertemuan"
                placeholder="Pilih tanggal..."
                error={dateError}
                inputClassName={inputClassName}
            />

            <TimePicker
                id="meeting_time"
                value={parsedTime}
                onChange={handleTimeChange}
                disabled={disabled}
                label="Waktu Pertemuan"
                placeholder="Pilih jam..."
                error={timeError}
                inputClassName={inputClassName}
            />
        </div>
    );
}
