import { router } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Clock, User } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';

export interface LeadershipServiceAvailabilityData {
    active?: boolean;
    is_active?: boolean;
    status?: string;
    opened_at?: string | null;
    activated_at?: string | null;
    opened_by?: string | null;
    activated_by?: string | null;
    can_manage?: boolean;
}

interface Props {
    availability?: LeadershipServiceAvailabilityData | null;
    service?: LeadershipServiceAvailabilityData | null;
    leadership_service?: LeadershipServiceAvailabilityData | null;
    className?: string;
}

export function LeadershipServiceStatusCard({
    availability,
    service,
    leadership_service,
    className = '',
}: Props) {
    const data = leadership_service ?? service ?? availability;
    const [processing, setProcessing] = useState(false);

    if (!data) {
        return null;
    }

    const isActive = Boolean(data.active ?? data.is_active);
    const openedBy = data.opened_by ?? data.activated_by;
    const openedAt = data.opened_at ?? data.activated_at;
    const canManage = Boolean(data.can_manage);

    const handleOpen = () => {
        setProcessing(true);
        router.post(
            '/leadership-service/open',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Layanan Korespondensi Pimpinan berhasil dibuka.');
                },
                onError: (errors) => {
                    const firstError = Object.values(errors)[0];
                    toast.error(typeof firstError === 'string' ? firstError : 'Gagal membuka layanan.');
                },
                onFinish: () => setProcessing(false),
            },
        );
    };

    const handleClose = () => {
        setProcessing(true);
        router.post(
            '/leadership-service/close',
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Layanan Korespondensi Pimpinan berhasil ditutup.');
                },
                onError: (errors) => {
                    const firstError = Object.values(errors)[0];
                    toast.error(typeof firstError === 'string' ? firstError : 'Gagal menutup layanan.');
                },
                onFinish: () => setProcessing(false),
            },
        );
    };

    return (
        <section
            aria-label="Layanan Korespondensi Pimpinan"
            className={`neo-raised flex flex-col gap-4 rounded-xl border border-border bg-card p-4 sm:flex-row sm:items-center sm:justify-between ${className}`}
        >
            <div className="flex items-start sm:items-center gap-3">
                <span
                    className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border border-border ${
                        isActive
                            ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                            : 'bg-red-500/10 text-red-600 dark:text-red-400'
                    }`}
                >
                    {isActive ? (
                        <CheckCircle2 className="h-5 w-5" />
                    ) : (
                        <AlertCircle className="h-5 w-5" />
                    )}
                </span>
                <div className="space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="text-sm font-bold text-foreground">
                            Layanan Korespondensi Pimpinan
                        </h2>
                        <span
                            className={`inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-xs font-semibold ${
                                isActive
                                    ? 'border-emerald-500/30 bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                    : 'border-red-500/30 bg-red-500/15 text-red-600 dark:text-red-400'
                            }`}
                        >
                            <span
                                className={`h-1.5 w-1.5 rounded-full ${
                                    isActive ? 'bg-emerald-500' : 'bg-red-500'
                                }`}
                            />
                            {isActive ? 'Aktif' : 'Belum Aktif'}
                        </span>
                    </div>
                    <div className="text-xs text-muted-foreground">
                        {isActive ? (
                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                {openedBy && (
                                    <span className="flex items-center gap-1">
                                        <User className="h-3.5 w-3.5 text-muted-foreground" />
                                        Dibuka oleh: <strong className="font-medium text-foreground">{openedBy}</strong>
                                    </span>
                                )}
                                {openedAt && (
                                    <span className="flex items-center gap-1">
                                        <Clock className="h-3.5 w-3.5 text-muted-foreground" />
                                        Waktu buka: <strong className="font-medium text-foreground">{openedAt} WIB</strong>
                                    </span>
                                )}
                            </div>
                        ) : (
                            <span>Layanan belum aktif hari ini.</span>
                        )}
                    </div>
                </div>
            </div>

            {canManage && (
                <div className="flex items-center gap-2 sm:self-center">
                    {!isActive ? (
                        <Button
                            type="button"
                            size="sm"
                            onClick={handleOpen}
                            disabled={processing}
                            className="neo-raised text-xs font-semibold"
                        >
                            {processing ? 'Membuka...' : 'Buka Layanan'}
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            variant="destructive"
                            size="sm"
                            onClick={handleClose}
                            disabled={processing}
                            className="neo-subtle text-xs font-semibold"
                        >
                            {processing ? 'Menutup...' : 'Tutup Layanan'}
                        </Button>
                    )}
                </div>
            )}
        </section>
    );
}
