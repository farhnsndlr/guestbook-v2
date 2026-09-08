import type { Appointment, Visit } from '@/types';

export type Feedback = {
    id: string;
    visit_id?: string | null;
    appointment_id?: string | null;
    rating: number;
    comment: string | null;
    submitted_at: string;
    visit?: Visit;
    appointment?: Appointment;
    created_at: string;
    updated_at: string;
};

export type FeedbackFilters = {
    search?: string;
    sort_by?: string;
    sort_direction?: 'asc' | 'desc';
    service_id?: string;
};

export type FeedbackRatingDistribution = {
    1: number;
    2: number;
    3: number;
    4: number;
    5: number;
};

export type FeedbackByTeam = {
    id?: string;
    team: string;
    name?: string;
    count: number;
    total_feedback?: number;
    average_rating: number;
    distribution?: FeedbackRatingDistribution;
};
