import type { Position, Service } from '@/types';

export type Staff = {
    id: string;
    position_id: string;
    user_id: number | null;
    name: string;
    email: string;
    phone: string | null;
    is_active: boolean;
    position?: Position | null;
    services?: Service[];
    created_at: string;
    updated_at: string;
};

export type StaffFilters = {
    search?: string;
    position_id?: string;
    sort_by?: string;
    sort_direction?: 'asc' | 'desc';
    is_active?: string;
};
