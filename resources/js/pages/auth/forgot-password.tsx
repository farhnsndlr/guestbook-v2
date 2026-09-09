import { Head, useForm } from '@inertiajs/react';
import { CheckCircle, Mail } from 'lucide-react';
import { useState } from 'react';
import TextLink from '@/components/text-link';
import { Spinner } from '@/components/ui/spinner';
import { useEmailValidation } from '@/hooks/use-email-validation';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    const { data, setData, post, processing, errors, clearErrors } = useForm({
        email: '',
    });

    const [emailFocused, setEmailFocused] = useState(false);
    const { emailError, isEmailValid, setEmailTouched } = useEmailValidation(
        data.email,
        errors.email,
    );
    const [showModal, setShowModal] = useState(false);

    // Watch for success status to trigger modal
    if (status && !showModal && !processing) {
        setShowModal(true);
    }

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        if (!isEmailValid) {
            return;
        }

        clearErrors();

        post(email().url, {
            onSuccess: () => {
                setShowModal(true);
            },
            preserveScroll: true,
        });
    };

    return (
        <>
            <Head title="Lupa Kata Sandi" />

            {/* Custom Neumorphic Success Modal */}
            {showModal && (
                <div className="fixed inset-0 z-50 flex animate-in items-center justify-center bg-black/20 p-4 backdrop-blur-sm duration-200 ease-out fade-in-0 motion-reduce:animate-none motion-reduce:backdrop-blur-none sm:p-6">
                    <div className="flex w-full max-w-md animate-in flex-col items-center rounded-2xl border border-white/40 bg-card p-6 text-center shadow-[0_24px_64px_-28px_rgba(13,28,46,0.38),0_8px_24px_-16px_rgba(13,28,46,0.22)] duration-200 ease-out fade-in-0 slide-in-from-bottom-2 zoom-in-[0.97] motion-reduce:animate-none sm:rounded-3xl sm:p-8">
                        <div className="mb-5 flex h-16 w-16 items-center justify-center rounded-full border border-white/50 bg-card text-primary shadow-[inset_2px_2px_6px_rgba(209,217,230,0.7),inset_-2px_-2px_6px_rgba(255,255,255,0.55)] sm:mb-6 sm:h-20 sm:w-20">
                            <Mail
                                className="h-8 w-8 opacity-90 sm:h-10 sm:w-10"
                                strokeWidth={1.5}
                            />
                        </div>

                        <h3 className="mb-3 text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                            Email Berhasil Dikirim
                        </h3>

                        <p className="mb-8 max-w-[320px] text-sm leading-relaxed text-muted-foreground">
                            Jika alamat email Anda terdaftar, tautan untuk
                            mengatur ulang kata sandi telah dikirim ke email
                            tersebut. Silakan periksa kotak masuk Anda. Jika
                            belum menemukan email, periksa juga folder Spam atau
                            Junk.
                        </p>

                        <TextLink
                            href={login()}
                            className="flex h-[52px] w-full items-center justify-center gap-2 rounded-xl bg-primary px-6 text-sm font-semibold tracking-[0.05em] text-primary-foreground shadow-[0_6px_16px_-8px_rgba(6,122,193,0.55)] transition-all duration-200 hover:bg-primary/90 hover:shadow-[0_8px_18px_-9px_rgba(6,122,193,0.5)] focus:ring-2 focus:ring-ring focus:outline-none active:shadow-[inset_2px_2px_5px_rgba(4,82,130,0.4)]"
                        >
                            Baik, Saya Mengerti
                        </TextLink>
                    </div>
                </div>
            )}

            <form onSubmit={submit} className="mt-2 flex flex-col gap-5">
                <div className="grid gap-2">
                    <div className="relative">
                        <input
                            id="email"
                            type="email"
                            name="email"
                            required
                            autoFocus
                            tabIndex={1}
                            autoComplete="email"
                            value={data.email}
                            onChange={(e) => setData('email', e.target.value)}
                            onFocus={() => setEmailFocused(true)}
                            onBlur={() => {
                                setEmailFocused(false);
                                setEmailTouched();
                            }}
                            className={`peer neo-sunken w-full rounded-xl border bg-card px-4 pt-6 pb-2 text-sm text-foreground transition-all focus:ring-2 focus:ring-ring focus:outline-none ${emailError ? 'border-destructive focus:ring-destructive/20' : 'border-border'}`}
                            aria-invalid={emailError ? 'true' : 'false'}
                            aria-describedby={
                                emailError ? 'email-error' : undefined
                            }
                            disabled={processing}
                        />
                        <label
                            htmlFor="email"
                            className={`pointer-events-none absolute left-4 transition-all duration-200 ${
                                emailFocused || data.email
                                    ? 'top-2 text-[10px] font-semibold text-muted-foreground/70'
                                    : 'top-3.5 text-sm text-muted-foreground/60'
                            }`}
                        >
                            Alamat Email
                        </label>
                    </div>
                    {emailError && (
                        <p
                            id="email-error"
                            className="mt-1 text-sm font-medium text-destructive"
                        >
                            {emailError}
                        </p>
                    )}
                </div>

                <div className="mt-4 space-y-4">
                    <button
                        type="submit"
                        className="neo-raised hover:shadow-neo-subtle active:neo-recessed flex h-[52px] w-full items-center justify-center gap-2 rounded-xl bg-primary px-6 text-sm font-semibold tracking-[0.05em] text-primary-foreground uppercase transition-all duration-200 hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                        tabIndex={2}
                        disabled={processing || !isEmailValid}
                        data-test="email-password-reset-link-button"
                    >
                        {processing && <Spinner className="h-4 w-4" />}
                        {processing ? 'MENGIRIM...' : 'KIRIM TAUTAN'}
                    </button>

                    <div className="text-center text-sm text-muted-foreground">
                        Atau, kembali ke{' '}
                        <TextLink
                            href={login()}
                            tabIndex={3}
                            className="rounded-sm px-1 py-0.5 font-semibold text-primary hover:underline focus:ring-2 focus:ring-ring focus:outline-none"
                        >
                            Masuk
                        </TextLink>
                    </div>
                </div>
            </form>
        </>
    );
}

ForgotPassword.layout = {
    title: 'Lupa Kata Sandi',
    description:
        'Masukkan alamat email Anda untuk mendapatkan tautan pengaturan ulang kata sandi.',
};
