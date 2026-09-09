import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    CheckCircle2,
    Clock,
    MessageSquare,
    Send,
    Star,
} from 'lucide-react';
import React, { useRef, useState } from 'react';
import { Spinner } from '@/components/ui/spinner';
import { onRatingKey } from '@/lib/rating';

type Props = {
    token: string;
    status: 'ready' | 'already_submitted' | 'not_completed';
    visit: {
        service_name: string;
        staff_name: string;
        completed_at_formatted: string | null;
        visit_status: string;
    };
    existingFeedback?: {
        rating: number;
        comment: string | null;
        submitted_at_formatted: string | null;
    } | null;
};

const ratingLabels: Record<number, string> = {
    1: 'Sangat Tidak Puas',
    2: 'Tidak Puas',
    3: 'Cukup',
    4: 'Puas',
    5: 'Sangat Puas',
};

export default function PublicFeedback({
    token,
    status,
    visit,
    existingFeedback,
}: Props) {
    const { flash } = usePage<{
        flash?: { success?: string; error?: string };
    }>().props;
    const [rating, setRating] = useState<number>(0);
    const [hoverRating, setHoverRating] = useState<number>(0);
    const [comment, setComment] = useState<string>('');
    const [clientError, setClientError] = useState<string>('');
    const ratingRef = useRef<HTMLDivElement>(null);

    const { data, setData, post, processing, errors } = useForm({
        rating: 0,
        comment: '',
    });

    const setRatingValue = (val: number) => {
        setRating(val);
        setData('rating', val);
        setClientError('');
    };

    const handleCommentChange = (e: React.ChangeEvent<HTMLTextAreaElement>) => {
        setComment(e.target.value);
        setData('comment', e.target.value);
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        if (rating === 0 && data.rating === 0) {
            setClientError('Silakan pilih penilaian rating (1-5 bintang).');

            return;
        }

        post(`/feedback/${token}`, {
            preserveScroll: true,
        });
    };

    const isSuccess = status === 'already_submitted' || Boolean(flash?.success);

    return (
        <div className="relative min-h-svh w-full overflow-x-hidden bg-[#e0e5ec] text-[#2d3748] selection:bg-primary/20 selection:text-primary">
            <Head title="Feedback Layanan - Direktorat Sumber Daya" />

            {/* Background Aesthetic Shapes */}
            <div
                className="fixed -top-24 -left-24 h-96 w-96 rounded-full bg-primary/5 blur-3xl"
                aria-hidden="true"
            />
            <div
                className="fixed -right-24 -bottom-24 h-96 w-96 rounded-full bg-primary/5 blur-3xl"
                aria-hidden="true"
            />

            <div className="relative z-10 mx-auto flex min-h-svh w-full max-w-xl flex-col justify-between px-4 py-6 sm:px-6 sm:py-10">
                {/* Header Branding */}
                <header className="mb-6 flex flex-col items-center text-center">
                    <Link
                        href="/"
                        className="group mb-3 flex items-center gap-3 rounded-full border border-white/60 bg-[#e0e5ec] p-2 pr-4 shadow-[5px_5px_10px_#b8bec7,-5px_-5px_10px_#ffffff] transition-all hover:scale-[1.02]"
                    >
                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#e0e5ec] p-1.5 shadow-[inset_2px_2px_4px_#b8bec7,inset_-2px_-2px_4px_#ffffff]">
                            <img
                                alt="Logo Kemdiktisaintek"
                                className="h-full w-full object-contain"
                                src="/logo-kemdiktisaintek.webp"
                            />
                        </div>
                        <div className="text-left">
                            <span className="block text-xs leading-tight font-bold tracking-tight text-primary">
                                Direktorat Sumber Daya
                            </span>
                            <span className="block text-[10px] text-[#4a5568]">
                                Portal Layanan Publik
                            </span>
                        </div>
                    </Link>
                    <h1 className="text-xl font-bold tracking-tight text-[#1a202c] sm:text-2xl">
                        Survei Kepuasan Layanan
                    </h1>
                    <p className="mt-1 text-xs text-[#4a5568] sm:text-sm">
                        Bantu kami meningkatkan mutu pelayanan dengan memberikan
                        penilaian Anda.
                    </p>
                </header>

                {/* Main Card */}
                <main className="flex-1">
                    <div className="overflow-hidden rounded-3xl border border-white/60 bg-[#e0e5ec] p-5 shadow-[8px_8px_16px_#b8bec7,-8px_-8px_16px_#ffffff] sm:p-8">
                        {/* Visit Context Banner */}
                        <div className="mb-6 rounded-2xl border border-white/40 bg-[#e0e5ec] p-4 shadow-[inset_3px_3px_6px_#b8bec7,inset_-3px_-3px_6px_#ffffff]">
                            <p className="text-[11px] font-semibold tracking-wider text-[#4a5568] uppercase">
                                Informasi Kunjungan
                            </p>
                            <h2 className="mt-1 text-base font-bold text-[#1a202c]">
                                {visit.service_name}
                            </h2>
                            <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-[#4a5568]">
                                {visit.staff_name && (
                                    <span>
                                        Petugas:{' '}
                                        <strong className="font-medium text-[#2d3748]">
                                            {visit.staff_name}
                                        </strong>
                                    </span>
                                )}
                                {visit.completed_at_formatted && (
                                    <>
                                        <span className="hidden text-black/20 sm:inline">
                                            •
                                        </span>
                                        <span>
                                            {visit.completed_at_formatted}
                                        </span>
                                    </>
                                )}
                            </div>
                        </div>

                        {/* State 1: Visit Not Completed */}
                        {status === 'not_completed' ? (
                            <div className="flex flex-col items-center py-6 text-center">
                                <div className="mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-[#e0e5ec] text-amber-600 shadow-[inset_3px_3px_6px_#b8bec7,inset_-3px_-3px_6px_#ffffff]">
                                    <Clock
                                        className="h-8 w-8"
                                        strokeWidth={1.5}
                                    />
                                </div>
                                <h3 className="text-base font-bold text-[#1a202c] sm:text-lg">
                                    Layanan Belum Selesai
                                </h3>
                                <p className="mt-2 max-w-sm text-xs text-[#4a5568] sm:text-sm">
                                    Feedback hanya dapat diberikan setelah sesi
                                    kunjungan diselesaikan oleh petugas layanan
                                    kami. Silakan coba kembali setelah layanan
                                    selesai.
                                </p>
                                <div className="mt-6 flex w-full justify-center">
                                    <Link
                                        href="/"
                                        className="inline-flex items-center justify-center gap-2 rounded-2xl border border-white/80 bg-[#e0e5ec] px-5 py-2.5 text-xs font-semibold text-[#2d3748] shadow-[4px_4px_8px_#b8bec7,-4px_-4px_8px_#ffffff] transition-all hover:text-primary hover:shadow-[6px_6px_12px_#b8bec7,-6px_-6px_12px_#ffffff] active:shadow-[inset_2px_2px_4px_#b8bec7,inset_-2px_-2px_4px_#ffffff] sm:text-sm"
                                    >
                                        <ArrowLeft className="h-4 w-4" />
                                        <span>Kembali ke Beranda</span>
                                    </Link>
                                </div>
                            </div>
                        ) : isSuccess ? (
                            /* State 2: Already Submitted / Success State */
                            <div className="flex flex-col items-center py-6 text-center">
                                <div className="mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-[#e0e5ec] text-emerald-600 shadow-[inset_3px_3px_6px_#b8bec7,inset_-3px_-3px_6px_#ffffff]">
                                    <CheckCircle2
                                        className="h-8 w-8"
                                        strokeWidth={1.5}
                                    />
                                </div>
                                <h3 className="text-base font-bold text-[#1a202c] sm:text-lg">
                                    Feedback Berhasil Dicatat
                                </h3>
                                <p className="mt-2 max-w-sm text-xs leading-relaxed text-[#4a5568] sm:text-sm">
                                    Terima kasih atas masukan Anda. Penilaian
                                    Anda sangat berarti untuk membantu kami
                                    terus meningkatkan kualitas pelayanan.
                                </p>

                                {existingFeedback && (
                                    <div className="mt-6 w-full rounded-2xl border border-white/50 bg-[#e0e5ec] p-4 text-left shadow-[inset_2px_2px_4px_#b8bec7,inset_-2px_-2px_4px_#ffffff]">
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs font-semibold text-[#4a5568]">
                                                Penilaian Anda:
                                            </span>
                                            <div className="flex items-center gap-1">
                                                {[1, 2, 3, 4, 5].map((s) => (
                                                    <Star
                                                        key={s}
                                                        className={`h-4 w-4 ${s <= existingFeedback.rating ? 'fill-amber-400 text-amber-400' : 'text-gray-300'}`}
                                                    />
                                                ))}
                                                <span className="ml-1 text-xs font-bold text-[#2d3748]">
                                                    {existingFeedback.rating}/5
                                                </span>
                                            </div>
                                        </div>
                                        {existingFeedback.comment && (
                                            <p className="mt-2 text-xs text-[#4a5568] italic">
                                                "{existingFeedback.comment}"
                                            </p>
                                        )}
                                        {existingFeedback.submitted_at_formatted && (
                                            <p className="mt-2 text-[10px] text-[#718096]">
                                                Dikirim pada{' '}
                                                {
                                                    existingFeedback.submitted_at_formatted
                                                }
                                            </p>
                                        )}
                                    </div>
                                )}

                                <div className="mt-8 flex w-full justify-center">
                                    <Link
                                        href="/"
                                        className="inline-flex items-center justify-center gap-2 rounded-2xl border border-white/80 bg-[#e0e5ec] px-6 py-3 text-xs font-semibold text-[#2d3748] shadow-[4px_4px_8px_#b8bec7,-4px_-4px_8px_#ffffff] transition-all hover:text-primary hover:shadow-[6px_6px_12px_#b8bec7,-6px_-6px_12px_#ffffff] active:shadow-[inset_2px_2px_4px_#b8bec7,inset_-2px_-2px_4px_#ffffff] sm:text-sm"
                                    >
                                        <ArrowLeft className="h-4 w-4" />
                                        <span>Kembali ke Beranda</span>
                                    </Link>
                                </div>
                            </div>
                        ) : (
                            /* State 3: Ready for Submission */
                            <form onSubmit={handleSubmit} className="space-y-6">
                                {flash?.error && (
                                    <div className="flex items-center gap-2 rounded-xl bg-destructive/10 p-3 text-xs font-medium text-destructive">
                                        <AlertCircle className="h-4 w-4 shrink-0" />
                                        <span>{flash.error}</span>
                                    </div>
                                )}

                                {/* Star Rating Section */}
                                <div className="text-center">
                                    <label
                                        id="rating-label"
                                        className="mb-3 block text-sm font-bold text-[#1a202c]"
                                    >
                                        Bagaimana penilaian Anda terhadap
                                        layanan kami?{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </label>
                                    <div
                                        ref={ratingRef}
                                        role="slider"
                                        aria-labelledby="rating-label"
                                        aria-valuemin={1}
                                        aria-valuemax={5}
                                        aria-valuenow={rating}
                                        aria-valuetext={
                                            rating > 0
                                                ? `${rating} dari 5 bintang, ${ratingLabels[rating]}`
                                                : 'Belum memilih'
                                        }
                                        tabIndex={processing ? -1 : 0}
                                        aria-disabled={processing}
                                        onKeyDown={(e) =>
                                            onRatingKey(
                                                e.key,
                                                rating,
                                                setRatingValue,
                                            )
                                        }
                                        className="flex items-center justify-center gap-2 rounded-2xl py-2 focus:ring-2 focus:ring-primary/40 focus:ring-offset-2 focus:ring-offset-[#e0e5ec] focus:outline-none"
                                    >
                                        {[1, 2, 3, 4, 5].map((star) => (
                                            <button
                                                key={star}
                                                type="button"
                                                disabled={processing}
                                                onMouseEnter={() =>
                                                    setHoverRating(star)
                                                }
                                                onMouseLeave={() =>
                                                    setHoverRating(0)
                                                }
                                                onClick={() =>
                                                    setRatingValue(star)
                                                }
                                                aria-label={`Beri ${star} bintang (${ratingLabels[star]})`}
                                                className="group p-1 transition-transform hover:scale-110 focus:outline-none active:scale-95 disabled:cursor-not-allowed"
                                            >
                                                <Star
                                                    className={`h-9 w-9 transition-colors sm:h-11 sm:w-11 ${
                                                        star <=
                                                        (hoverRating || rating)
                                                            ? 'fill-amber-400 text-amber-400 drop-shadow-[0_2px_4px_rgba(245,158,11,0.3)]'
                                                            : 'text-[#b8bec7] group-hover:text-amber-200'
                                                    }`}
                                                    strokeWidth={1.5}
                                                />
                                            </button>
                                        ))}
                                    </div>
                                    <p className="mt-1 h-5 text-xs font-semibold text-amber-700 sm:text-sm">
                                        {(hoverRating || rating) > 0
                                            ? ratingLabels[
                                                  hoverRating || rating
                                              ]
                                            : ''}
                                    </p>
                                    {clientError && (
                                        <p className="mt-1 text-xs font-medium text-destructive">
                                            {clientError}
                                        </p>
                                    )}
                                    {errors.rating && (
                                        <p className="mt-1 text-xs font-medium text-destructive">
                                            {errors.rating}
                                        </p>
                                    )}
                                </div>

                                {/* Comments Field */}
                                <div>
                                    <label
                                        htmlFor="comment"
                                        className="mb-2 flex items-center justify-between text-xs font-bold text-[#1a202c]"
                                    >
                                        <span className="flex items-center gap-1.5">
                                            <MessageSquare className="h-3.5 w-3.5 text-primary" />
                                            Kritik, Saran, atau Masukan
                                        </span>
                                        <span className="text-[11px] font-normal text-[#4a5568]">
                                            (Opsional)
                                        </span>
                                    </label>
                                    <textarea
                                        id="comment"
                                        rows={4}
                                        value={data.comment}
                                        onChange={handleCommentChange}
                                        disabled={processing}
                                        maxLength={5000}
                                        placeholder="Ceritakan pengalaman Anda atau saran perbaikan untuk kami..."
                                        className="w-full resize-none rounded-2xl border border-white/50 bg-[#e0e5ec] p-4 text-xs text-[#1a202c] shadow-[inset_3px_3px_6px_#b8bec7,inset_-3px_-3px_6px_#ffffff] placeholder:text-[#4a5568] focus:border-primary/40 focus:ring-2 focus:ring-primary/20 focus:outline-none sm:text-sm"
                                    />
                                    <div className="mt-1 flex justify-between text-[10px] text-[#4a5568]">
                                        <span>Maksimal 5000 karakter</span>
                                        <span>{data.comment.length}/5000</span>
                                    </div>
                                    {errors.comment && (
                                        <p className="mt-1 text-xs font-medium text-destructive">
                                            {errors.comment}
                                        </p>
                                    )}
                                </div>

                                {/* Submit Button */}
                                <button
                                    type="submit"
                                    disabled={processing || rating === 0}
                                    className="flex h-12 w-full items-center justify-center gap-2 rounded-2xl border border-primary/20 bg-primary px-6 text-sm font-semibold tracking-wide text-primary-foreground shadow-[5px_5px_10px_#b8bec7,-5px_-5px_10px_#ffffff] transition-all hover:bg-primary/90 hover:shadow-[7px_7px_14px_#b8bec7,-7px_-7px_14px_#ffffff] active:shadow-[inset_2px_2px_5px_rgba(0,0,0,0.3)] disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    {processing ? (
                                        <>
                                            <Spinner className="h-4 w-4" />
                                            <span>Mengirimkan...</span>
                                        </>
                                    ) : (
                                        <>
                                            <Send className="h-4 w-4" />
                                            <span>Kirim Feedback</span>
                                        </>
                                    )}
                                </button>
                            </form>
                        )}
                    </div>
                </main>

                {/* Footer */}
                <footer className="mt-8 text-center text-[11px] text-[#4a5568]">
                    © {new Date().getFullYear()} Direktorat Sumber Daya •
                    Kemdiktisaintek RI
                </footer>
            </div>
        </div>
    );
}

PublicFeedback.layout = null;
