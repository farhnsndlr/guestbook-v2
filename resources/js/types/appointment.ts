import type { Service, Staff, Visitor } from '@/types';

export type AssignmentLetter = {
    id: string;
    file_path: string;
    file_name: string;
    file_size: number;
    created_at: string;
};

export type AppointmentLog = {
    id: string;
    previous_status: string;
    new_status: string;
    remarks: string | null;
    actor?: { name: string } | null;
    created_at: string;
};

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
    assignment_letter?: AssignmentLetter | null;
    logs?: AppointmentLog[];
    /**
     * Backend-computed quick-action flags for the dashboard (approve/reject a
     * Pending appointment). Absent on list/detail pages.
     */
    capabilities?: {
        can_approve: boolean;
        can_reject: boolean;
        can_reschedule: boolean;
    };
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
