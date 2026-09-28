import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    CheckCircle2,
    Clock,
    Send,
    Star,
} from 'lucide-react';
import React, { useRef, useState } from 'react';
import { Spinner } from '@/components/ui/spinner';
import { onRatingKey } from '@/lib/rating';
import { cn } from '@/lib/utils';

type Props = {
    token: string;
    status: 'ready' | 'already_submitted' | 'not_completed';
    visit: {
        activity_type: 'Kunjungan Langsung' | 'Janji Temu';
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
    3: 'Cukup Puas',
    4: 'Puas',
    5: 'Sangat Puas',
};

function RatingStars({ rating }: { rating: number }) {
    return (
        <div
            className="flex items-center gap-1"
            aria-label={`${rating} dari 5 bintang`}
        >
            {[1, 2, 3, 4, 5].map((star) => (
                <Star
                    key={star}
                    className={cn(
                        'size-5',
                        star <= rating
                            ? 'fill-amber-400 text-amber-500'
                            : 'text-muted-foreground/30',
                    )}
                    aria-hidden="true"
                />
            ))}
            <span className="ml-1 text-sm font-semibold text-foreground">
                {rating}/5
            </span>
        </div>
    );
}

export default function PublicFeedback({
    token,
    status,
    visit,
    existingFeedback,
}: Props) {
    const { flash } = usePage<{
        flash?: { success?: string; error?: string };
    }>().props;
    const [rating, setRating] = useState(0);
    const [hoverRating, setHoverRating] = useState(0);
    const [clientError, setClientError] = useState('');
    const ratingRef = useRef<HTMLDivElement>(null);
    const { data, setData, post, processing, errors } = useForm({
        rating: 0,
        comment: '',
    });

    const setRatingValue = (value: number) => {
        setRating(value);
        setData('rating', value);
        setClientError('');
    };

    const handleSubmit = (event: React.FormEvent) => {
        event.preventDefault();

        if (rating === 0) {
            setClientError('Silakan pilih penilaian rating (1-5 bintang).');
            ratingRef.current?.focus();

            return;
        }

        post(`/feedback/${token}`, { preserveScroll: true });
    };

    const isSuccess = status === 'already_submitted' || Boolean(flash?.success);

    return (
        <div className="min-h-svh bg-background text-foreground">
            <Head title="Feedback Layanan - Direktorat Sumber Daya" />

            <div className="mx-auto flex min-h-svh w-full max-w-3xl flex-col px-4 py-6 sm:px-6 sm:py-8">
                <header className="mb-6">
                    <Link
                        href="/"
                        className="inline-flex items-center gap-3 rounded-lg focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    >
                        <img
                            alt="Logo Kemdiktisaintek"
                            className="size-10 shrink-0 object-contain"
                            src="/logo-kemdiktisaintek.webp"
                        />
                        <div>
                            <p className="text-sm font-semibold text-foreground">
                                Direktorat Sumber Daya
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Portal Layanan Publik
                            </p>
                        </div>
                    </Link>
                </header>

                <main className="flex-1">
                    <div className="mb-5">
                        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">
                            Survei Kepuasan Layanan
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Bantu kami meningkatkan mutu pelayanan dengan
                            memberikan penilaian Anda.
                        </p>
                    </div>

                    <section className="neo-subtle rounded-xl border border-border bg-card p-5 sm:p-6">
                        <div className="border-b border-border pb-5">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h2 className="text-sm font-semibold">
                                    Informasi Pertemuan
                                </h2>
                                <span className="rounded-full border border-border bg-muted px-2.5 py-1 text-xs font-medium text-muted-foreground">
                                    {visit.activity_type}
                                </span>
                            </div>
                            <dl className="mt-4 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <dt className="text-xs font-medium text-muted-foreground">
                                        Layanan
                                    </dt>
                                    <dd className="mt-1 text-sm font-medium">
                                        {visit.service_name}
                                    </dd>
                                </div>
                                <div>
                                    <dt className="text-xs font-medium text-muted-foreground">
                                        Pegawai
                                    </dt>
                                    <dd className="mt-1 text-sm font-medium">
                                        {visit.staff_name || '—'}
                                    </dd>
                                </div>
                                <div className="sm:col-span-2">
                                    <dt className="text-xs font-medium text-muted-foreground">
                                        Tanggal dan Waktu
                                    </dt>
                                    <dd className="mt-1 text-sm">
                                        {visit.completed_at_formatted || '—'}
                                    </dd>
                                </div>
                            </dl>
                        </div>

                        {status === 'not_completed' ? (
                            <div className="py-6 text-center">
                                <Clock
                                    className="mx-auto size-10 text-amber-600"
                                    strokeWidth={1.5}
                                    aria-hidden="true"
                                />
                                <h2 className="mt-3 text-lg font-semibold">
                                    Feedback Belum Tersedia
                                </h2>
                                <p className="mx-auto mt-2 max-w-md text-sm leading-relaxed text-muted-foreground">
                                    Feedback dapat diberikan setelah pertemuan
                                    diselesaikan oleh petugas layanan.
                                </p>
                                <Link
                                    href="/"
                                    className="mt-6 inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-border bg-card px-4 text-sm font-medium hover:bg-muted"
                                >
                                    <ArrowLeft
                                        className="size-4"
                                        aria-hidden="true"
                                    />{' '}
                                    Kembali ke Beranda
                                </Link>
                            </div>
                        ) : isSuccess ? (
                            <div className="py-6 text-center">
                                <CheckCircle2
                                    className="mx-auto size-10 text-emerald-600"
                                    strokeWidth={1.5}
                                    aria-hidden="true"
                                />
                                <h2 className="mt-3 text-lg font-semibold">
                                    Feedback Berhasil Dikirim
                                </h2>
                                <p className="mt-2 text-sm text-muted-foreground">
                                    Terima kasih atas penilaian dan masukan
                                    Anda.
                                </p>
                                {existingFeedback && (
                                    <div className="mx-auto mt-6 max-w-lg rounded-lg border border-border bg-muted/40 p-4 text-left">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="text-xs font-medium text-muted-foreground">
                                                Rating
                                            </span>
                                            <RatingStars
                                                rating={existingFeedback.rating}
                                            />
                                        </div>
                                        {existingFeedback.comment && (
                                            <p className="mt-3 text-sm leading-relaxed">
                                                {existingFeedback.comment}
                                            </p>
                                        )}
                                        {existingFeedback.submitted_at_formatted && (
                                            <p className="mt-2 text-xs text-muted-foreground">
                                                Dikirim{' '}
                                                {
                                                    existingFeedback.submitted_at_formatted
                                                }
                                            </p>
                                        )}
                                    </div>
                                )}
                                <Link
                                    href="/"
                                    className="mt-6 inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-border bg-card px-4 text-sm font-medium hover:bg-muted"
                                >
                                    <ArrowLeft
                                        className="size-4"
                                        aria-hidden="true"
                                    />{' '}
                                    Kembali ke Beranda
                                </Link>
                            </div>
                        ) : (
                            <form
                                onSubmit={handleSubmit}
                                className="space-y-6 pt-6"
                            >
                                {flash?.error && (
                                    <div
                                        role="alert"
                                        className="flex gap-2 rounded-lg border border-destructive/20 bg-destructive/5 p-3 text-sm text-destructive"
                                    >
                                        <AlertCircle
                                            className="mt-0.5 size-4 shrink-0"
                                            aria-hidden="true"
                                        />{' '}
                                        {flash.error}
                                    </div>
                                )}

                                <div>
                                    <label
                                        id="rating-label"
                                        className="block text-sm font-medium"
                                    >
                                        Bagaimana penilaian Anda terhadap
                                        layanan?{' '}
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
                                            rating
                                                ? `${rating} dari 5 bintang, ${ratingLabels[rating]}`
                                                : 'Belum memilih'
                                        }
                                        aria-disabled={processing}
                                        tabIndex={processing ? -1 : 0}
                                        onKeyDown={(event) =>
                                            onRatingKey(
                                                event.key,
                                                rating,
                                                setRatingValue,
                                            )
                                        }
                                        className="mt-3 flex w-fit items-center gap-1 rounded-lg focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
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
                                                className="rounded-md p-1.5 transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:cursor-not-allowed"
                                            >
                                                <Star
                                                    className={cn(
                                                        'size-8 transition-colors sm:size-9',
                                                        star <=
                                                            (hoverRating ||
                                                                rating)
                                                            ? 'fill-amber-400 text-amber-500'
                                                            : 'text-muted-foreground/35 hover:text-amber-400',
                                                    )}
                                                    strokeWidth={1.5}
                                                    aria-hidden="true"
                                                />
                                            </button>
                                        ))}
                                    </div>
                                    <p className="mt-2 min-h-5 text-sm text-muted-foreground">
                                        {ratingLabels[hoverRating || rating] ||
                                            'Pilih 1 sampai 5 bintang'}
                                    </p>
                                    {(clientError || errors.rating) && (
                                        <p className="mt-1 text-xs text-destructive">
                                            {clientError || errors.rating}
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <div className="flex items-center justify-between gap-3">
                                        <label
                                            htmlFor="comment"
                                            className="text-sm font-medium"
                                        >
                                            Kritik, Saran, atau Masukan
                                        </label>
                                        <span className="text-xs text-muted-foreground">
                                            Opsional
                                        </span>
                                    </div>
                                    <textarea
                                        id="comment"
                                        rows={5}
                                        value={data.comment}
                                        onChange={(event) =>
                                            setData(
                                                'comment',
                                                event.target.value,
                                            )
                                        }
                                        disabled={processing}
                                        maxLength={5000}
                                        placeholder="Ceritakan pengalaman Anda atau saran perbaikan untuk kami..."
                                        className="mt-2 w-full resize-y rounded-lg border border-input bg-background px-3 py-3 text-sm placeholder:text-muted-foreground focus:border-primary focus:ring-2 focus:ring-primary/15 focus:outline-none disabled:cursor-not-allowed disabled:opacity-60"
                                    />
                                    <div className="mt-1 flex justify-between gap-3 text-xs text-muted-foreground">
                                        <span>Maksimal 5000 karakter</span>
                                        <span>{data.comment.length}/5000</span>
                                    </div>
                                    {errors.comment && (
                                        <p className="mt-1 text-xs text-destructive">
                                            {errors.comment}
                                        </p>
                                    )}
                                </div>

                                <div className="flex flex-col-reverse gap-3 border-t border-border pt-5 sm:flex-row sm:justify-end">
                                    <Link
                                        href="/"
                                        className="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg border border-border bg-card px-4 text-sm font-medium hover:bg-muted"
                                    >
                                        <ArrowLeft
                                            className="size-4"
                                            aria-hidden="true"
                                        />{' '}
                                        Kembali
                                    </Link>
                                    <button
                                        type="submit"
                                        disabled={processing || rating === 0}
                                        className="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg bg-primary px-5 text-sm font-semibold text-primary-foreground hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        {processing ? (
                                            <Spinner className="size-4" />
                                        ) : (
                                            <Send
                                                className="size-4"
                                                aria-hidden="true"
                                            />
                                        )}
                                        {processing
                                            ? 'Mengirim...'
                                            : 'Kirim Feedback'}
                                    </button>
                                </div>
                            </form>
                        )}
                    </section>
                </main>

                <footer className="mt-6 text-center text-xs text-muted-foreground">
                    © {new Date().getFullYear()} Direktorat Sumber Daya ·
                    Kemdiktisaintek RI
                </footer>
            </div>
        </div>
    );
}

PublicFeedback.layout = null;
