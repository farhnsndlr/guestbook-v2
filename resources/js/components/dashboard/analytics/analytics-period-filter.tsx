import { Calendar, Check, SlidersHorizontal } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import type { AnalyticsPeriod, AnalyticsPeriodPreset } from '@/types/analytics';

type Props = {
    period: AnalyticsPeriod;
    onPeriodChange: (params: {
        start_date?: string;
        end_date?: string;
        preset?: AnalyticsPeriodPreset;
    }) => void;
    className?: string;
};

const presets: Array<{ key: AnalyticsPeriodPreset; label: string }> = [
    { key: 'today', label: 'Hari Ini' },
    { key: '7_days', label: '7 Hari Terakhir' },
    { key: 'this_month', label: 'Bulan Ini' },
    { key: '3_months', label: '3 Bulan Terakhir' },
    { key: 'this_year', label: 'Tahun Ini' },
    { key: 'custom', label: 'Custom Range' },
];

export default function AnalyticsPeriodFilter({
    period,
    onPeriodChange,
    className,
}: Props) {
    const [showCustom, setShowCustom] = useState(period.preset === 'custom');
    const [customStart, setCustomStart] = useState(period.start_date);
    const [customEnd, setCustomEnd] = useState(period.end_date);
    const [errorMessage, setErrorMessage] = useState<string | null>(null);

    const selectPreset = (preset: AnalyticsPeriodPreset) => {
        if (preset === 'custom') {
            setShowCustom(true);

            return;
        }

        setShowCustom(false);
        setErrorMessage(null);
        onPeriodChange({ preset });
    };

    const applyCustom = (e: React.FormEvent) => {
        e.preventDefault();

        if (!customStart || !customEnd) {
            setErrorMessage('Tanggal mulai dan selesai harus diisi.');

            return;
        }

        if (customStart > customEnd) {
            setErrorMessage(
                'Tanggal mulai tidak boleh melebihi tanggal selesai.',
            );

            return;
        }

        setErrorMessage(null);
        onPeriodChange({
            start_date: customStart,
            end_date: customEnd,
            preset: 'custom',
        });
    };

    return (
        <div className={cn('flex flex-col gap-2.5', className)}>
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                    <Calendar className="h-3.5 w-3.5 shrink-0 text-primary" />
                    <span>
                        Periode aktif:{' '}
                        <strong className="font-semibold text-foreground">
                            {period.label}
                        </strong>
                    </span>
                </div>

                {/* Preset Pills */}
                <div
                    role="group"
                    aria-label="Filter pilihan periode"
                    className="flex flex-wrap items-center gap-1.5"
                >
                    {presets.map(({ key, label }) => {
                        const isActive = period.preset === key;

                        return (
                            <button
                                key={key}
                                type="button"
                                onClick={() => selectPreset(key)}
                                className={cn(
                                    'active:neo-recessed inline-flex h-7 items-center gap-1 rounded-lg px-2.5 text-xs font-medium transition-all',
                                    isActive
                                        ? 'neo-raised bg-primary font-semibold text-primary-foreground'
                                        : 'neo-subtle border border-border bg-card text-muted-foreground hover:bg-secondary/40 hover:text-foreground',
                                )}
                            >
                                {isActive && <Check className="h-3 w-3" />}
                                {label}
                            </button>
                        );
                    })}
                </div>
            </div>

            {/* Custom Range Drawer/Inputs */}
            {showCustom && (
                <form
                    onSubmit={applyCustom}
                    className="neo-sunken flex flex-col gap-2 rounded-xl border border-border bg-card p-3 sm:flex-row sm:items-end"
                >
                    <div className="grid flex-1 grid-cols-1 gap-2 sm:grid-cols-2">
                        <div className="space-y-1">
                            <label
                                htmlFor="analytics-start-date"
                                className="block text-[11px] font-medium text-muted-foreground"
                            >
                                Tanggal Mulai
                            </label>
                            <Input
                                id="analytics-start-date"
                                type="date"
                                value={customStart}
                                max={customEnd || undefined}
                                onChange={(e) => {
                                    setCustomStart(e.target.value);
                                    setErrorMessage(null);
                                }}
                                className="h-8 bg-background text-xs"
                            />
                        </div>
                        <div className="space-y-1">
                            <label
                                htmlFor="analytics-end-date"
                                className="block text-[11px] font-medium text-muted-foreground"
                            >
                                Tanggal Selesai
                            </label>
                            <Input
                                id="analytics-end-date"
                                type="date"
                                value={customEnd}
                                min={customStart || undefined}
                                onChange={(e) => {
                                    setCustomEnd(e.target.value);
                                    setErrorMessage(null);
                                }}
                                className="h-8 bg-background text-xs"
                            />
                        </div>
                    </div>

                    <Button
                        type="submit"
                        size="sm"
                        className="neo-raised h-8 px-3 text-xs"
                    >
                        <SlidersHorizontal className="mr-1.5 h-3.5 w-3.5" />
                        Terapkan
                    </Button>
                </form>
            )}

            {errorMessage && (
                <p className="text-xs font-medium text-destructive">
                    {errorMessage}
                </p>
            )}
        </div>
    );
}
