import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Star, Calendar } from 'lucide-react';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import type { Feedback } from '@/types';

type Props = {
    feedback: Feedback;
};

export default function VisitorFeedbackShow({ feedback }: Props) {
    const formatDate = (iso: string) => {
        const d = new Date(iso);

        if (isNaN(d.getTime())) {
            return iso;
        }

        return d.toLocaleDateString('id-ID', {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        });
    };

    const renderStars = (rating: number) => (
        <span
            className="inline-flex items-center gap-1"
            aria-label={`Rating ${rating} dari 5`}
        >
            <span className="flex items-center gap-0.5" aria-hidden="true">
                {[1, 2, 3, 4, 5].map((star) => (
                    <Star
                        key={star}
                        className={`h-5 w-5 ${star <= rating ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground/30'}`}
                        strokeWidth={1.5}
                    />
                ))}
            </span>
            <span className="text-sm font-semibold text-muted-foreground">
                {rating}/5
            </span>
        </span>
    );

    return (
        <VisitorDashboardLayout>
            <Head title="Detail Feedback" />

            <div className="mx-auto flex w-full max-w-2xl min-w-0 flex-col p-3 sm:p-6 md:p-8">
                <div className="neo-subtle flex-1 rounded-2xl border border-border bg-card p-5 sm:rounded-3xl sm:p-6 md:p-8">
                    {/* Back button */}
                    <div className="relative mb-5 flex items-start">
                        <div className="relative z-10 -mt-1 -ml-2 shrink-0">
                            <Link
                                href="/feedback-saya"
                                className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex h-10 w-10 items-center justify-center rounded-full bg-card text-muted-foreground transition-all hover:text-primary focus:ring-2 focus:ring-ring focus:outline-none"
                                aria-label="Kembali ke Feedback"
                            >
                                <ArrowLeft className="h-4 w-4" />
                            </Link>
                        </div>
                        <div className="-ml-8 flex-1 space-y-1 pt-1 pr-2 text-center">
                            <h2 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                                Detail Feedback
                            </h2>
                        </div>
                    </div>

                    <div className="space-y-5">
                        {/* Rating */}
                        <div className="neo-sunken flex items-center justify-center gap-2 rounded-xl border border-amber-200 bg-amber-50 p-4">
                            {renderStars(feedback.rating)}
                        </div>

                        {/* Informasi Kunjungan */}
                        <div>
                            <h3 className="mb-4 text-sm font-semibold tracking-[0.05em] text-muted-foreground/70 uppercase">
                                Informasi Kunjungan
                            </h3>
                            <div className="space-y-3">
                                <div>
                                    <span className="text-xs font-semibold tracking-[0.03em] text-muted-foreground/50 uppercase">
                                        Layanan
                                    </span>
                                    <p className="mt-0.5 text-sm font-medium text-foreground">
                                        {feedback.visit?.service?.name ?? '-'}
                                    </p>
                                </div>
                                <div>
                                    <span className="text-xs font-semibold tracking-[0.03em] text-muted-foreground/50 uppercase">
                                        Pegawai
                                    </span>
                                    <p className="mt-0.5 text-sm font-medium text-foreground">
                                        {feedback.visit?.staff?.name ?? '-'}
                                    </p>
                                </div>
                                <div>
                                    <span className="text-xs font-semibold tracking-[0.03em] text-muted-foreground/50 uppercase">
                                        Tanggal Feedback
                                    </span>
                                    <p className="mt-0.5 flex items-center gap-2 text-sm font-medium text-foreground">
                                        <Calendar className="h-4 w-4 shrink-0 text-muted-foreground/50" />
                                        {formatDate(feedback.submitted_at)}
                                    </p>
                                </div>
                            </div>
                        </div>

                        {/* Komentar */}
                        <div className="border-t border-border pt-5">
                            <h3 className="mb-3 text-sm font-semibold tracking-[0.05em] text-muted-foreground/70 uppercase">
                                Komentar atau Saran
                            </h3>
                            {feedback.comment ? (
                                <div className="neo-sunken rounded-xl border border-border bg-card p-4">
                                    <p className="text-sm leading-relaxed whitespace-pre-wrap text-foreground">
                                        {feedback.comment}
                                    </p>
                                </div>
                            ) : (
                                <div className="neo-sunken rounded-xl border border-border bg-card p-4 text-center">
                                    <p className="text-sm text-muted-foreground/50">
                                        Tidak ada komentar.
                                    </p>
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </VisitorDashboardLayout>
    );
}

VisitorFeedbackShow.layout = null;
