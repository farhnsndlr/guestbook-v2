import type { Position, Service } from '@/types';

export type StaffTeamService = {
    id?: string;
    code: string;
    name: string;
};

export type StaffActiveTeam = {
    id?: string;
    code: string;
    name: string;
    services?: StaffTeamService[];
};

export type StaffUser = {
    id: number;
    name: string;
    email: string;
};

export type Staff = {
    id: string;
    position_id: string;
    user_id?: number | null;
    name: string;
    email: string;
    phone: string | null;
    is_active: boolean;
    position?: Position | null;
    services?: Service[];
    user?: StaffUser | null;
    has_user?: boolean;
    resolved_email?: string | null;
    calendar_ready?: boolean;
    teams?: StaffActiveTeam[];
    active_teams?: StaffActiveTeam[];
    created_at?: string;
    updated_at?: string;
};

export type StaffSummary = {
    total_staff: number;
    active_staff: number;
    connected_accounts: number;
    total_teams: number;
};

export type StaffFilters = {
    search?: string;
    position_id?: string;
    sort_by?: string;
    sort_direction?: 'asc' | 'desc';
    is_active?: string;
};
