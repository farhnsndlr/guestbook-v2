import { Filter } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';

type Props = {
    activeCount: number;
    children: ReactNode;
    description?: string;
    onOpenChange?: (open: boolean) => void;
    open?: boolean;
    title: string;
};

export function MobileFilterSheet({
    activeCount,
    children,
    description = 'Atur filter, lalu terapkan untuk memperbarui hasil.',
    onOpenChange,
    open,
    title,
}: Props) {
    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    className="neo-raised h-11 shrink-0 gap-2 px-3 md:hidden"
                    aria-expanded={open}
                    aria-controls="mobile-filter-panel"
                >
                    <Filter className="size-4" />
                    Filter{activeCount > 0 ? ` (${activeCount})` : ''}
                </Button>
            </SheetTrigger>
            <SheetContent
                id="mobile-filter-panel"
                side="bottom"
                className="max-h-[calc(100dvh-0.5rem)] overflow-x-hidden overflow-y-auto"
            >
                <SheetHeader>
                    <SheetTitle>{title}</SheetTitle>
                    <SheetDescription>{description}</SheetDescription>
                </SheetHeader>
                <div className="min-w-0 space-y-4 p-4 pt-2">{children}</div>
            </SheetContent>
        </Sheet>
    );
}

type ActionsProps = {
    applyLabel?: string;
    disabled?: boolean;
    onApply: () => void;
    onReset: () => void;
};

export function MobileFilterActions({
    applyLabel = 'Terapkan Filter',
    disabled = false,
    onApply,
    onReset,
}: ActionsProps) {
    return (
        <div className="sticky bottom-0 grid grid-cols-1 gap-2 border-t border-border bg-background pt-4 min-[360px]:grid-cols-2">
            <Button
                type="button"
                variant="outline"
                onClick={onReset}
                className="neo-raised min-h-11"
            >
                Reset
            </Button>
            <Button
                type="button"
                disabled={disabled}
                onClick={onApply}
                className="neo-raised min-h-11"
            >
                {applyLabel}
            </Button>
        </div>
    );
}

export function ActiveFilterSummary({ count }: { count: number }) {
    if (count === 0) {
        return null;
    }

    return (
        <p className="text-xs font-medium text-primary md:hidden">
            {count} filter aktif
        </p>
    );
}
