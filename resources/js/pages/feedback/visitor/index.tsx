import { Head, Link, useForm } from '@inertiajs/react';
import { Star, MessageSquare, Calendar, User, CheckCircle } from 'lucide-react';
import { useState } from 'react';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import { Spinner } from '@/components/ui/spinner';
import { show } from '@/routes/feedback';
import type { Feedback, PaginatedData } from '@/types';

type EligibleVisit = {
    id: string;
    service_id: string;
    staff_id: string;
    completed_at: string;
    visit_status: string;
    service?: { id: string; name: string } | null;
    staff?: { id: string; name: string } | null;
};

type Props = {
    feedback: PaginatedData<Feedback>;
    eligibleVisits: EligibleVisit[];
    filters: { search?: string; sort_by?: string; sort_direction?: string };
};

const ratingLabels: Record<number, string> = {
    1: 'Sangat Tidak Puas',
    2: 'Tidak Puas',
    3: 'Cukup',
    4: 'Puas',
    5: 'Sangat Puas',
};

export default function VisitorFeedbackIndex({ feedback, eligibleVisits }: Props) {
    // ── State ──
    const [formVisit, setFormVisit] = useState<EligibleVisit | null>(null);
    const [formOpen, setFormOpen] = useState(false);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [successOpen, setSuccessOpen] = useState(false);
    const [hoverRating, setHoverRating] = useState(0);
    const [rating, setRating] = useState(0);
    const [comment, setComment] = useState('');
    const [clientError, setClientError] = useState('');

    const { data: formData, setData: setFormData, post, processing, errors, clearErrors } = useForm({
        rating: '',
        comment: '',
    });

    const formatDate = (iso: string) => {
        const d = new Date(iso);
        if (isNaN(d.getTime())) return iso;
        return d.toLocaleDateString('id-ID', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
    };

    const formatTime = (iso: string) => {
        const d = new Date(iso);
        if (isNaN(d.getTime())) return '';
        return d.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) + ' WIB';
    };

    const renderStars = (count: number) => (
        <div className="flex items-center gap-0.5" aria-label={`Rating ${count} dari 5`}>
            {[1, 2, 3, 4, 5].map((star) => (
                <Star
                    key={star}
                    className={`w-4 h-4 ${star <= count ? 'fill-amber-400 text-amber-400' : 'text-gray-300'}`}
                    strokeWidth={1.5}
                />
            ))}
        </div>
    );

    // ── Form Handlers ──

    const openForm = (visit: EligibleVisit) => {
        setFormVisit(visit);
        setRating(0);
        setHoverRating(0);
        setComment('');
        setClientError('');
        clearErrors();
        setFormData('rating', '');
        setFormData('comment', '');
        setFormOpen(true);
    };

    const closeForm = () => {
        if (processing) return;
        setFormOpen(false);
        setFormVisit(null);
    };

    const goToConfirm = () => {
        if (rating === 0) {
            setClientError('Silakan berikan penilaian.');
            return;
        }
        setClientError('');
        setConfirmOpen(true);
    };

    const handleSubmit = () => {
        if (!formVisit) return;
        setConfirmOpen(false);
        setFormData('rating', String(rating));
        setFormData('comment', comment);
        post(`/visits/${formVisit.id}/feedback`, {
            preserveScroll: true,
            onSuccess: () => {
                setFormOpen(false);
                setFormVisit(null);
                setSuccessOpen(true);
            },
        });
    };

    return (
        <VisitorDashboardLayout>
            <Head title="Feedback Pengunjung" />

            <div className="w-full h-full p-6 md:p-8 max-w-4xl mx-auto flex flex-col">
                <div className="mb-6 sm:mb-8">
                    <h1 className="text-2xl md:text-3xl font-bold text-[#0d1c2e] tracking-tight mb-2">
                        Feedback Pengunjung
                    </h1>
                    <p className="text-[#404751]">
                        Berikan penilaian dan saran Anda setelah kunjungan selesai.
                    </p>
                </div>

                <div className="flex flex-col gap-6 sm:gap-8">
                    {/* ── SECTION A: Feedback Saya ── */}
                    <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 border border-white/40">
                        <div className="mb-5">
                            <h2 className="text-lg font-bold text-[#0d1c2e] mb-1">Feedback Saya</h2>
                            <p className="text-sm text-[#404751]">Riwayat penilaian dan masukan yang telah Anda berikan.</p>
                        </div>

                        {(!feedback.data || feedback.data.length === 0) ? (
                            <div className="flex flex-col items-center text-center py-6">
                                <div className="w-14 h-14 sm:w-16 sm:h-16 rounded-full bg-[#f0f2f5] neo-sunken flex items-center justify-center border border-white/40 text-[#404751]/40 mb-3">
                                    <MessageSquare className="w-7 h-7 sm:w-8 sm:h-8" strokeWidth={1.5} />
                                </div>
                                <h3 className="text-base font-bold text-[#0d1c2e] mb-1">Belum Ada Feedback</h3>
                                <p className="text-sm text-[#404751] max-w-sm">
                                    Anda belum memberikan feedback untuk kunjungan yang telah selesai.
                                </p>
                            </div>
                        ) : (
                            <div className="grid gap-3">
                                {feedback.data.map((fb) => (
                                    <Link
                                        key={fb.id}
                                        href={show({ feedback: fb.id }).url}
                                        className="block bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 p-4 sm:p-5 hover:border-[#067ac1]/20 hover:shadow-neo-subtle transition-all group"
                                    >
                                        <div className="flex items-start justify-between gap-4">
                                            <div className="flex-1 min-w-0">
                                                {renderStars(fb.rating)}
                                                <h4 className="font-semibold text-[#0d1c2e] text-sm sm:text-base mt-2 mb-1">
                                                    {fb.visit?.service?.name ?? '-'}
                                                </h4>
                                                <div className="flex flex-col sm:flex-row sm:items-center gap-0.5 sm:gap-3 text-xs text-[#404751]/70">
                                                    <span className="flex items-center gap-1"><User className="w-3 h-3" />{fb.visit?.staff?.name ?? '-'}</span>
                                                    <span className="hidden sm:inline text-[#404751]/30">·</span>
                                                    <span className="flex items-center gap-1"><Calendar className="w-3 h-3" />{formatDate(fb.submitted_at)}</span>
                                                </div>
                                                {fb.comment && (
                                                    <p className="text-xs text-[#404751]/60 mt-1.5 line-clamp-2">{fb.comment}</p>
                                                )}
                                            </div>
                                            <div className="shrink-0 flex items-center text-[#404751]/30 group-hover:text-[#067ac1] transition-colors pt-1">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round">
                                                    <path d="m9 18 6-6-6-6"/>
                                                </svg>
                                            </div>
                                        </div>
                                    </Link>
                                ))}
                            </div>
                        )}

                        {feedback.data && feedback.data.length > 0 && feedback.last_page > 1 && (
                            <div className="flex items-center justify-center gap-1 mt-6">
                                {feedback.links?.map((link, i) => {
                                    if (!link.url) return (
                                        <span key={i} className="inline-flex items-center justify-center w-8 h-8 text-xs text-[#404751]/30 select-none" dangerouslySetInnerHTML={{ __html: link.label }} />
                                    );
                                    return (
                                        <Link
                                            key={i}
                                            href={link.url}
                                            className={`inline-flex items-center justify-center min-w-[2rem] h-8 px-2 text-xs rounded-lg transition-colors ${link.active ? 'bg-[#067ac1] text-white font-semibold' : 'text-[#404751] hover:bg-[#067ac1]/10'}`}
                                            dangerouslySetInnerHTML={{ __html: link.label }}
                                            preserveScroll
                                        />
                                    );
                                })}
                            </div>
                        )}
                    </div>

                    {/* ── SECTION B: Berikan Feedback ── */}
                    <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 border border-white/40">
                        <div className="mb-5">
                            <h2 className="text-lg font-bold text-[#0d1c2e] mb-1">Berikan Feedback</h2>
                            <p className="text-sm text-[#404751]">Bagikan pengalaman Anda setelah kunjungan selesai.</p>
                        </div>

                        {eligibleVisits.length === 0 ? (
                            <div className="flex flex-col items-center text-center py-6">
                                <div className="w-14 h-14 sm:w-16 sm:h-16 rounded-full bg-[#f0f2f5] neo-sunken flex items-center justify-center border border-white/40 text-[#404751]/40 mb-3">
                                    <CheckCircle className="w-7 h-7 sm:w-8 sm:h-8" strokeWidth={1.5} />
                                </div>
                                <h3 className="text-base font-bold text-[#0d1c2e] mb-1">Semua Kunjungan Sudah Dinilai</h3>
                                <p className="text-sm text-[#404751] max-w-sm">
                                    Belum ada kunjungan selesai yang menunggu feedback.
                                </p>
                            </div>
                        ) : (
                            <div className="grid gap-3">
                                {eligibleVisits.map((visit) => (
                                    <div
                                        key={visit.id}
                                        className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 p-4 sm:p-5"
                                    >
                                        <div className="flex-1 min-w-0">
                                            <h4 className="font-semibold text-[#0d1c2e] text-sm sm:text-base mb-1">
                                                {visit.service?.name ?? '-'}
                                            </h4>
                                            <div className="flex flex-col sm:flex-row sm:items-center gap-0.5 sm:gap-3 text-xs text-[#404751]/70">
                                                <span className="flex items-center gap-1"><User className="w-3 h-3" />{visit.staff?.name ?? '-'}</span>
                                                <span className="hidden sm:inline text-[#404751]/30">·</span>
                                                <span className="flex items-center gap-1"><Calendar className="w-3 h-3" />{formatDate(visit.completed_at)} · {formatTime(visit.completed_at)}</span>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => openForm(visit)}
                                            className="shrink-0 inline-flex items-center justify-center h-10 px-5 bg-[#067ac1] text-white neo-raised rounded-xl text-xs font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all"
                                        >
                                            Berikan Feedback
                                        </button>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                </div>
            </div>

            {/* ── Feedback Form Modal ── */}
            {formOpen && formVisit && (
                <div className="fixed inset-0 z-[60] flex items-center justify-center bg-[#0d1c2e]/40 p-4 sm:p-6 transition-opacity">
                    <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 max-w-md w-full border border-white/40 flex flex-col items-center text-center max-h-[90vh] overflow-y-auto">
                        <h3 className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight mb-2">
                            Bagaimana Pengalaman Kunjungan Anda?
                        </h3>
                        <p className="text-sm text-[#404751] leading-relaxed mb-6">
                            Berikan penilaian untuk membantu kami meningkatkan kualitas layanan.
                        </p>

                        {/* Visit context */}
                        <div className="w-full space-y-2 text-sm text-[#404751] mb-6 text-left bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 p-4">
                            <div className="flex justify-between"><span className="text-[#404751]/70">Layanan</span><span className="font-medium">{formVisit.service?.name ?? '-'}</span></div>
                            <div className="flex justify-between"><span className="text-[#404751]/70">Pegawai</span><span className="font-medium">{formVisit.staff?.name ?? '-'}</span></div>
                            <div className="flex justify-between"><span className="text-[#404751]/70">Tanggal</span><span className="font-medium">{formatDate(formVisit.completed_at)}</span></div>
                        </div>

                        {/* Rating */}
                        <div className="w-full mb-5">
                            <label className="text-xs font-semibold text-[#404751]/70 pl-1 mb-2 block text-left">
                                Penilaian <span className="text-red-400">*</span>
                            </label>
                            <div className="flex items-center justify-center gap-1.5 mb-2">
                                {[1, 2, 3, 4, 5].map((star) => (
                                    <button
                                        key={star}
                                        type="button"
                                        disabled={processing}
                                        onClick={() => { setRating(star); setClientError(''); }}
                                        onMouseEnter={() => setHoverRating(star)}
                                        onMouseLeave={() => setHoverRating(0)}
                                        className="p-1 focus:outline-none"
                                        aria-label={`Rating ${star}`}
                                    >
                                        <Star
                                            className={`w-8 h-8 sm:w-10 sm:h-10 transition-colors ${
                                                star <= (hoverRating || rating) ? 'fill-amber-400 text-amber-400' : 'text-gray-300'
                                            }`}
                                            strokeWidth={1.5}
                                        />
                                    </button>
                                ))}
                            </div>
                            {rating > 0 && (
                                <p className="text-xs font-medium text-amber-600">{ratingLabels[rating]}</p>
                            )}
                            {clientError && (
                                <p className="text-sm font-medium text-red-500 mt-2">{clientError}</p>
                            )}
                            {errors.rating && (
                                <p className="text-sm font-medium text-red-500 mt-2">{errors.rating}</p>
                            )}
                        </div>

                        {/* Comment */}
                        <div className="w-full mb-6 text-left">
                            <label htmlFor="fb-comment" className="text-xs font-semibold text-[#404751]/70 pl-1 mb-2 block">
                                Komentar atau Saran
                            </label>
                            <textarea
                                id="fb-comment"
                                rows={4}
                                value={comment}
                                onChange={(e) => setComment(e.target.value)}
                                disabled={processing}
                                maxLength={5000}
                                placeholder="Ceritakan pengalaman atau saran Anda (opsional)"
                                className="w-full bg-[#f0f2f5] neo-sunken rounded-xl border border-white/40 px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-[#067ac1]/20 transition-all resize-none"
                            />
                            <p className="text-[10px] text-[#404751]/40 text-right mt-1">
                                {comment.length} / 5000
                            </p>
                            {errors.comment && (
                                <p className="text-sm font-medium text-red-500 mt-1">
                                    {typeof errors.comment === 'string' && errors.comment.includes('5000') ? 'Komentar tidak boleh lebih dari 5000 karakter.' : errors.comment}
                                </p>
                            )}
                        </div>

                        {/* Buttons */}
                        <div className="flex gap-3 w-full">
                            <button
                                type="button"
                                onClick={closeForm}
                                disabled={processing}
                                className="flex-1 flex items-center justify-center h-[52px] px-4 bg-[#f0f2f5] text-[#404751] neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30 disabled:opacity-50"
                            >
                                Kembali
                            </button>
                            <button
                                type="button"
                                onClick={goToConfirm}
                                disabled={processing}
                                className="flex-1 flex items-center justify-center h-[52px] px-4 bg-[#067ac1] text-white rounded-xl shadow-sm text-sm tracking-[0.05em] font-semibold hover:bg-[#0568a5] active:scale-[0.98] transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30 disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                Kirim Feedback
                            </button>
                        </div>
                    </div>
                    <div className="absolute inset-0 -z-10" onClick={() => !processing && closeForm()} />
                </div>
            )}

            {/* ── Confirmation Modal ── */}
            {confirmOpen && formVisit && (
                <div className="fixed inset-0 z-[70] flex items-center justify-center bg-[#0d1c2e]/40 p-4 sm:p-6 transition-opacity">
                    <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 max-w-sm w-full border border-white/40 flex flex-col items-center text-center">
                        <h3 className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight mb-3">
                            Konfirmasi Feedback
                        </h3>
                        <p className="text-sm text-[#404751] leading-relaxed mb-6">
                            Pastikan penilaian dan masukan yang Anda berikan sudah sesuai.
                        </p>

                        <div className="w-full space-y-3 text-sm text-[#404751] mb-6 text-left">
                            <div className="flex justify-between border-b border-white/30 pb-2">
                                <span className="text-[#404751]/70">Rating</span>
                                <span className="flex items-center gap-0.5">
                                    {renderStars(rating)}
                                    <span className="ml-1 font-medium text-amber-600">{ratingLabels[rating]}</span>
                                </span>
                            </div>
                            {comment && (
                                <div className="border-b border-white/30 pb-2">
                                    <span className="text-[#404751]/70 block mb-1">Komentar</span>
                                    <p className="text-[#0d1c2e] whitespace-pre-wrap break-words">{comment}</p>
                                </div>
                            )}
                        </div>

                        <div className="flex gap-3 w-full">
                            <button
                                type="button"
                                onClick={() => setConfirmOpen(false)}
                                className="flex-1 flex items-center justify-center h-[52px] px-4 bg-[#f0f2f5] text-[#404751] neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30"
                            >
                                Kembali
                            </button>
                            <button
                                type="button"
                                onClick={handleSubmit}
                                disabled={processing}
                                className="flex-1 flex items-center justify-center gap-2 h-[52px] px-4 bg-[#067ac1] text-white rounded-xl shadow-sm text-sm tracking-[0.05em] font-semibold hover:bg-[#0568a5] active:scale-[0.98] transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30 disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                {processing && <Spinner className="w-4 h-4" />}
                                {processing ? 'Mengirim...' : 'Kirim Feedback'}
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* ── Success Modal ── */}
            {successOpen && (
                <div className="fixed inset-0 z-[70] flex items-center justify-center bg-[#0d1c2e]/40 p-4 sm:p-6 transition-opacity">
                    <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 max-w-sm w-full border border-white/40 flex flex-col items-center text-center">
                        <div className="w-16 h-16 sm:w-20 sm:h-20 mb-5 sm:mb-6 rounded-full bg-[#f0f2f5] neo-sunken flex items-center justify-center border border-white/20 text-[#067ac1]">
                            <CheckCircle className="w-8 h-8 sm:w-10 sm:h-10 opacity-90" strokeWidth={1.5} />
                        </div>
                        <h3 className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight mb-3">
                            Feedback Berhasil Dikirim
                        </h3>
                        <p className="text-sm text-[#404751] leading-relaxed mb-6">
                            Terima kasih atas penilaian dan masukan Anda. Feedback Anda telah berhasil dicatat.
                        </p>
                        <button
                            type="button"
                            onClick={() => setSuccessOpen(false)}
                            className="w-full flex items-center justify-center gap-2 h-[52px] px-6 bg-[#067ac1] text-white rounded-xl shadow-sm text-sm tracking-[0.05em] font-semibold hover:bg-[#0568a5] active:scale-[0.98] transition-all duration-200"
                        >
                            Baik, Saya Mengerti
                        </button>
                    </div>
                </div>
            )}
        </VisitorDashboardLayout>
    );
}

VisitorFeedbackIndex.layout = null;