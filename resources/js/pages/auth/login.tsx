import { Head, useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useMemo, useState } from 'react';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Spinner } from '@/components/ui/spinner';
import { useEmailValidation } from '@/hooks/use-email-validation';
import { register } from '@/routes';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    const { data, setData, post, processing, errors, clearErrors } = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const [emailFocused, setEmailFocused] = useState(false);
    const { emailError, setEmailTouched } = useEmailValidation(data.email, errors.email);
    const [passwordFocused, setPasswordFocused] = useState(false);

    // Form validity for disabled button state
    const isFormValid = /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(data.email.trim()) && data.password !== '';

    const updateCredential = (field: 'email' | 'password', value: string) => {
        setData(field, value);
        clearErrors('email', 'password');
    };

    // Translate common backend errors to Indonesian while avoiding sensitive detail exposure
    const translatedErrors = useMemo(() => {
        const result: Record<string, string> = {};

        // Handle credential verification errors generically
        if (
            errors.email?.includes('These credentials do not match') ||
            errors.password?.includes('These credentials do not match') ||
            errors.email?.includes('The provided password') ||
            errors.password?.includes('The provided password') ||
            errors.email?.includes('Unauthenticated') ||
            errors.password?.includes('Unauthenticated') ||
            errors.email?.toLowerCase().includes('match') ||
            errors.password?.toLowerCase().includes('match')
        ) {
            result.general = 'Kombinasi email atau kata sandi tidak cocok. Silakan periksa kembali.';
        }

        // Handle Rate limiting
        if (errors.email?.includes('Too many login attempts') || errors.email?.includes('throttle')) {
            result.general = 'Percobaan masuk terlalu banyak. Silakan tunggu beberapa saat sebelum mencoba kembali.';
        }

        // Email errors handled by useEmailValidation hook, we just catch the general fallbacks
        if (errors.email && !result.general && emailError === errors.email) {
            // Unhandled email error
            result.general = 'Terjadi kendala saat memproses permintaan. Silakan coba lagi beberapa saat.';
        }

        if (errors.password && !result.general && errors.password.includes('required')) {
            result.password = 'Kata sandi wajib diisi.';
        } else if (errors.password && !result.general) {
            // Prevent exact password-specific errors from leaking
            if (!result.general) {
                result.general = 'Terjadi kendala saat memproses permintaan. Silakan coba lagi beberapa saat.';
            }
        }

        return result;
    }, [emailError, errors]);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();

        // Client-side validation before sending request
        if (!isFormValid) {
             return;
        }

        post(store().url);
    };

    return (
        <>
            <Head title="Masuk" />

            {translatedErrors.general && (
                <div className="mb-6 p-4 rounded-xl bg-red-50 text-red-600 text-sm border border-red-100 text-center font-medium shadow-sm">
                    {translatedErrors.general}
                </div>
            )}

            <form
                onSubmit={submit}
                className="flex flex-col gap-5"
            >
                <div className="grid gap-5">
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
                                onChange={(e) => updateCredential('email', e.target.value)}
                                onFocus={() => setEmailFocused(true)}
                                onBlur={() => {
                                    setEmailFocused(false);
                                    setEmailTouched();
                                }}
                                className={`peer w-full bg-card text-foreground neo-sunken rounded-xl border px-4 pb-2 pt-6 text-sm focus:outline-none focus:ring-2 focus:ring-ring transition-all ${emailError ? 'border-destructive focus:ring-destructive/20' : 'border-border'}`}
                                aria-invalid={emailError ? 'true' : 'false'}
                                aria-describedby={emailError ? 'email-error' : undefined}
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
                        {emailError && !translatedErrors.general && (
                            <p id="email-error" className="text-sm font-medium text-destructive mt-1">
                                {emailError}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-2">
                        <div className="relative">
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                tabIndex={2}
                                autoComplete="current-password"
                                value={data.password}
                                onChange={(e) => updateCredential('password', e.target.value)}
                                onFocus={() => setPasswordFocused(true)}
                                onBlur={() => setPasswordFocused(false)}
                                className={`peer w-full bg-card text-foreground neo-sunken rounded-xl border text-sm focus-within:ring-2 focus-within:ring-ring transition-all ${translatedErrors.password ? 'border-destructive focus-within:ring-destructive/20' : 'border-border'}`}
                                inputClassName="pb-2 pt-6"
                                aria-invalid={translatedErrors.password ? 'true' : 'false'}
                                aria-describedby={translatedErrors.password ? 'password-error' : undefined}
                            />
                            <label
                                htmlFor="password"
                                className={`absolute left-4 transition-all duration-200 pointer-events-none z-10 ${
                                    passwordFocused || data.password
                                        ? 'top-2 text-[10px] text-muted-foreground/70 font-semibold'
                                        : 'top-3.5 text-sm text-muted-foreground/60'
                                }`}
                            >
                                Kata Sandi
                            </label>
                        </div>

                        <div className="flex justify-end mt-0.5">
                            {canResetPassword && (
                                <TextLink
                                    href={request()}
                                    className="text-xs text-primary hover:underline transition-colors focus:outline-none focus:ring-2 focus:ring-ring rounded-sm"
                                    tabIndex={5}
                                >
                                    Lupa kata sandi?
                                </TextLink>
                            )}
                        </div>

                        {translatedErrors.password && (
                            <p id="password-error" className="text-sm font-medium text-destructive mt-1">
                                {translatedErrors.password}
                            </p>
                        )}
                    </div>

                    <div className="flex items-center space-x-3 mt-1">
                        <label className="relative flex items-center cursor-pointer" htmlFor="remember">
                            <input
                                type="checkbox"
                                id="remember"
                                name="remember"
                                tabIndex={3}
                                className="peer sr-only"
                                onChange={(e) => setData('remember', e.target.checked)}
                                checked={data.remember}
                            />
                            <div className="w-5 h-5 rounded-md bg-card neo-sunken border border-border flex items-center justify-center text-transparent peer-checked:bg-primary peer-checked:text-primary-foreground peer-checked:shadow-none peer-focus-visible:ring-2 peer-focus-visible:ring-ring transition-all">
                                <Check className="w-3.5 h-3.5" strokeWidth={3} />
                            </div>
                        </label>
                        <label htmlFor="remember" className="text-sm text-muted-foreground select-none cursor-pointer">Ingat saya</label>
                    </div>

                    <button
                        type="submit"
                        className="mt-4 w-full flex items-center justify-center gap-2 h-[52px] px-6 bg-primary text-primary-foreground neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:bg-primary/90 hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 uppercase disabled:opacity-50 disabled:cursor-not-allowed"
                        tabIndex={4}
                        disabled={processing || !isFormValid}
                        data-test="login-button"
                    >
                        {processing && <Spinner className="w-4 h-4" />}
                        {processing ? 'Memproses...' : 'Masuk'}
                    </button>
                </div>

                <div className="text-center text-sm text-muted-foreground mt-4">
                    Belum memiliki akun?{' '}
                    <TextLink href={register()} tabIndex={5} className="font-semibold text-primary hover:underline focus:outline-none focus:ring-2 focus:ring-ring rounded-sm px-1 py-0.5">
                        Daftar
                    </TextLink>
                </div>
            </form>

            {status && (
                <div className="mb-4 text-center text-sm font-medium text-emerald-600 mt-4">
                    {status}
                </div>
            )}
        </>
    );
}

Login.layout = {
    title: 'Masuk',
    description: 'Masuk untuk mengajukan dan mengelola janji temu.',
};
