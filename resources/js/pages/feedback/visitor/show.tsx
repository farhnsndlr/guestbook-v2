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
        if (isNaN(d.getTime())) return iso;
        return d.toLocaleDateString('id-ID', {
            weekday: 'long',
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        });
    };

    const renderStars = (rating: number) => (
        <span className="inline-flex items-center gap-1" aria-label={`Rating ${rating} dari 5`}>
            <span className="flex items-center gap-0.5" aria-hidden="true">
                {[1, 2, 3, 4, 5].map((star) => (
                    <Star
                        key={star}
                        className={`w-5 h-5 ${star <= rating ? 'fill-amber-400 text-amber-400' : 'text-gray-300'}`}
                        strokeWidth={1.5}
                    />
                ))}
            </span>
            <span className="text-sm font-semibold text-[#404751]">{rating}/5</span>
        </span>
    );

    return (
        <VisitorDashboardLayout>
            <Head title="Detail Feedback" />

            <div className="w-full min-w-0 max-w-2xl mx-auto flex flex-col p-3 sm:p-6 md:p-8">
                <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-5 sm:p-6 md:p-8 border border-white/40 flex-1">
                    {/* Back button */}
                    <div className="flex items-start mb-5 relative">
                        <div className="shrink-0 -ml-2 -mt-1 relative z-10">
                            <Link
                                href="/feedback"
                                className="inline-flex w-10 h-10 items-center justify-center rounded-full bg-[#f0f2f5] text-[#404751] hover:text-[#067ac1] neo-raised hover:shadow-neo-subtle active:neo-recessed transition-all focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30"
                                aria-label="Kembali ke Feedback"
                            >
                                <ArrowLeft className="w-4 h-4" />
                            </Link>
                        </div>
                        <div className="flex-1 space-y-1 pt-1 -ml-8 pr-2 text-center">
                            <h2 className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight">Detail Feedback</h2>
                        </div>
                    </div>

                    <div className="space-y-5">
                        {/* Rating */}
                        <div className="flex items-center justify-center gap-2 p-4 rounded-xl bg-amber-50 neo-sunken border border-amber-200">
                            {renderStars(feedback.rating)}
                        </div>

                        {/* Informasi Kunjungan */}
                        <div>
                            <h3 className="text-sm font-semibold text-[#404751]/70 uppercase tracking-[0.05em] mb-4">Informasi Kunjungan</h3>
                            <div className="space-y-3">
                                <div>
                                    <span className="text-xs font-semibold text-[#404751]/50 uppercase tracking-[0.03em]">Layanan</span>
                                    <p className="text-sm text-[#0d1c2e] font-medium mt-0.5">{feedback.visit?.service?.name ?? '-'}</p>
                                </div>
                                <div>
                                    <span className="text-xs font-semibold text-[#404751]/50 uppercase tracking-[0.03em]">Pegawai</span>
                                    <p className="text-sm text-[#0d1c2e] font-medium mt-0.5">{feedback.visit?.staff?.name ?? '-'}</p>
                                </div>
                                <div>
                                    <span className="text-xs font-semibold text-[#404751]/50 uppercase tracking-[0.03em]">Tanggal Feedback</span>
                                    <p className="text-sm text-[#0d1c2e] font-medium mt-0.5 flex items-center gap-2">
                                        <Calendar className="w-4 h-4 text-[#404751]/50 shrink-0" />
                                        {formatDate(feedback.submitted_at)}
                                    </p>
                                </div>
                            </div>
                        </div>

                        {/* Komentar */}
                        <div className="border-t border-white/40 pt-5">
                            <h3 className="text-sm font-semibold text-[#404751]/70 uppercase tracking-[0.05em] mb-3">Komentar atau Saran</h3>
                            {feedback.comment ? (
                                <div className="bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 p-4">
                                    <p className="text-sm text-[#0d1c2e] leading-relaxed whitespace-pre-wrap">{feedback.comment}</p>
                                </div>
                            ) : (
                                <div className="bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 p-4 text-center">
                                    <p className="text-sm text-[#404751]/50">Tidak ada komentar.</p>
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