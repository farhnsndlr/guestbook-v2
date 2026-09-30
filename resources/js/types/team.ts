export type Team = {
    id: string;
    code: string;
    name: string;
    description: string | null;
    is_active: boolean;
    leader_staff_id?: string | null;
    leader?: { id: string; name: string } | null;
    active_members_count?: number;
    active_services_count?: number;
    memberships?: Array<{ id: string; is_active: boolean; is_leader: boolean; joined_at: string | null; left_at: string | null; staff: { id: string; name: string } }>;
    services?: Array<{ id: string; name: string; is_active: boolean }>;
    created_at?: string;
    updated_at?: string;
};

export type TeamFilters = {
    search?: string;
    sort_by?: string;
    sort_direction?: 'asc' | 'desc';
    is_active?: string;
};
