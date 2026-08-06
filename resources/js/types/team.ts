import type { WorkUnit } from '@/types';

export type Team = {
    id: string;
    work_unit_id: string;
    code: string;
    name: string;
    description: string | null;
    is_active: boolean;
    leader_staff_id: string | null;
    work_unit?: WorkUnit;
    created_at: string;
    updated_at: string;
};

export type TeamFilters = {
    search?: string;
    work_unit_id?: string;
    sort_by?: string;
    sort_direction?: 'asc' | 'desc';
    is_active?: string;
};
