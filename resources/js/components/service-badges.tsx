import { Check, Layers, Shield } from 'lucide-react';
import type { ReactNode } from 'react';
import { Badge } from '@/components/ui/badge';
import { cn } from '@/lib/utils';

export function ServiceStatusBadge({
    isActive,
    className,
}: {
    isActive: boolean;
    className?: string;
}) {
    return (
        <Badge
            variant="outline"
            className={cn(
                'shrink-0 px-2.5 py-0.5 text-xs font-medium',
                isActive
                    ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                    : 'border-rose-300 bg-rose-50 text-rose-800',
                className,
            )}
        >
            <span
                aria-hidden="true"
                className={cn(
                    'size-1.5 rounded-full',
                    isActive ? 'bg-emerald-500' : 'bg-rose-500',
                )}
            />
            {isActive ? 'Aktif' : 'Non-aktif'}
        </Badge>
    );
}

export function ServiceWorkflowBadge({
    isLeadership,
    variant = 'workflow',
    className,
}: {
    isLeadership: boolean;
    variant?: 'workflow' | 'category';
    className?: string;
}) {
    if (variant === 'category') {
        return isLeadership ? (
            <Badge
                variant="outline"
                className={cn(
                    'shrink-0 border-amber-300 bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-800',
                    className,
                )}
            >
                <Shield className="size-3" aria-hidden="true" />
                Pimpinan
            </Badge>
        ) : (
            <Badge
                variant="outline"
                className={cn(
                    'shrink-0 border-sky-300 bg-sky-50 px-2.5 py-0.5 text-xs font-medium text-sky-800',
                    className,
                )}
            >
                <Layers className="size-3" aria-hidden="true" />
                Umum
            </Badge>
        );
    }

    return isLeadership ? (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-lg border border-purple-200 bg-purple-50 px-2.5 py-1 text-xs font-medium text-purple-800',
                className,
            )}
        >
            <Shield className="size-3.5 shrink-0" aria-hidden="true" />
            Leadership Correspondence
        </span>
    ) : (
        <span
            className={cn(
                'inline-flex items-center gap-1.5 rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1 text-xs font-medium text-sky-800',
                className,
            )}
        >
            <Layers className="size-3.5 shrink-0" aria-hidden="true" />
            General Workflow
        </span>
    );
}

export function ServiceInfoField({
    label,
    children,
    className,
}: {
    label: string;
    children: ReactNode;
    className?: string;
}) {
    return (
        <div className={cn('min-w-0 space-y-1', className)}>
            <p className="text-[11px] font-semibold tracking-wide text-muted-foreground uppercase">
                {label}
            </p>
            <div className="min-w-0 text-sm leading-snug break-words text-foreground">
                {children}
            </div>
        </div>
    );
}

export function ServiceStaffChips({
    staff,
    limit = 3,
    emptyText = 'Belum ada pegawai aktif',
}: {
    staff: Array<{ id: string; name: string }>;
    limit?: number;
    emptyText?: string;
}) {
    if (staff.length === 0) {
        return (
            <p className="text-xs text-muted-foreground italic">{emptyText}</p>
        );
    }

    const visibleStaff = staff.slice(0, limit);
    const remainingCount = staff.length - visibleStaff.length;

    return (
        <div className="flex flex-wrap gap-1.5">
            {visibleStaff.map((member) => (
                <span
                    key={member.id}
                    className="inline-flex max-w-full min-w-0 items-center gap-1.5 rounded-lg border border-border/60 bg-white/80 px-2.5 py-1 text-xs font-medium text-foreground shadow-2xs"
                >
                    <Check
                        className="size-3.5 shrink-0 text-emerald-600"
                        aria-hidden="true"
                    />
                    <span className="break-words">{member.name}</span>
                </span>
            ))}
            {remainingCount > 0 && (
                <span className="inline-flex items-center rounded-lg border border-border/50 bg-muted/80 px-2.5 py-1 text-xs font-medium text-muted-foreground">
                    +{remainingCount} lainnya
                </span>
            )}
        </div>
    );
}
