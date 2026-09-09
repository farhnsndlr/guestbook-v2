import { CalendarDays, ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type Mode = 'day' | 'period';
type Props = {
    mode: Mode;
    date: string;
    startDate: string;
    endDate: string;
    onModeChange: (mode: Mode) => void;
    onDayChange: (date: string) => void;
    onPeriodChange: (startDate: string, endDate: string) => void;
};

const localDate = (date: Date): string => date.toLocaleDateString('en-CA');
const formatDate = (date: string): string =>
    new Date(`${date}T00:00:00`).toLocaleDateString('id-ID', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });

export function TimeFilter({
    mode,
    date,
    startDate,
    endDate,
    onModeChange,
    onDayChange,
    onPeriodChange,
}: Props) {
    const today = localDate(new Date());
    const moveDay = (days: number) => {
        const next = new Date(`${date}T00:00:00`);
        next.setDate(next.getDate() + days);
        onDayChange(localDate(next));
    };
    const quickPeriod = (
        kind: 'today' | 'week' | 'month' | 'last-month' | 'quarter' | 'year',
    ) => {
        const end = new Date(`${today}T00:00:00`);
        const start = new Date(end);

        if (kind === 'week') {
start.setDate(start.getDate() - 6);
}

        if (kind === 'month') {
start.setDate(1);
}

        if (kind === 'last-month') {
            start.setMonth(start.getMonth() - 1, 1);
            end.setDate(0);
        }

        if (kind === 'quarter') {
start.setMonth(start.getMonth() - 3);
}

        if (kind === 'year') {
start.setFullYear(start.getFullYear() - 1);
}

        if (kind === 'today') {
return onDayChange(today);
}

        onPeriodChange(localDate(start), localDate(end));
    };

    return (
        <div className="space-y-2">
            <p className="text-sm text-muted-foreground">
                {mode === 'day' ? (
                    <>
                        Menampilkan data untuk{' '}
                        <span className="font-semibold text-foreground">
                            {formatDate(date)}
                        </span>
                    </>
                ) : (
                    <>
                        Menampilkan data dari{' '}
                        <span className="font-semibold text-foreground">
                            {formatDate(startDate)}
                        </span>{' '}
                        hingga{' '}
                        <span className="font-semibold text-foreground">
                            {formatDate(endDate)}
                        </span>
                    </>
                )}
            </p>
            <div className="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-end">
                <Select
                    value={mode}
                    onValueChange={(value) => onModeChange(value as Mode)}
                >
                    <SelectTrigger
                        aria-label="Mode waktu"
                        className="h-11 w-full sm:w-48"
                    >
                        <CalendarDays className="size-4" />
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="day">Per Hari</SelectItem>
                        <SelectItem value="period">Rentang Waktu</SelectItem>
                    </SelectContent>
                </Select>
                {mode === 'day' ? (
                    <>
                        <div className="grid grid-cols-[44px_minmax(0,1fr)_44px] gap-2 sm:flex">
                            <Button
                                type="button"
                                variant="outline"
                                className="size-11 p-0"
                                aria-label="Tanggal sebelumnya"
                                onClick={() => moveDay(-1)}
                            >
                                <ChevronLeft className="size-4" />
                            </Button>
                            <Input
                                aria-label="Tanggal"
                                type="date"
                                value={date}
                                onChange={(event) =>
                                    onDayChange(event.target.value)
                                }
                                className="h-11 min-w-0 sm:w-48"
                            />
                            <Button
                                type="button"
                                variant="outline"
                                className="size-11 p-0"
                                aria-label="Tanggal berikutnya"
                                onClick={() => moveDay(1)}
                            >
                                <ChevronRight className="size-4" />
                            </Button>
                        </div>
                        <Button
                            type="button"
                            variant="outline"
                            className="h-11"
                            onClick={() => onDayChange(today)}
                        >
                            Hari Ini
                        </Button>
                    </>
                ) : (
                    <div className="grid w-full gap-2 sm:w-auto sm:grid-cols-[12rem_auto_12rem] sm:items-end">
                        <label className="space-y-1 text-xs text-muted-foreground">
                            Dari
                            <Input
                                type="date"
                                value={startDate}
                                max={endDate}
                                onChange={(event) =>
                                    onPeriodChange(event.target.value, endDate)
                                }
                                className="h-11"
                            />
                        </label>
                        <span className="hidden pb-3 text-muted-foreground sm:block">
                            —
                        </span>
                        <label className="space-y-1 text-xs text-muted-foreground">
                            Sampai
                            <Input
                                type="date"
                                value={endDate}
                                min={startDate}
                                onChange={(event) =>
                                    onPeriodChange(
                                        startDate,
                                        event.target.value,
                                    )
                                }
                                className="h-11"
                            />
                        </label>
                    </div>
                )}
                <DropdownMenu>
                    <DropdownMenuTrigger asChild>
                        <Button
                            type="button"
                            variant="outline"
                            className="h-11"
                        >
                            Periode Cepat
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start" className="w-52 p-1">
                        {[
                            ['today', 'Hari Ini'],
                            ['week', '7 Hari Terakhir'],
                            ['month', 'Bulan Ini'],
                            ['last-month', 'Bulan Lalu'],
                            ['quarter', '3 Bulan Terakhir'],
                            ['year', '1 Tahun Terakhir'],
                        ].map(([value, label]) => (
                            <button
                                key={value}
                                type="button"
                                className="flex min-h-10 w-full items-center rounded-md px-3 text-sm hover:bg-accent"
                                onClick={() =>
                                    quickPeriod(
                                        value as Parameters<
                                            typeof quickPeriod
                                        >[0],
                                    )
                                }
                            >
                                {label}
                            </button>
                        ))}
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </div>
    );
}
