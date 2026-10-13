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
    scheduled_at?: string | null;
    started_at?: string | null;
    previous_staff_id?: string | null;
    new_staff_id?: string | null;
    previous_staff?: Staff | null;
    new_staff?: Staff | null;
    remarks: string | null;
    actor?: { name: string } | null;
    created_at: string;
};

export type Appointment = {
    id: string;
    visitor_id: string;
    staff_id: string | null;
    team_id: string | null;
    assigned_at: string | null;
    original_staff_id?: string | null;
    service_id: string;
    scheduled_at: string;
    calendar_duration_minutes?: number | null;
    calendar_ends_at?: string | null;
    calendar_location?: string | null;
    calendar_summary?: {
        ready: boolean;
        summary: string;
        missing_reasons: string[];
        starts_at: string | null;
        ends_at: string | null;
        duration_minutes: number | null;
        location: string | null;
    };
    original_scheduled_at?: string | null;
    schedule_changed?: boolean;
    started_at?: string | null;
    completed_at?: string | null;
    meeting_result: string | null;
    follow_up: string | null;
    follow_up_status: string | null;
    result_recorded_at: string | null;
    result_recorded_by: number | null;
    result_recorder?: { id: number; name: string } | null;
    purpose: string | null;
    description: string | null;
    status:
        | 'Pending'
        | 'Approved'
        | 'In Progress'
        | 'Completed'
        | 'Rejected'
        | 'Rescheduled'
        | 'Cancelled'
        | 'No Show';
    ticket_number?: string | null;
    rejection_reason: string | null;
    rescheduled_to: string | null;
    feedback_token?: string | null;
    visitor?: Visitor;
    staff?: Staff | null;
    team?: { id: string; code: string; name: string } | null;
    original_staff?: Staff | null;
    service?: Service;
    assignment_letter?: AssignmentLetter | null;
    logs?: AppointmentLog[];
    /**
     * Backend-computed quick-action flags for the dashboard (approve/reject/start/complete).
     */
    capabilities?: {
        can_approve?: boolean;
        can_dispose?: boolean;
        can_reject?: boolean;
        can_reschedule?: boolean;
        can_start?: boolean;
        can_complete?: boolean;
    };
    is_ready?: boolean;
    is_in_progress?: boolean;
    status_display?: string;
    created_at: string;
    updated_at: string;
};

export type AppointmentFilters = {
    date?: string;
    start_date?: string;
    end_date?: string;
    search?: string;
    status?: string;
    service_id?: string;
    staff_id?: string;
    assignment?: 'all' | 'assigned' | 'unassigned';
    sort_by?: string;
    sort_direction?: 'asc' | 'desc';
};
