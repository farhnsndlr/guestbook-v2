type AppointmentStatus =
    | 'Created'
    | 'Verified'
    | 'Meeting Started'
    | 'Pending'
    | 'Approved'
    | 'In Progress'
    | 'Completed'
    | 'Rejected'
    | 'Rescheduled'
    | 'Cancelled'
    | 'No Show';

type StatusConfig = {
    label: string;
    variant: 'default' | 'destructive' | 'secondary' | 'outline';
    textColor: string;
    dotColor: string;
    semantic: 'warning' | 'success' | 'info' | 'destructive' | 'neutral';
};

export const APPOINTMENT_STATUS: Record<AppointmentStatus, StatusConfig> = {
    Created: {
        label: 'Dibuat',
        variant: 'secondary',
        textColor: 'text-gray-700',
        dotColor: 'bg-gray-400',
        semantic: 'neutral',
    },
    Verified: {
        label: 'Terverifikasi',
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
    Pending: {
        label: 'Menunggu Verifikasi',
        variant: 'outline',
        textColor: 'text-amber-700',
        dotColor: 'bg-amber-500',
        semantic: 'warning',
    },
    Approved: {
        label: 'Disetujui',
        variant: 'default',
        textColor: 'text-emerald-700',
        dotColor: 'bg-emerald-500',
        semantic: 'success',
    },
    'In Progress': {
        label: 'Sedang Berlangsung',
        variant: 'default',
        textColor: 'text-blue-700',
        dotColor: 'bg-blue-500',
        semantic: 'info',
    },
    Completed: {
        label: 'Selesai',
        variant: 'default',
        textColor: 'text-emerald-700',
        dotColor: 'bg-emerald-500',
        semantic: 'success',
    },
    Rejected: {
        label: 'Ditolak',
        variant: 'destructive',
        textColor: 'text-red-700',
        dotColor: 'bg-red-500',
        semantic: 'destructive',
    },
    Rescheduled: {
        label: 'Dijadwalkan Ulang',
        variant: 'outline',
        textColor: 'text-blue-700',
        dotColor: 'bg-blue-500',
        semantic: 'info',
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

export function appointmentStatusLabel(status: string): string {
    return APPOINTMENT_STATUS[status as AppointmentStatus]?.label ?? status;
}

export function appointmentStatusVariant(status: string) {
    return (
        APPOINTMENT_STATUS[status as AppointmentStatus]?.variant ?? 'secondary'
    );
}

export function appointmentStatusConfig(status: string): StatusConfig {
    return (
        APPOINTMENT_STATUS[status as AppointmentStatus] ?? {
            label: status,
            variant: 'secondary',
            textColor: 'text-[#404751]',
            dotColor: 'bg-gray-400',
            semantic: 'neutral',
        }
    );
}

export function filterStaffByService<
    T extends { id: string; name: string; services?: { id: string }[] },
>(staff: T[], serviceId: string): T[] {
    if (!serviceId) {
        return [];
    }

    return staff.filter((s) => s.services?.some((sv) => sv.id === serviceId));
}
