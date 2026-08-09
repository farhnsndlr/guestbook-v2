type AppointmentStatus = 'Pending' | 'Approved' | 'Rejected' | 'Rescheduled' | 'Cancelled' | 'No Show';

type StatusConfig = {
    label: string;
    variant: 'secondary' | 'default' | 'destructive' | 'outline';
};

export const APPOINTMENT_STATUS: Record<AppointmentStatus, StatusConfig> = {
    Pending: { label: 'Menunggu Verifikasi', variant: 'secondary' },
    Approved: { label: 'Disetujui', variant: 'default' },
    Rejected: { label: 'Ditolak', variant: 'destructive' },
    Rescheduled: { label: 'Dijadwalkan Ulang', variant: 'secondary' },
    Cancelled: { label: 'Dibatalkan', variant: 'secondary' },
    'No Show': { label: 'Tidak Hadir', variant: 'destructive' },
};

export function appointmentStatusLabel(status: string): string {
    return APPOINTMENT_STATUS[status as AppointmentStatus]?.label ?? status;
}

export function appointmentStatusVariant(status: string) {
    return APPOINTMENT_STATUS[status as AppointmentStatus]?.variant ?? 'secondary';
}

export function filterStaffByService<
    T extends { id: string; name: string; services?: { id: string }[] },
>(staff: T[], serviceId: string): T[] {
    if (!serviceId) return [];
    return staff.filter((s) => s.services?.some((sv) => sv.id === serviceId));
}