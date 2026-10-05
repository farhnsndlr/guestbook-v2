import { Head, Link, router, usePage } from '@inertiajs/react';
import { CalendarDays } from 'lucide-react';
import { useState } from 'react';
import { ConfirmationDialog } from '@/components/confirmation-dialog';
import Heading from '@/components/heading';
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
    const status = !enabled
        ? 'Dinonaktifkan'
        : connected
          ? 'Terhubung'
          : connection
            ? 'Hubungkan kembali'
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
            <Head title="Google Calendar" />
            <div className="space-y-6">
                <Heading
                    variant="small"
                    title="Google Calendar"
                    description="Hubungkan akun organizer Google. Tahap ini hanya menyimpan otorisasi; sinkronisasi acara belum dijalankan."
                />
                {flash?.success && (
                    <Alert>
                        <AlertDescription>{flash.success}</AlertDescription>
                    </Alert>
                )}
                {flash?.error && (
                    <Alert variant="destructive">
                        <AlertDescription>{flash.error}</AlertDescription>
                    </Alert>
                )}
                {!configured && enabled && (
                    <Alert variant="destructive">
                        <AlertDescription>
                            Konfigurasi Google Calendar belum lengkap.
                        </AlertDescription>
                    </Alert>
                )}

                <div className="rounded-lg border p-5">
                    <div className="flex items-start gap-3">
                        <CalendarDays className="mt-0.5 h-5 w-5" />
                        <div className="flex-1 space-y-1">
                            <p className="font-medium">{status}</p>
                            <p className="text-sm text-muted-foreground">
                                Kalender: {calendarId ?? 'belum dikonfigurasi'}
                            </p>
                            <p className="text-sm text-muted-foreground">
                                Zona waktu: {timezone ?? 'belum dikonfigurasi'}
                            </p>
                            {connection && (
                                <>
                                    <p className="text-sm text-muted-foreground">
                                        {connection.email}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        Dihubungkan oleh{' '}
                                        {connection.connectedBy ??
                                            'pengguna yang tidak tersedia'}
                                    </p>
                                    {connection.errorCode && (
                                        <p className="text-sm text-destructive">
                                            Kode kesalahan:{' '}
                                            {connection.errorCode}
                                        </p>
                                    )}
                                </>
                            )}
                        </div>
                    </div>

                    <div className="mt-5 flex gap-2">
                        {connected && (
                            <Button
                                variant="destructive"
                                disabled={processing}
                                onClick={() => setConfirming(true)}
                            >
                                Cabut akses
                            </Button>
                        )}
                        {!connected && (
                            <Button
                                asChild={enabled && configured}
                                disabled={!enabled || !configured || processing}
                            >
                                {enabled && configured ? (
                                    <Link
                                        href="/settings/google-calendar/connect"
                                        onStart={() => setProcessing(true)}
                                        onFinish={() => setProcessing(false)}
                                    >
                                        {processing && <Spinner />}Hubungkan
                                        Google Calendar
                                    </Link>
                                ) : (
                                    <span>Hubungkan Google Calendar</span>
                                )}
                            </Button>
                        )}
                    </div>
                </div>
            </div>
            <ConfirmationDialog
                open={confirming}
                onOpenChange={setConfirming}
                title="Cabut akses Google Calendar?"
                description="Penggunaan kredensial akan segera dihentikan dan rahasia lokal dihapus. Pencabutan akses Google tetap akan dicoba dan dapat memengaruhi grant lain untuk project Google Cloud yang sama. Kalender maupun acara yang sudah ada tidak dihapus."
                confirmText="Cabut akses"
                cancelText="Batal"
                loading={processing}
                onConfirm={disconnect}
            />
        </>
    );
}
