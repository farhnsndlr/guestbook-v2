import type { Position, Service, Team, WorkUnit } from '@/types';

export type Staff = {
    id: string;
    work_unit_id: string;
    team_id: string;
    position_id: string | null;
    user_id: number | null;
    employee_number: string | null;
    name: string;
    email: string;
    phone: string | null;
    is_active: boolean;
    work_unit?: WorkUnit;
    team?: Team;
    position?: Position | null;
    services?: Service[];
    created_at: string;
    updated_at: string;
};

export type StaffFilters = {
    search?: string;
    work_unit_id?: string;
    team_id?: string;
    sort_by?: string;
    sort_direction?: 'asc' | 'desc';
    is_active?: string;
};
