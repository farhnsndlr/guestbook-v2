import { Head, useForm, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Spinner } from '@/components/ui/spinner';
import { useEmailValidation } from '@/hooks/use-email-validation';
import { login } from '@/routes';
import { google } from '@/routes/auth';
import { store } from '@/routes/register';

type Props = {
    passwordRules: string;
};

export default function Register({ passwordRules }: Props) {
    const { flash } = usePage<{ flash?: { error?: string | null } }>().props;
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        email: '',
        phone: '',
        password: '',
        password_confirmation: '',
    });

    const [focusedFields, setFocusedFields] = useState<Record<string, boolean>>(
        {},
    );
    const { emailError, isEmailValid, setEmailTouched } = useEmailValidation(
        data.email,
        errors.email,
    );

    const handleFocus = (field: string) => {
        setFocusedFields((prev) => ({ ...prev, [field]: true }));
    };

    const handleBlur = (field: string) => {
        setFocusedFields((prev) => ({ ...prev, [field]: false }));
    };

    const allRequirementsMet = data.password.length >= 8;

    const isConfirmationMatching =
        data.password.length > 0 &&
        data.password_confirmation.length > 0 &&
        data.password === data.password_confirmation;

    const translatedErrors = useMemo(() => {
        const result: Record<string, string> = {};

        if (errors.name) {
            if (errors.name.includes('required')) {
                result.name = 'Nama lengkap wajib diisi.';
            } else {
                result.name = errors.name;
            }
        }

        if (errors.phone) {
            if (errors.phone.includes('required')) {
                result.phone = 'Nomor telepon wajib diisi.';
            } else {
                result.phone = errors.phone;
            }
        }

        if (errors.password) {
            if (
                errors.password.includes('required') ||
                errors.password.includes('validation.required')
            ) {
                result.password = 'Kata sandi wajib diisi.';
            } else if (
                errors.password.includes('match') ||
                errors.password.includes('confirmation')
            ) {
                result.password = 'Konfirmasi kata sandi tidak sesuai.';
            } else if (
                errors.password.includes('least') ||
                errors.password.includes('validation.min') ||
                errors.password.includes('min.string') ||
                errors.password.toLowerCase().includes('minimal')
            ) {
                result.password = 'Kata sandi minimal 8 karakter.';
            } else {
                result.password = errors.password;
            }
        }

        if (errors.password_confirmation) {
            if (
                errors.password_confirmation.includes('required') ||
                errors.password_confirmation.includes('validation.required')
            ) {
                result.password_confirmation =
                    'Konfirmasi kata sandi wajib diisi.';
            } else if (
                errors.password_confirmation.includes('match') ||
                errors.password_confirmation.includes('confirmation')
            ) {
                result.password_confirmation =
                    'Konfirmasi kata sandi tidak sesuai.';
            } else {
                result.password_confirmation = errors.password_confirmation;
            }
        }

        if (
            Object.keys(errors).length > 0 &&
            Object.keys(result).length === 0
        ) {
            if (
                Object.values(errors).some(
                    (e) =>
                        typeof e === 'string' &&
                        (e.includes('match') || e.includes('confirmation')),
                )
            ) {
                result.password_confirmation =
                    'Konfirmasi kata sandi tidak sesuai.';
            } else {
                result.general =
                    'Terjadi kendala saat membuat akun. Silakan coba lagi.';
            }
        }

        return result;
    }, [errors]);

    const phoneError = useMemo(() => {
        if (data.phone && /[^0-9]/.test(data.phone)) {
            return 'Nomor telepon hanya boleh berisi angka (0–9).';
        }

        return translatedErrors.phone;
    }, [data.phone, translatedErrors.phone]);

    const isFormValid =
        data.name.trim() !== '' &&
        isEmailValid &&
        data.phone.trim() !== '' &&
        !phoneError &&
        allRequirementsMet &&
        data.password_confirmation !== '';

    const generalError = translatedErrors.general || flash?.error || undefined;

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        post(store().url);
    };

    return (
        <>
            <Head title="Daftar Akun" />
            {generalError && (
                <div
                    role="alert"
                    className="neo-subtle mb-6 rounded-xl border border-red-100 bg-red-50 p-4 text-center text-sm font-medium text-red-600"
                >
                    {generalError}
                </div>
            )}
            <form onSubmit={submit} className="flex flex-col gap-5">
                <div className="grid gap-5">
                    <div className="grid gap-2">
                        <div className="relative">
                            <input
                                id="name"
                                type="text"
                                required
                                autoFocus
                                tabIndex={1}
                                autoComplete="name"
                                name="name"
                                value={data.name}
                                onChange={(e) =>
                                    setData('name', e.target.value)
                                }
                                onFocus={() => handleFocus('name')}
                                onBlur={() => handleBlur('name')}
                                className={`peer neo-sunken w-full rounded-xl border bg-card px-4 pt-6 pb-2 text-sm text-foreground transition-all focus:ring-2 focus:ring-ring focus:outline-none ${translatedErrors.name ? 'border-destructive focus:ring-destructive/20' : 'border-border'}`}
                                aria-invalid={
                                    translatedErrors.name ? 'true' : 'false'
                                }
                                aria-describedby={
                                    translatedErrors.name
                                        ? 'name-error'
                                        : undefined
                                }
                            />
                            <label
                                htmlFor="name"
                                className={`pointer-events-none absolute left-4 transition-all duration-200 ${
                                    focusedFields.name || data.name
                                        ? 'top-2 text-[10px] font-semibold text-muted-foreground/70'
                                        : 'top-3.5 text-sm text-muted-foreground/60'
                                }`}
                            >
                                Nama Lengkap
                            </label>
                        </div>
                        {translatedErrors.name && (
                            <p
                                id="name-error"
                                className="mt-1 text-sm font-medium text-destructive"
                            >
                                {translatedErrors.name}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-2">
                        <div className="relative">
                            <input
                                id="email"
                                type="email"
                                required
                                tabIndex={2}
                                autoComplete="email"
                                name="email"
                                value={data.email}
                                onChange={(e) =>
                                    setData('email', e.target.value)
                                }
                                onFocus={() => handleFocus('email')}
                                onBlur={() => {
                                    handleBlur('email');
                                    setEmailTouched();
                                }}
                                className={`peer neo-sunken w-full rounded-xl border bg-card px-4 pt-6 pb-2 text-sm text-foreground transition-all focus:ring-2 focus:ring-ring focus:outline-none ${emailError ? 'border-destructive focus:ring-destructive/20' : 'border-border'}`}
                                aria-invalid={emailError ? 'true' : 'false'}
                                aria-describedby={
                                    emailError ? 'email-error' : undefined
                                }
                            />
                            <label
                                htmlFor="email"
                                className={`pointer-events-none absolute left-4 transition-all duration-200 ${
                                    focusedFields.email || data.email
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

                    <div className="grid gap-2">
                        <div className="relative">
                            <input
                                id="phone"
                                type="text"
                                inputMode="numeric"
                                required
                                tabIndex={3}
                                autoComplete="tel"
                                name="phone"
                                value={data.phone}
                                onChange={(e) =>
                                    setData('phone', e.target.value)
                                }
                                onFocus={() => handleFocus('phone')}
                                onBlur={() => handleBlur('phone')}
                                className={`peer neo-sunken w-full rounded-xl border bg-card px-4 pt-6 pb-2 text-sm text-foreground transition-all focus:ring-2 focus:ring-ring focus:outline-none ${phoneError ? 'border-destructive focus:ring-destructive/20' : 'border-border'}`}
                                aria-invalid={phoneError ? 'true' : 'false'}
                                aria-describedby={
                                    phoneError ? 'phone-error' : undefined
                                }
                            />
                            <label
                                htmlFor="phone"
                                className={`pointer-events-none absolute left-4 transition-all duration-200 ${
                                    focusedFields.phone || data.phone
                                        ? 'top-2 text-[10px] font-semibold text-muted-foreground/70'
                                        : 'top-3.5 text-sm text-muted-foreground/60'
                                }`}
                            >
                                Nomor Telepon
                            </label>
                        </div>
                        {phoneError && (
                            <p
                                id="phone-error"
                                role="alert"
                                className="mt-1 text-sm font-medium text-destructive"
                            >
                                {phoneError}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-2">
                        <div>
                            <div className="relative">
                                <PasswordInput
                                    id="password"
                                    required
                                    tabIndex={4}
                                    autoComplete="new-password"
                                    name="password"
                                    passwordrules={passwordRules}
                                    value={data.password}
                                    onChange={(e) =>
                                        setData('password', e.target.value)
                                    }
                                    onFocus={() => handleFocus('password')}
                                    onBlur={() => handleBlur('password')}
                                    className={`peer neo-sunken w-full rounded-xl border bg-card text-sm text-foreground transition-all focus-within:ring-2 focus-within:ring-ring ${translatedErrors.password ? 'border-destructive focus-within:ring-destructive/20' : 'border-border'}`}
                                    aria-invalid={
                                        translatedErrors.password
                                            ? 'true'
                                            : 'false'
                                    }
                                    aria-describedby={
                                        translatedErrors.password
                                            ? 'password-error'
                                            : undefined
                                    }
                                    inputClassName="pb-2 pt-6"
                                />
                                <label
                                    htmlFor="password"
                                    className={`pointer-events-none absolute left-4 z-10 transition-all duration-200 ${
                                        focusedFields.password || data.password
                                            ? 'top-2 text-[10px] font-semibold text-muted-foreground/70'
                                            : 'top-3.5 text-sm text-muted-foreground/60'
                                    }`}
                                >
                                    Kata Sandi
                                </label>
                            </div>
                            {!translatedErrors.password && (
                                <p
                                    className={`mt-1.5 pl-1 text-xs font-medium transition-colors ${allRequirementsMet ? 'text-emerald-600' : 'text-muted-foreground/60'}`}
                                >
                                    Kata sandi minimal 8 karakter.
                                </p>
                            )}
                        </div>
                        {translatedErrors.password && (
                            <p
                                id="password-error"
                                className="mt-1 text-sm font-medium text-destructive"
                            >
                                {translatedErrors.password}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-2">
                        <div>
                            <div className="relative">
                                <PasswordInput
                                    id="password_confirmation"
                                    required
                                    tabIndex={5}
                                    autoComplete="new-password"
                                    name="password_confirmation"
                                    passwordrules={passwordRules}
                                    value={data.password_confirmation}
                                    onChange={(e) =>
                                        setData(
                                            'password_confirmation',
                                            e.target.value,
                                        )
                                    }
                                    onFocus={() =>
                                        handleFocus('password_confirmation')
                                    }
                                    onBlur={() =>
                                        handleBlur('password_confirmation')
                                    }
                                    className={`peer neo-sunken w-full rounded-xl border bg-card text-sm text-foreground transition-all focus-within:ring-2 focus-within:ring-ring ${translatedErrors.password_confirmation ? 'border-destructive focus-within:ring-destructive/20' : 'border-border'}`}
                                    aria-invalid={
                                        translatedErrors.password_confirmation
                                            ? 'true'
                                            : 'false'
                                    }
                                    aria-describedby={
                                        translatedErrors.password_confirmation
                                            ? 'password_confirmation-error'
                                            : undefined
                                    }
                                    inputClassName="pb-2 pt-6"
                                />
                                <label
                                    htmlFor="password_confirmation"
                                    className={`pointer-events-none absolute left-4 z-10 transition-all duration-200 ${
                                        focusedFields.password_confirmation ||
                                        data.password_confirmation
                                            ? 'top-2 text-[10px] font-semibold text-muted-foreground/70'
                                            : 'top-3.5 text-sm text-muted-foreground/60'
                                    }`}
                                >
                                    Konfirmasi Kata Sandi
                                </label>
                            </div>
                            {data.password_confirmation.length > 0 &&
                                !isConfirmationMatching &&
                                !translatedErrors.password_confirmation && (
                                    <div className="mt-1.5 flex items-center gap-1 pl-1 text-xs font-medium text-destructive">
                                        Konfirmasi kata sandi tidak sesuai.
                                    </div>
                                )}
                        </div>
                        {translatedErrors.password_confirmation && (
                            <p
                                id="password_confirmation-error"
                                className="mt-1 text-sm font-medium text-destructive"
                            >
                                {translatedErrors.password_confirmation}
                            </p>
                        )}
                    </div>

                    <button
                        type="submit"
                        className="neo-raised hover:shadow-neo-subtle active:neo-recessed mt-4 flex h-[52px] w-full items-center justify-center gap-2 rounded-xl bg-primary px-6 text-sm font-semibold tracking-[0.05em] text-primary-foreground uppercase transition-all duration-200 hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50"
                        tabIndex={6}
                        disabled={processing || !isFormValid}
                        data-test="register-user-button"
                    >
                        {processing && <Spinner className="h-4 w-4" />}
                        {processing ? 'Mendaftarkan...' : 'Daftar'}
                    </button>

                    <div className="relative my-1 flex items-center justify-center">
                        <div className="absolute inset-0 flex items-center">
                            <div className="w-full border-t border-border" />
                        </div>
                        <div className="relative bg-card px-3 text-xs font-medium tracking-wider text-muted-foreground/80 uppercase">
                            atau
                        </div>
                    </div>

                    <a
                        href={google().url}
                        className="neo-raised hover:shadow-neo-subtle active:neo-recessed flex h-[52px] w-full items-center justify-center gap-3 rounded-xl border border-border bg-card px-6 text-sm font-semibold text-foreground transition-all duration-200 hover:text-primary focus:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        tabIndex={7}
                        aria-label="Lanjutkan dengan Google"
                        data-test="google-register-button"
                    >
                        <GoogleIcon className="h-5 w-5 shrink-0" />
                        <span>Lanjutkan dengan Google</span>
                    </a>
                </div>

                <div className="mt-4 text-center text-sm text-muted-foreground">
                    Sudah memiliki akun?{' '}
                    <TextLink
                        href={login()}
                        tabIndex={8}
                        className="rounded-sm px-1 py-0.5 font-semibold text-primary hover:underline focus:ring-2 focus:ring-ring focus:outline-none"
                    >
                        Masuk
                    </TextLink>
                </div>
            </form>
        </>
    );
}

function GoogleIcon({ className = 'w-5 h-5' }: { className?: string }) {
    return (
        <svg className={className} viewBox="0 0 24 24" aria-hidden="true">
            <path
                fill="#4285F4"
                d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.66-5.17 3.66-9.17z"
            />
            <path
                fill="#34A853"
                d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.1-6.72-4.93H1.25v3.15C3.26 21.36 7.34 24 12 24z"
            />
            <path
                fill="#FBBC05"
                d="M5.28 14.27c-.25-.72-.38-1.49-.38-2.27s.13-1.55.38-2.27V6.58H1.25C.45 8.17 0 9.97 0 12s.45 3.83 1.25 5.42l4.03-3.15z"
            />
            <path
                fill="#EA4335"
                d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.34 0 3.26 2.64 1.25 6.58l4.03 3.15c.95-2.83 3.6-4.98 6.72-4.98z"
            />
        </svg>
    );
}

Register.layout = {
    title: 'Daftar Akun',
    description: 'Buat akun untuk mengajukan dan mengelola janji temu.',
};
