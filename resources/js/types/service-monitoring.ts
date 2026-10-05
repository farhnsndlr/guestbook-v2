export type MonitoringFilters = {
    start_date: string;
    end_date: string;
    service_id: string | null;
    team_id: string | null;
    activity_type: 'visit' | 'appointment' | null;
    status: string | null;
    search: string;
    sort: string;
};

export type MonitoringTeam = { id: string; name: string };

export type MonitoringActivity = {
    id: string;
    type: 'visit' | 'appointment';
    date: string;
    team: string;
    staff: string;
    assignment_status: 'unassigned' | 'legacy' | 'assigned';
    status: string;
    service: string;
    visitor: string;
    purpose: string | null;
    meeting_result: string | null;
    rating: number | null;
    follow_up: string | null;
    follow_up_status: string | null;
    result_recorded_at: string | null;
    result_recorder: string | null;
};
