import { Head, Link, useForm } from '@inertiajs/react';
import {
    ChevronRight,
    Star,
    MessageSquare,
    Calendar,
    User,
    CheckCircle,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { Spinner } from '@/components/ui/spinner';
import VisitorConfirmModal from '@/components/visitor-confirm-modal';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import { onRatingKey } from '@/lib/rating';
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

type EligibleAppointment = {
    id: string;
    service_id: string;
    staff_id: string;
    completed_at: string;
    scheduled_at?: string;
    status: string;
    service?: { id: string; name: string } | null;
    staff?: { id: string; name: string } | null;
};

type Props = {
    feedback: PaginatedData<Feedback>;
    eligibleVisits: EligibleVisit[];
    eligibleAppointments?: EligibleAppointment[];
    filters: { search?: string; sort_by?: string; sort_direction?: string };
};

const ratingLabels: Record<number, string> = {
    1: 'Sangat Tidak Puas',
    2: 'Tidak Puas',
    3: 'Cukup',
    4: 'Puas',
    5: 'Sangat Puas',
};

export default function VisitorFeedbackIndex({
    feedback,
    eligibleVisits,
    eligibleAppointments = [],
}: Props) {
    // ── State ──
    const [formItem, setFormItem] = useState<{
        type: 'visit' | 'appointment';
        data: EligibleVisit | EligibleAppointment;
    } | null>(null);
    const [formOpen, setFormOpen] = useState(false);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [successOpen, setSuccessOpen] = useState(false);
    const [hoverRating, setHoverRating] = useState(0);
    const [rating, setRating] = useState(0);
    const [comment, setComment] = useState('');
    const [clientError, setClientError] = useState('');
    const ratingRef = useRef<HTMLDivElement>(null);

    const {
        data: formData,
        setData: setFormData,
        post,
        processing,
        errors,
        clearErrors,
    } = useForm({
        rating: '',
        comment: '',
    });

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

    const formatTime = (iso: string) => {
        const d = new Date(iso);

        if (isNaN(d.getTime())) {
return '';
}

        return (
            d.toLocaleTimeString('id-ID', {
                hour: '2-digit',
                minute: '2-digit',
            }) + ' WIB'
        );
    };

    const renderStars = (count: number) => (
        <span
            className="inline-flex items-center gap-1"
            aria-label={`Rating ${count} dari 5`}
        >
            <span className="flex items-center gap-0.5" aria-hidden="true">
                {[1, 2, 3, 4, 5].map((star) => (
                    <Star
                        key={star}
                        className={`h-4 w-4 ${star <= count ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground/30'}`}
                        strokeWidth={1.5}
                    />
                ))}
            </span>
            <span className="text-xs text-muted-foreground">{count}/5</span>
        </span>
    );

    // ── Form Handlers ──

    // ── Form Handlers ──

    const openForm = (
        type: 'visit' | 'appointment',
        item: EligibleVisit | EligibleAppointment,
    ) => {
        setFormItem({ type, data: item });
        setRating(0);
        setHoverRating(0);
        setComment('');
        setClientError('');
        clearErrors();
        setFormData('rating', '');
        setFormData('comment', '');
        setFormOpen(true);
    };

    const setRatingValue = (value: number) => {
        setRating(value);
        setClientError('');
    };

    const closeForm = () => {
        if (processing) {
return;
}

        setFormOpen(false);
        setFormItem(null);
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
        if (!formItem) {
return;
}

        setConfirmOpen(false);
        setFormData('rating', String(rating));
        setFormData('comment', comment);

        const endpoint =
            formItem.type === 'appointment'
                ? `/appointments/${formItem.data.id}/feedback`
                : `/visits/${formItem.data.id}/feedback`;

        post(endpoint, {
            preserveScroll: true,
            onSuccess: () => {
                setFormOpen(false);
                setFormItem(null);
                setSuccessOpen(true);
            },
        });
    };

    const totalEligible = eligibleVisits.length + eligibleAppointments.length;

    return (
        <VisitorDashboardLayout>
            <Head title="Feedback Pengunjung" />

            <div className="mx-auto flex w-full max-w-4xl min-w-0 flex-col p-3 sm:p-6 md:p-8">
                <div className="mb-6 sm:mb-8">
                    <h1 className="mb-2 text-xl font-bold tracking-tight text-foreground sm:text-2xl md:text-3xl">
                        Feedback Pengunjung
                    </h1>
                    <p className="text-muted-foreground">
                        Berikan penilaian dan saran Anda setelah kunjungan atau
                        janji temu selesai.
                    </p>
                </div>

                <div className="flex flex-col gap-6 sm:gap-8">
                    {/* ── SECTION A: Feedback Saya ── */}
                    <div className="neo-raised rounded-2xl border border-border bg-card p-6 sm:rounded-3xl sm:p-8">
                        <div className="mb-5">
                            <h2 className="mb-1 text-lg font-bold text-foreground">
                                Feedback Saya
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Riwayat penilaian dan masukan yang telah Anda
                                berikan.
                            </p>
                        </div>

                        {!feedback.data || feedback.data.length === 0 ? (
                            <div className="flex flex-col items-center py-6 text-center">
                                <div className="neo-sunken mb-3 flex h-14 w-14 items-center justify-center rounded-full border border-border bg-card text-muted-foreground/40 sm:h-16 sm:w-16">
                                    <MessageSquare
                                        className="h-7 w-7 sm:h-8 sm:w-8"
                                        strokeWidth={1.5}
                                    />
                                </div>
                                <h3 className="mb-1 text-base font-bold text-foreground">
                                    Belum Ada Feedback
                                </h3>
                                <p className="max-w-sm text-sm text-muted-foreground">
                                    Anda belum memberikan feedback untuk layanan
                                    yang telah selesai.
                                </p>
                            </div>
                        ) : (
                            <div className="grid gap-3">
                                {feedback.data.map((fb) => {
                                    const serviceName =
                                        fb.visit?.service?.name ??
                                        fb.appointment?.service?.name ??
                                        '-';
                                    const staffName =
                                        fb.visit?.staff?.name ??
                                        fb.appointment?.staff?.name ??
                                        '-';
                                    const isAppt = !!fb.appointment_id;

                                    return (
                                        <Link
                                            key={fb.id}
                                            href={show({ feedback: fb.id }).url}
                                            className="neo-sunken hover:shadow-neo-subtle group block rounded-xl border border-border bg-card p-4 transition-all hover:border-primary/20 sm:p-5"
                                        >
                                            <div className="flex items-start justify-between gap-4">
                                                <div className="min-w-0 flex-1">
                                                    <div className="flex items-center gap-2">
                                                        {renderStars(fb.rating)}
                                                        <span className="rounded-md bg-muted px-1.5 py-0.5 text-[10px] font-semibold text-muted-foreground">
                                                            {isAppt
                                                                ? 'Janji Temu'
                                                                : 'Kunjungan Langsung'}
                                                        </span>
                                                    </div>
                                                    <h4 className="mt-2 mb-1 text-sm font-semibold text-foreground sm:text-base">
                                                        {serviceName}
                                                    </h4>
                                                    <div className="flex flex-col gap-0.5 text-xs text-muted-foreground/70 sm:flex-row sm:items-center sm:gap-3">
                                                        <span className="flex items-center gap-1">
                                                            <User className="h-3 w-3" />
                                                            {staffName}
                                                        </span>
                                                        <span className="hidden text-muted-foreground/30 sm:inline">
                                                            ·
                                                        </span>
                                                        <span className="flex items-center gap-1">
                                                            <Calendar className="h-3 w-3" />
                                                            {formatDate(
                                                                fb.submitted_at,
                                                            )}
                                                        </span>
                                                    </div>
                                                    {fb.comment && (
                                                        <p className="mt-1.5 line-clamp-2 text-xs text-muted-foreground/60">
                                                            {fb.comment}
                                                        </p>
                                                    )}
                                                </div>
                                                <div className="flex shrink-0 items-center pt-1 text-muted-foreground/30 transition-colors group-hover:text-primary">
                                                    <ChevronRight className="h-4 w-4" />
                                                </div>
                                            </div>
                                        </Link>
                                    );
                                })}
                            </div>
                        )}

                        {feedback.data &&
                            feedback.data.length > 0 &&
                            feedback.last_page > 1 && (
                                <div className="mt-6 flex items-center justify-center gap-1">
                                    {feedback.links?.map((link, i) => {
                                        if (!link.url) {
return (
                                                <span
                                                    key={i}
                                                    className="inline-flex h-8 w-8 items-center justify-center text-xs text-muted-foreground/30 select-none"
                                                    dangerouslySetInnerHTML={{
                                                        __html: link.label,
                                                    }}
                                                />
                                            );
}

                                        return (
                                            <Link
                                                key={i}
                                                href={link.url}
                                                className={`inline-flex h-8 min-w-[2rem] items-center justify-center rounded-lg px-2 text-xs transition-colors ${link.active ? 'bg-primary font-semibold text-primary-foreground' : 'text-muted-foreground hover:bg-primary/10'}`}
                                                dangerouslySetInnerHTML={{
                                                    __html: link.label,
                                                }}
                                                preserveScroll
                                            />
                                        );
                                    })}
                                </div>
                            )}
                    </div>

                    {/* ── SECTION B: Berikan Feedback ── */}
                    <div className="neo-raised rounded-2xl border border-border bg-card p-6 sm:rounded-3xl sm:p-8">
                        <div className="mb-5">
                            <h2 className="mb-1 text-lg font-bold text-foreground">
                                Berikan Feedback
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Bagikan pengalaman Anda setelah kunjungan atau
                                janji temu selesai.
                            </p>
                        </div>

                        {totalEligible === 0 ? (
                            <div className="flex flex-col items-center py-6 text-center">
                                <div className="neo-sunken mb-3 flex h-14 w-14 items-center justify-center rounded-full border border-border bg-card text-muted-foreground/40 sm:h-16 sm:w-16">
                                    <CheckCircle
                                        className="h-7 w-7 sm:h-8 sm:w-8"
                                        strokeWidth={1.5}
                                    />
                                </div>
                                <h3 className="mb-1 text-base font-bold text-foreground">
                                    Semua Layanan Sudah Dinilai
                                </h3>
                                <p className="max-w-sm text-sm text-muted-foreground">
                                    Belum ada kunjungan atau janji temu selesai
                                    yang menunggu feedback.
                                </p>
                            </div>
                        ) : (
                            <div className="grid gap-3">
                                {eligibleAppointments.map((appt) => (
                                    <div
                                        key={`appt-${appt.id}`}
                                        className="neo-sunken flex flex-col justify-between gap-3 rounded-xl border border-emerald-300/60 bg-card p-4 sm:flex-row sm:items-center sm:p-5"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center gap-2">
                                                <span className="rounded-md bg-emerald-100 px-1.5 py-0.5 text-[10px] font-bold text-emerald-800 uppercase">
                                                    Janji Temu Selesai
                                                </span>
                                            </div>
                                            <h4 className="mt-1 mb-1 text-sm font-semibold text-foreground sm:text-base">
                                                {appt.service?.name ?? '-'}
                                            </h4>
                                            <div className="flex flex-col gap-0.5 text-xs text-muted-foreground/70 sm:flex-row sm:items-center sm:gap-3">
                                                <span className="flex items-center gap-1">
                                                    <User className="h-3 w-3" />
                                                    {appt.staff?.name ?? '-'}
                                                </span>
                                                <span className="hidden text-muted-foreground/30 sm:inline">
                                                    ·
                                                </span>
                                                <span className="flex items-center gap-1">
                                                    <Calendar className="h-3 w-3" />
                                                    {formatDate(
                                                        appt.completed_at,
                                                    )}{' '}
                                                    ·{' '}
                                                    {formatTime(
                                                        appt.completed_at,
                                                    )}
                                                </span>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                openForm('appointment', appt)
                                            }
                                            className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex h-10 shrink-0 items-center justify-center rounded-xl bg-emerald-600 px-5 text-xs font-semibold text-white transition-all hover:bg-emerald-700"
                                        >
                                            Berikan Feedback
                                        </button>
                                    </div>
                                ))}

                                {eligibleVisits.map((visit) => (
                                    <div
                                        key={`visit-${visit.id}`}
                                        className="neo-sunken flex flex-col justify-between gap-3 rounded-xl border border-border bg-card p-4 sm:flex-row sm:items-center sm:p-5"
                                    >
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center gap-2">
                                                <span className="rounded-md bg-blue-100 px-1.5 py-0.5 text-[10px] font-bold text-blue-800 uppercase">
                                                    Kunjungan Langsung
                                                </span>
                                            </div>
                                            <h4 className="mt-1 mb-1 text-sm font-semibold text-foreground sm:text-base">
                                                {visit.service?.name ?? '-'}
                                            </h4>
                                            <div className="flex flex-col gap-0.5 text-xs text-muted-foreground/70 sm:flex-row sm:items-center sm:gap-3">
                                                <span className="flex items-center gap-1">
                                                    <User className="h-3 w-3" />
                                                    {visit.staff?.name ?? '-'}
                                                </span>
                                                <span className="hidden text-muted-foreground/30 sm:inline">
                                                    ·
                                                </span>
                                                <span className="flex items-center gap-1">
                                                    <Calendar className="h-3 w-3" />
                                                    {formatDate(
                                                        visit.completed_at,
                                                    )}{' '}
                                                    ·{' '}
                                                    {formatTime(
                                                        visit.completed_at,
                                                    )}
                                                </span>
                                            </div>
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() =>
                                                openForm('visit', visit)
                                            }
                                            className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex h-10 shrink-0 items-center justify-center rounded-xl bg-primary px-5 text-xs font-semibold text-primary-foreground transition-all hover:bg-primary/90"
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
            <VisitorConfirmModal
                open={formOpen}
                onClose={closeForm}
                title="Bagaimana Pengalaman Layanan Anda?"
                description="Berikan penilaian untuk membantu kami meningkatkan kualitas layanan."
            >
                {/* Item context */}
                {formItem && (
                    <div className="neo-sunken mb-6 w-full space-y-2 rounded-xl border border-border bg-card p-4 text-left text-sm text-muted-foreground">
                        <div className="flex justify-between">
                            <span className="text-muted-foreground/70">
                                Tipe
                            </span>
                            <span className="font-medium text-foreground">
                                {formItem.type === 'appointment'
                                    ? 'Janji Temu'
                                    : 'Kunjungan Langsung'}
                            </span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground/70">
                                Layanan
                            </span>
                            <span className="font-medium text-foreground">
                                {formItem.data.service?.name ?? '-'}
                            </span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground/70">
                                Pegawai
                            </span>
                            <span className="font-medium text-foreground">
                                {formItem.data.staff?.name ?? '-'}
                            </span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-muted-foreground/70">
                                Tanggal Selesai
                            </span>
                            <span className="font-medium text-foreground">
                                {formItem.data.completed_at
                                    ? formatDate(formItem.data.completed_at)
                                    : '-'}
                            </span>
                        </div>
                    </div>
                )}

                {/* Rating (keyboard-accessible slider) */}
                <div className="mb-5 w-full">
                    <span
                        id="fb-rating-label"
                        className="mb-2 block pl-1 text-left text-xs font-semibold text-muted-foreground/70"
                    >
                        Penilaian <span className="text-destructive">*</span>
                    </span>
                    <div
                        ref={ratingRef}
                        role="slider"
                        aria-labelledby="fb-rating-label"
                        aria-valuemin={1}
                        aria-valuemax={5}
                        aria-valuenow={rating}
                        aria-valuetext={
                            rating > 0
                                ? `${rating} dari 5, ${ratingLabels[rating] ?? ''}`
                                : 'Belum dipilih'
                        }
                        tabIndex={processing ? -1 : 0}
                        aria-disabled={processing}
                        onKeyDown={(e) =>
                            onRatingKey(e.key, rating, setRatingValue)
                        }
                        onClick={() => ratingRef.current?.focus()}
                        className="mb-2 flex items-center justify-center gap-1.5 rounded-xl py-1 focus:ring-2 focus:ring-ring focus:outline-none"
                    >
                        {[1, 2, 3, 4, 5].map((star) => (
                            <Star
                                key={star}
                                onMouseEnter={() => setHoverRating(star)}
                                onMouseLeave={() => setHoverRating(0)}
                                onClick={() => setRatingValue(star)}
                                className={`h-8 w-8 transition-colors sm:h-10 sm:w-10 ${
                                    star <= (hoverRating || rating)
                                        ? 'fill-amber-400 text-amber-400'
                                        : 'text-muted-foreground/30'
                                }`}
                                strokeWidth={1.5}
                            />
                        ))}
                    </div>
                    <p className="min-h-4 text-xs font-medium text-amber-600">
                        {rating > 0 ? ratingLabels[rating] : ''}
                    </p>
                    {clientError && (
                        <p className="mt-2 text-sm font-medium text-destructive">
                            {clientError}
                        </p>
                    )}
                    {errors.rating && (
                        <p className="mt-2 text-sm font-medium text-destructive">
                            {errors.rating}
                        </p>
                    )}
                </div>

                {/* Comment */}
                <div className="mb-6 w-full text-left">
                    <label
                        htmlFor="fb-comment"
                        className="mb-2 block pl-1 text-xs font-semibold text-muted-foreground/70"
                    >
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
                        className="neo-sunken w-full resize-none rounded-xl border border-border bg-card px-4 py-3 text-sm text-foreground transition-all placeholder:text-muted-foreground/60 focus:ring-2 focus:ring-ring focus:outline-none"
                    />
                    <p className="mt-1 text-right text-xs text-muted-foreground/40">
                        {comment.length} / 5000
                    </p>
                    {errors.comment && (
                        <p className="mt-1 text-sm font-medium text-destructive">
                            {typeof errors.comment === 'string' &&
                            errors.comment.includes('5000')
                                ? 'Komentar tidak boleh lebih dari 5000 karakter.'
                                : errors.comment}
                        </p>
                    )}
                </div>
            </VisitorConfirmModal>

            {/* ── Confirmation Modal ── */}
            <VisitorConfirmModal
                open={confirmOpen}
                onClose={() => !processing && setConfirmOpen(false)}
                title="Konfirmasi Feedback"
                description="Pastikan penilaian dan masukan yang Anda berikan sudah sesuai."
                confirmLabel="Kirim Feedback"
                onConfirm={handleSubmit}
                processing={processing}
                processingLabel="Menyimpan feedback..."
            >
                <div className="mb-6 w-full space-y-3 text-left text-sm text-muted-foreground">
                    <div className="flex justify-between border-b border-border pb-2">
                        <span className="text-muted-foreground/70">Rating</span>
                        <span className="flex items-center gap-0.5">
                            {renderStars(rating)}
                            <span className="ml-1 font-medium text-amber-600">
                                {ratingLabels[rating]}
                            </span>
                        </span>
                    </div>
                    {comment && (
                        <div className="border-b border-border pb-2">
                            <span className="mb-1 block text-muted-foreground/70">
                                Komentar
                            </span>
                            <p className="break-words whitespace-pre-wrap text-foreground">
                                {comment}
                            </p>
                        </div>
                    )}
                </div>
            </VisitorConfirmModal>

            {/* ── Success Modal ── */}
            <VisitorConfirmModal
                open={successOpen}
                onClose={() => setSuccessOpen(false)}
                title="Feedback Berhasil Dikirim"
                description="Terima kasih atas penilaian dan masukan Anda. Feedback Anda telah berhasil dicatat."
                dismissOnly
                dismissLabel="Baik, Saya Mengerti"
                icon={
                    <CheckCircle
                        className="h-8 w-8 sm:h-10 sm:w-10"
                        strokeWidth={1.5}
                    />
                }
            />
        </VisitorDashboardLayout>
    );
}

VisitorFeedbackIndex.layout = null;
