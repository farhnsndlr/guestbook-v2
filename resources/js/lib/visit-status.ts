type VisitStatus = 'Created' | 'Verified' | 'Checked-in' | 'Waiting' | 'In Service' | 'Completed';

type StatusConfig = {
    label: string;
    variant: 'secondary' | 'default' | 'destructive' | 'outline';
};

export const VISIT_STATUS: Record<VisitStatus, StatusConfig> = {
    Created: { label: 'Dibuat', variant: 'secondary' },
    Verified: { label: 'Terverifikasi', variant: 'secondary' },
    'Checked-in': { label: 'Sudah Check-in', variant: 'secondary' },
    Waiting: { label: 'Menunggu', variant: 'secondary' },
    'In Service': { label: 'Sedang Dilayani', variant: 'default' },
    Completed: { label: 'Selesai', variant: 'default' },
};

export function visitStatusLabel(status: string): string {
    return VISIT_STATUS[status as VisitStatus]?.label ?? status;
}

export function visitStatusVariant(status: string) {
    return VISIT_STATUS[status as VisitStatus]?.variant ?? 'secondary';
}
