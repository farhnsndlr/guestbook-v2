import { Head, router, usePage } from '@inertiajs/react';
import { CalendarDays, CheckCircle2, AlertTriangle } from 'lucide-react';
import { useState } from 'react';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';

type Props = {
    enabled: boolean;
    configured: boolean;
    calendarId: string | null;
    timezone: string | null;
    connection: {
        status: 'connected' | 'disconnected';
        email: string;
        connectedBy: string | null;
        connectedAt: string | null;
        disconnectedAt: string | null;
        errorCode: string | null;
    } | null;
};

export default function GoogleCalendar({
    enabled,
    configured,
    calendarId,
    timezone,
    connection,
}: Props) {
    const flash = usePage<{ flash: { success?: string; error?: string } }>()
        .props.flash;
    const [confirming, setConfirming] = useState(false);
    const [processing, setProcessing] = useState(false);
    const connected = connection?.status === 'connected';

    const integrationStatus = !enabled || !configured
        ? 'Belum dikonfigurasi'
        : connected
          ? 'Terhubung'
          : connection
            ? 'Perlu Otentikasi Ulang'
            : 'Belum terhubung';

    const disconnect = () => {
        if (processing) {
            return;
        }

        setProcessing(true);
        router.delete('/settings/google-calendar', {
            preserveScroll: true,
            onFinish: () => {
                setProcessing(false);
                setConfirming(false);
            },
        });
    };

    return (
        <>
            <Head title="Integrasi Sistem" />

            <div className="space-y-4">
                {flash?.success && (
                    <Alert className="neo-subtle border-emerald-500/20 bg-emerald-50 text-emerald-800 dark:bg-emerald-950/20 dark:text-emerald-300">
                        <CheckCircle2 className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                        <AlertDescription>{flash.success}</AlertDescription>
                    </Alert>
                )}

                {flash?.error && (
                    <Alert variant="destructive" className="neo-subtle">
                        <AlertDescription>{flash.error}</AlertDescription>
                    </Alert>
                )}

                {!configured && enabled && (
                    <Alert className="neo-subtle border-amber-500/20 bg-amber-50 text-amber-800 dark:bg-amber-950/20 dark:text-amber-300">
                        <AlertTriangle className="h-4 w-4 text-amber-600 dark:text-amber-400" />
                        <AlertDescription>
                            Konfigurasi kredensial Google Calendar belum lengkap pada environment sistem.
                        </AlertDescription>
                    </Alert>
                )}

                <div className="neo-subtle rounded-xl border border-border bg-card p-5">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-border pb-3">
                        <div>
                            <h2 className="text-base font-semibold text-foreground">
                                Integrasi Kalender
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Sinkronisasi agenda jadwal janji temu ke kalender kerja kedinasan.
                            </p>
                        </div>
                        <span className="inline-flex items-center gap-1.5 rounded-full border border-border bg-muted/60 px-2.5 py-1 text-xs font-medium text-foreground">
                            <span
                                className={`size-2 rounded-full ${
                                    connected ? 'bg-emerald-500' : 'bg-slate-400'
                                }`}
                            />
                            {integrationStatus}
                        </span>
                    </div>

                    <div className="mt-4 grid gap-4 sm:grid-cols-2">
                        <div className="neo-sunken rounded-xl border border-border bg-card p-3.5 space-y-1">
                            <span className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                Penyedia Layanan (Provider)
                            </span>
                            <div className="flex items-center gap-2 pt-0.5">
                                <CalendarDays className="h-4 w-4 text-primary" />
                                <span className="text-sm font-semibold text-foreground">
                                    Google Calendar
                                </span>
                            </div>
                        </div>

                        <div className="neo-sunken rounded-xl border border-border bg-card p-3.5 space-y-1">
                            <span className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                Status Integrasi
                            </span>
                            <p className="text-sm font-medium text-foreground">
                                {integrationStatus}
                            </p>
                        </div>

                        <div className="neo-sunken rounded-xl border border-border bg-card p-3.5 space-y-1">
                            <span className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                Kalender
                            </span>
                            <p className="font-mono text-sm text-foreground">
                                {calendarId ?? 'primary'}
                            </p>
                        </div>

                        <div className="neo-sunken rounded-xl border border-border bg-card p-3.5 space-y-1">
                            <span className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                Zona Waktu
                            </span>
                            <p className="text-sm text-foreground">
                                {timezone ?? 'Asia/Jakarta'}
                            </p>
                        </div>

                        {connection && (
                            <>
                                <div className="neo-sunken rounded-xl border border-border bg-card p-3.5 space-y-1">
                                    <span className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                        Akun Terhubung
                                    </span>
                                    <p className="text-sm text-foreground">
                                        {connection.email}
                                    </p>
                                </div>

                                <div className="neo-sunken rounded-xl border border-border bg-card p-3.5 space-y-1">
                                    <span className="text-[11px] font-semibold uppercase tracking-wider text-muted-foreground">
                                        Dihubungkan Oleh
                                    </span>
                                    <p className="text-sm text-foreground">
                                        {connection.connectedBy ?? 'Sistem'}
                                    </p>
                                </div>

                                {connection.errorCode && (
                                    <div className="col-span-full neo-sunken rounded-xl border border-destructive/20 bg-destructive/5 p-3.5 space-y-1">
                                        <span className="text-[11px] font-semibold uppercase tracking-wider text-destructive">
                                            Kode Kesalahan
                                        </span>
                                        <p className="font-mono text-xs text-destructive">
                                            {connection.errorCode}
                                        </p>
                                    </div>
                                )}
                            </>
                        )}
                    </div>

                    <div className="mt-6 flex flex-wrap items-center gap-3 border-t border-border pt-4">
                        {connected ? (
                            <Button
                                variant="destructive"
                                size="sm"
                                disabled={processing}
                                onClick={() => setConfirming(true)}
                                className="neo-raised"
                            >
                                Cabut Akses
                            </Button>
                        ) : (
                            <Button
                                size="sm"
                                asChild={enabled && configured}
                                disabled={!enabled || !configured || processing}
                                className="neo-raised"
                            >
                                {enabled && configured ? (
                                    <a
                                        href="/settings/google-calendar/connect"
                                        onClick={() => setProcessing(true)}
                                    >
                                        {processing && <Spinner className="h-4 w-4 mr-2" />}Hubungkan Kalender
                                    </a>
                                ) : (
                                    <span>Hubungkan Kalender</span>
                                )}
                            </Button>
                        )}
                        <span className="text-xs text-muted-foreground">
                            Otorisasi diperlukan untuk mengizinkan aplikasi mengelola jadwal pertemuan.
                        </span>
                    </div>
                </div>
            </div>

            <ConfirmationDialog
                open={confirming}
                onOpenChange={setConfirming}
                title="Cabut Akses Integrasi Kalender?"
                description="Penggunaan kredensial akan segera dihentikan dan rahasia lokal dihapus. Acara kalender yang sudah terbentuk sebelumnya tidak akan dihapus dari Google Calendar."
                confirmText="Cabut Akses"
                cancelText="Batal"
                loading={processing}
                onConfirm={disconnect}
            />
        </>
    );
}
