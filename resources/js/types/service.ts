export type ServiceOwnerStaff = {
    id: string;
    name: string;
    email: string;
};

export type ServiceOwnerTeam = {
    id: string;
    code: string;
    name: string;
    staff_count: number;
    staff: ServiceOwnerStaff[];
};

export type Service = {
    id: string;
    code: string;
    name: string;
    description: string | null;
    queue_prefix?: string | null;
    workflow_type?: string | null;
    default_duration_minutes: number | null;
    is_active: boolean;
    is_leadership?: boolean;
    owner_team?: ServiceOwnerTeam | null;
    supporting_teams?: Array<{
        id: string;
        code: string;
        name: string;
    }>;
    active_teams?: Array<{
        id: string;
        code: string;
        name: string;
        active_staff?: Array<{
            id: string;
            name: string;
            email: string;
            position?: { id: string; name: string } | null;
            user?: { id: number; name: string; email: string } | null;
        }>;
    }>;
    created_at?: string;
    updated_at?: string;
};

export type ServiceSummary = {
    total_services: number;
    active_services: number;
    services_with_owner: number;
    total_owner_teams: number;
};

export type ServiceFilters = {
    search?: string;
    sort_by?: string;
    sort_direction?: 'asc' | 'desc';
    is_active?: string;
};
