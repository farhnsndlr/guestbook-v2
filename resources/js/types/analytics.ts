export type AnalyticsGrouping = 'day' | 'week' | 'month';

export type AnalyticsPeriodPreset =
    'today' | '7_days' | 'this_month' | '3_months' | 'this_year' | 'custom';

export type AnalyticsPeriod = {
    start_date: string;
    end_date: string;
    preset: AnalyticsPeriodPreset;
    grouping: AnalyticsGrouping;
    label: string;
};

export type PopularServiceItem = {
    service_id: string;
    service_name: string;
    service_code: string;
    direct_visits: number;
    appointments: number;
    total_activity: number;
};

export type ActivityTrendItem = {
    label: string;
    period_key: string;
    direct_visits: number;
    appointments: number;
    total: number;
};

export type ServiceRatingInsight = {
    name: string;
    average_rating: number;
    feedback_count: number;
};

export type FeedbackSummary = {
    average_rating: number | null;
    total_feedback: number;
    distribution: {
        1: number;
        2: number;
        3: number;
        4: number;
        5: number;
    };
    top_service: ServiceRatingInsight | null;
    attention_service: ServiceRatingInsight | null;
};

export type StaffInsight = {
    total_visits: number;
    total_appointments: number;
    total_activity: number;
    average_rating: number | null;
    feedback_count: number;
    distribution: {
        1: number;
        2: number;
        3: number;
        4: number;
        5: number;
    };
};

export type DashboardAnalytics = {
    period: AnalyticsPeriod;
    popular_services: PopularServiceItem[];
    activity_trend?: ActivityTrendItem[] | null;
    feedback_summary?: FeedbackSummary | null;
    staff_insight?: StaffInsight | null;
};
