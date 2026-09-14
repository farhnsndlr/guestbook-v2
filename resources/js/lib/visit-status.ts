type VisitStatus =
    | 'Created'
    | 'Verified'
    | 'Checked-in'
    | 'Waiting'
    | 'In Service'
    | 'Meeting Started'
    | 'Completed'
    | 'Cancelled'
    | 'No Show';

type StatusConfig = {
    label: string;
    variant: 'default' | 'destructive' | 'secondary' | 'outline';
    textColor: string;
    dotColor: string;
    semantic: 'warning' | 'success' | 'info' | 'destructive' | 'neutral';
};

export const VISIT_STATUS: Record<VisitStatus, StatusConfig> = {
    Created: {
        label: 'Menunggu Verifikasi',
        variant: 'secondary',
        textColor: 'text-gray-700',
        dotColor: 'bg-gray-400',
        semantic: 'neutral',
    },
    Verified: {
        label: 'Menunggu Pelayanan',
        variant: 'outline',
        textColor: 'text-blue-700',
        dotColor: 'bg-blue-500',
        semantic: 'info',
    },
    'Checked-in': {
        label: 'Menunggu Pelayanan',
        variant: 'outline',
        textColor: 'text-blue-700',
        dotColor: 'bg-blue-500',
        semantic: 'info',
    },
    Waiting: {
        label: 'Menunggu Pelayanan',
        variant: 'outline',
        textColor: 'text-amber-700',
        dotColor: 'bg-amber-500',
        semantic: 'warning',
    },
    'In Service': {
        label: 'Sedang Berlangsung',
        variant: 'outline',
        textColor: 'text-blue-700',
        dotColor: 'bg-blue-500',
        semantic: 'info',
    },
    'Meeting Started': {
        label: 'Mulai Pertemuan',
        variant: 'outline',
        textColor: 'text-blue-700',
        dotColor: 'bg-blue-500',
        semantic: 'info',
    },
    Completed: {
        label: 'Selesai',
        variant: 'default',
        textColor: 'text-green-700',
        dotColor: 'bg-green-500',
        semantic: 'success',
    },
    Cancelled: {
        label: 'Dibatalkan',
        variant: 'destructive',
        textColor: 'text-red-700',
        dotColor: 'bg-red-500',
        semantic: 'destructive',
    },
    'No Show': {
        label: 'Tidak Hadir',
        variant: 'destructive',
        textColor: 'text-red-700',
        dotColor: 'bg-red-500',
        semantic: 'destructive',
    },
};

export function visitStatusLabel(status: string): string {
    return VISIT_STATUS[status as VisitStatus]?.label ?? status;
}

export function visitStatusVariant(status: string) {
    return VISIT_STATUS[status as VisitStatus]?.variant ?? 'secondary';
}

export function visitStatusConfig(status: string): StatusConfig {
    return (
        VISIT_STATUS[status as VisitStatus] ?? {
            label: status,
            variant: 'secondary',
            textColor: 'text-[#404751]',
            dotColor: 'bg-gray-400',
            semantic: 'neutral',
        }
    );
}
