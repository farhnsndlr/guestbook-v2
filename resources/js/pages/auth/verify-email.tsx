// Components
import { Form, Head } from '@inertiajs/react';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

export default function VerifyEmail({ status }: { status?: string }) {
    return (
        <>
            <Head title="Verifikasi Alamat Email" />

            {status === 'verification-link-sent' && (
                <div className="mb-4 rounded-xl border border-emerald-500/20 bg-emerald-500/10 p-3.5 text-center text-sm font-medium text-emerald-700 dark:text-emerald-400">
                    Tautan verifikasi baru telah dikirimkan ke alamat email yang
                    Anda gunakan saat pendaftaran.
                </div>
            )}

            <Form {...send.form()} className="space-y-6 text-center">
                {({ processing }) => (
                    <>
                        <div className="space-y-3">
                            <Button
                                disabled={processing}
                                variant="secondary"
                                className="h-11 w-full rounded-xl text-sm font-medium"
                            >
                                {processing && <Spinner />}
                                Kirim Ulang Email Verifikasi
                            </Button>

                            <p className="text-xs leading-relaxed text-muted-foreground">
                                Belum menerima email? Periksa juga folder Spam
                                atau Junk pada kotak masuk Anda.
                            </p>
                        </div>

                        <TextLink
                            href={logout()}
                            className="mx-auto block text-sm font-medium text-muted-foreground transition-colors hover:text-foreground"
                        >
                            Keluar
                        </TextLink>
                    </>
                )}
            </Form>
        </>
    );
}

VerifyEmail.layout = {
    title: 'Verifikasi Alamat Email',
    description:
        'Silakan verifikasi alamat email Anda dengan mengeklik tautan yang telah kami kirimkan melalui email.',
};
