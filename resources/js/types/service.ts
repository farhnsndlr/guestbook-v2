export type Service = {
    id: string;
    code: string;
    name: string;
    description: string | null;
    default_duration_minutes: number | null;
    is_active: boolean;
    created_at: string;
    updated_at: string;
};

export type ServiceFilters = {
    search?: string;
    sort_by?: string;
    sort_direction?: 'asc' | 'desc';
    is_active?: string;
};
