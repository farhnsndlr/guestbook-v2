export type Team = {
    id: string;
    code: string;
    name: string;
    description: string | null;
    is_active: boolean;
    leader_staff_id: string | null;
    created_at: string;
    updated_at: string;
};

export type TeamFilters = {
    search?: string;
    sort_by?: string;
    sort_direction?: 'asc' | 'desc';
    is_active?: string;
};
