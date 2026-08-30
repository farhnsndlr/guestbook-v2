import type { Visit } from '@/types';

export type Feedback = {
    id: string;
    visit_id: string;
    rating: number;
    comment: string | null;
    submitted_at: string;
    visit?: Visit;
    created_at: string;
    updated_at: string;
};

export type FeedbackFilters = {
    search?: string;
    sort_by?: string;
    sort_direction?: 'asc' | 'desc';
};

export type FeedbackByTeam = {
    team: string;
    count: number;
};
