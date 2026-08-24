import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { useEmailValidation } from '@/hooks/use-email-validation';
import { CheckCircle, Mail } from 'lucide-react';
import TextLink from '@/components/text-link';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    const { data, setData, post, processing, errors, clearErrors } = useForm({
        email: '',
    });

    const [emailFocused, setEmailFocused] = useState(false);
    const { emailError, isEmailValid, setEmailTouched } = useEmailValidation(data.email, errors.email);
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
            preserveScroll: true
        });
    };

    return (
        <>
            <Head title="Lupa Kata Sandi" />

            {/* Custom Neumorphic Success Modal */}
            {showModal && (
                <div className="fixed inset-0 z-50 flex items-center justify-center bg-foreground/40 backdrop-blur-sm p-4 sm:p-6 transition-opacity animate-in fade-in duration-200">
                    <div className="bg-card neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 max-w-md w-full border border-border shadow-xl flex flex-col items-center text-center animate-in zoom-in-95 duration-200">
                        <div className="w-16 h-16 sm:w-20 sm:h-20 mb-5 sm:mb-6 rounded-full bg-card neo-sunken flex items-center justify-center border border-border text-primary">
                            <Mail className="w-8 h-8 sm:w-10 sm:h-10 opacity-90" strokeWidth={1.5} />
                        </div>
                        
                        <h3 className="text-xl sm:text-2xl font-bold text-foreground tracking-tight mb-3">
                            Email Berhasil Dikirim
                        </h3>
                        
                        <p className="text-sm text-muted-foreground leading-relaxed mb-8 max-w-[320px]">
                            Jika alamat email Anda terdaftar, tautan untuk mengatur ulang kata sandi telah dikirim ke email tersebut. Silakan periksa kotak masuk Anda. Jika belum menemukan email, periksa juga folder Spam atau Junk.
                        </p>

                        <TextLink 
                            href={login()}
                            className="w-full flex items-center justify-center gap-2 h-[52px] px-6 bg-primary text-primary-foreground neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:bg-primary/90 hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-ring"
                        >
                            Baik, Saya Mengerti
                        </TextLink>
                    </div>
                </div>
            )}

            <form onSubmit={submit} className="flex flex-col gap-5 mt-2">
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
                            onBlur={() => { setEmailFocused(false); setEmailTouched(); }}
                            className={`peer w-full bg-card text-foreground neo-sunken rounded-xl border px-4 pb-2 pt-6 text-sm focus:outline-none focus:ring-2 focus:ring-ring transition-all ${emailError ? 'border-destructive focus:ring-destructive/20' : 'border-border'}`}
                            aria-invalid={emailError ? 'true' : 'false'}
                            aria-describedby={emailError ? 'email-error' : undefined}
                            disabled={processing}
                        />
                        <label
                            htmlFor="email"
                            className={`absolute left-4 transition-all duration-200 pointer-events-none ${
                                emailFocused || data.email
                                    ? 'top-2 text-[10px] text-muted-foreground/70 font-semibold'
                                    : 'top-3.5 text-sm text-muted-foreground/60'
                            }`}
                        >
                            Alamat Email
                        </label>
                    </div>
                    {emailError && (
                        <p id="email-error" className="text-sm font-medium text-destructive mt-1">
                            {emailError}
                        </p>
                    )}
                </div>

                <div className="mt-4 space-y-4">
                    <button
                        type="submit"
                        className="w-full flex items-center justify-center gap-2 h-[52px] px-6 bg-primary text-primary-foreground neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:bg-primary/90 hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 uppercase disabled:opacity-50 disabled:cursor-not-allowed"
                        tabIndex={2}
                        disabled={processing || !isEmailValid}
                        data-test="email-password-reset-link-button"
                    >
                        {processing && <Spinner className="w-4 h-4" />}
                        {processing ? 'MENGIRIM...' : 'KIRIM TAUTAN'}
                    </button>

                    <div className="text-center text-sm text-muted-foreground">
                        Atau, kembali ke{' '}
                        <TextLink href={login()} tabIndex={3} className="font-semibold text-primary hover:underline focus:outline-none focus:ring-2 focus:ring-ring rounded-sm px-1 py-0.5">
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
    description: 'Masukkan alamat email Anda untuk mendapatkan tautan pengaturan ulang kata sandi.',
};
