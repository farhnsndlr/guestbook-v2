import type { Service, Staff, Visitor } from '@/types';

export type Appointment = {
    id: string;
    visitor_id: string;
    staff_id: string;
    service_id: string;
    scheduled_at: string;
    purpose: string | null;
    description: string | null;
    status: 'Pending' | 'Approved' | 'Rejected' | 'Rescheduled' | 'Cancelled' | 'No Show';
    rejection_reason: string | null;
    rescheduled_to: string | null;
    visitor?: Visitor;
    staff?: Staff;
    service?: Service;
    created_at: string;
    updated_at: string;
};

export type AppointmentFilters = {
    search?: string;
    status?: string;
    staff_id?: string;
    sort_by?: string;
    sort_direction?: 'asc' | 'desc';
};
