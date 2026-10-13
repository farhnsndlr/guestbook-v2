import type { Appointment, Feedback, Service, Staff, Visitor } from '@/types';

export type Visit = {
    id: string;
    visitor_id: string;
    appointment_id: string | null;
    staff_id: string | null;
    team_id: string | null;
    assigned_at: string | null;
    service_id: string;
    visit_source: 'Walk-in' | 'Appointment';
    visit_status:
        | 'Created'
        | 'Verified'
        | 'Checked-in'
        | 'Waiting'
        | 'In Service'
        | 'Completed';
    institution_name: string | null;
    visitor_position: string | null;
    institution_type: string | null;
    notes: string | null;
    arrived_at: string | null;
    started_at: string | null;
    completed_at: string | null;
    meeting_result: string | null;
    follow_up: string | null;
    follow_up_status: string | null;
    result_recorded_at: string | null;
    result_recorded_by: number | null;
    result_recorder?: { id: number; name: string } | null;
    queue_date: string | null;
    queue_type: 'walk_in' | 'appointment' | null;
    queue_number: number | null;
    ticket_number?: string | null;
    visitor?: Visitor;
    appointment?: Appointment | null;
    staff?: Staff | null;
    team?: { id: string; code: string; name: string } | null;
    service?: Service;
    logs?: VisitLogEntry[];
    assignment_letter?: {
        id: string;
        file_name: string;
        file_size: number;
    } | null;
    feedback?: Feedback | null;
    /**
     * Backend-computed quick-action flags for dashboard workflow.
     * Absent on list/detail pages.
     */
    capabilities?: {
        can_verify: boolean;
        can_start_service: boolean;
        can_complete: boolean;
    };
    created_at: string;
    updated_at: string;
};

export type VisitLogEntry = {
    id: string;
    previous_status: string | null;
    new_status: string;
    remarks: string | null;
    created_at: string;
    actor?: { id: string | number; name: string } | null;
};

export type VisitFilters = {
    date?: string;
    start_date?: string;
    end_date?: string;
    search?: string;
    visit_status?: string;
    visit_source?: string;
    service_id?: string;
    staff_id?: string;
    assignment?: 'all' | 'assigned' | 'unassigned';
    sort_by?: string;
    sort_direction?: 'asc' | 'desc';
};
