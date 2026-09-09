import { router } from '@inertiajs/react';
import { BarChart3 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import ActivityTrendChart from '@/components/dashboard/analytics/activity-trend-chart';
import AnalyticsPeriodFilter from '@/components/dashboard/analytics/analytics-period-filter';
import FeedbackRatingCard from '@/components/dashboard/analytics/feedback-rating-card';
import PopularServicesChart from '@/components/dashboard/analytics/popular-services-chart';
import StaffRatingCard from '@/components/dashboard/analytics/staff-rating-card';
import type {
    AnalyticsPeriodPreset,
    DashboardAnalytics,
} from '@/types/analytics';

type Props = {
    analytics: DashboardAnalytics;
    role: 'admin' | 'front_office' | 'staff';
    activeDate: string;
};

export default function AnalyticsSection({
    analytics,
    role,
    activeDate,
}: Props) {
    const [loading, setLoading] = useState(false);

    const handlePeriodChange = ({
        start_date,
        end_date,
        preset,
    }: {
        start_date?: string;
        end_date?: string;
        preset?: AnalyticsPeriodPreset;
    }) => {
        setLoading(true);

        const params: Record<string, string> = {
            date: activeDate,
        };

        if (preset) {
            params.preset = preset;
        }

        if (start_date) {
            params.start_date = start_date;
        }

        if (end_date) {
            params.end_date = end_date;
        }

        router.get('/dashboard', params, {
            preserveState: true,
            preserveScroll: true,
            only: ['analytics'],
            onFinish: () => setLoading(false),
            onError: () => {
                setLoading(false);
                toast.error('Gagal memperbarui data analitik.');
            },
        });
    };

    const period = analytics.period;

    return (
        <section
            aria-labelledby="analytics-section-title"
            className="flex flex-col gap-4"
        >
            {/* Main Section Header with Period Filter */}
            <div className="neo-raised rounded-2xl border border-border bg-card p-4">
                <div className="flex flex-col gap-3">
                    <div className="flex items-center gap-2">
                        <span
                            className="neo-subtle flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-border bg-secondary text-primary"
                            aria-hidden="true"
                        >
                            <BarChart3 className="h-4 w-4" />
                        </span>
                        <div>
                            <h2
                                id="analytics-section-title"
                                className="text-base font-bold tracking-tight text-foreground sm:text-lg"
                            >
                                {role === 'staff'
                                    ? 'Insight & Analitik Saya'
                                    : role === 'front_office'
                                      ? 'Insight Layanan Terpopuler'
                                      : 'Insight & Analitik'}
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                {role === 'staff'
                                    ? 'Performa layanan, antrean, dan kepuasan pengunjung yang Anda tangani.'
                                    : role === 'front_office'
                                      ? 'Ringkasan aktivitas layanan teratas untuk membantu operasional meja resepsionis.'
                                      : 'Visualisasi layanan terpopuler, tren aktivitas, dan rating kepuasan pengunjung.'}
                            </p>
                        </div>
                    </div>

                    {/* Shared Filter Bar */}
                    <div className="border-t border-border/50 pt-3">
                        <AnalyticsPeriodFilter
                            period={period}
                            onPeriodChange={handlePeriodChange}
                        />
                    </div>
                </div>
            </div>

            {/* Role-based Visualization Area */}
            {role === 'admin' && (
                <div className="flex flex-col gap-4">
                    {/* Row 1: 2 main charts on desktop, 1-col on mobile */}
                    <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                        <PopularServicesChart
                            data={analytics.popular_services}
                            periodLabel={period.label}
                        />
                        <ActivityTrendChart
                            data={analytics.activity_trend}
                            grouping={period.grouping}
                        />
                    </div>

                    {/* Row 2: Feedback Rating Breakdown */}
                    <FeedbackRatingCard
                        summary={analytics.feedback_summary}
                        periodLabel={period.label}
                    />
                </div>
            )}

            {role === 'front_office' && (
                <div>
                    {/* Front Office gets simple, clean popular services chart */}
                    <PopularServicesChart
                        data={analytics.popular_services}
                        periodLabel={period.label}
                    />
                </div>
            )}

            {role === 'staff' && (
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    {/* Staff Personal Insight Card */}
                    <StaffRatingCard
                        insight={analytics.staff_insight}
                        periodLabel={period.label}
                    />

                    {/* Services handled by Staff */}
                    <PopularServicesChart
                        data={analytics.popular_services}
                        periodLabel={period.label}
                    />
                </div>
            )}
        </section>
    );
}
