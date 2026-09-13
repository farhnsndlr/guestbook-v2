export type Visitor = {
    id: string;
    user_id: number | null;
    name: string;
    gender: string | null;
    phone: string;
    email: string | null;
    contact_email: string | null;
    address: string | null;
    identification_type: 'NIK' | 'NUPTK' | null;
    identification_number: string | null;
    institution_name: string | null;
    is_active: boolean;
    user?: {
        id: number;
        name: string;
        email: string;
    } | null;
    created_at: string;
    updated_at: string;
};

export type VisitorFilters = {
    search?: string;
    sort_by?: string;
    sort_direction?: 'asc' | 'desc';
    is_active?: string;
    start_date?: string;
    end_date?: string;
};
