import { Head, Link, useForm } from '@inertiajs/react';

import { Button } from '@/components/ui/button';

type Props = { token: string; expired: boolean; used: boolean };

export default function ConfirmVisitOwnership({ token, expired, used }: Props) {
    const form = useForm({});
    const unavailable = expired || used;

    return (
        <main className="flex min-h-dvh items-center justify-center bg-card p-4">
            <Head title="Konfirmasi Riwayat Kunjungan" />
            <section className="neo-subtle w-full max-w-md rounded-2xl bg-card p-6 text-center sm:p-8">
                <h1 className="text-xl font-bold text-foreground">Konfirmasi Riwayat Kunjungan</h1>
                <p className="mt-3 text-sm text-muted-foreground">Masuk menggunakan akun dengan email terverifikasi yang menerima tautan ini. Konfirmasi hanya memberi akses riwayat dan tidak mengubah pelayanan.</p>
                {unavailable ? (
                    <p className="neo-recessed mt-6 rounded-xl p-4 text-sm text-muted-foreground">{expired ? 'Tautan konfirmasi telah kedaluwarsa.' : 'Tautan konfirmasi telah digunakan.'}</p>
                ) : (
                    <Button className="neo-raised mt-6 w-full" disabled={form.processing} onClick={() => form.post(`/konfirmasi-riwayat/${token}`)}>{form.processing ? 'Memproses…' : 'Konfirmasi Kunjungan'}</Button>
                )}
                <Link href="/login" className="mt-4 inline-block text-sm font-semibold text-primary">Masuk ke akun</Link>
            </section>
        </main>
    );
}
