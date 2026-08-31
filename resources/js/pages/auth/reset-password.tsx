import { Head, useForm } from '@inertiajs/react';
import { CheckCircle } from 'lucide-react';
import { useMemo, useState } from 'react';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { update } from '@/routes/password';

type Props = {
    token: string;
    email: string;
    passwordRules: string;
    status?: string;
};

type PasswordField = 'password' | 'password_confirmation';

export default function ResetPassword({
    token,
    email,
    passwordRules,
    status,
}: Props) {
    const { data, setData, post, processing, errors, clearErrors, reset } =
        useForm({
            token,
            email,
            password: '',
            password_confirmation: '',
        });
    const [focusedFields, setFocusedFields] = useState<Record<string, boolean>>(
        {},
    );

    const translatedErrors = useMemo(() => {
        const result: Record<string, string> = {};

        if (errors.email) {
            result.email =
                errors.email.toLowerCase().includes('token') ||
                errors.email.toLowerCase().includes('invalid')
                    ? 'Tautan pengaturan ulang kata sandi tidak valid atau telah kedaluwarsa.'
                    : errors.email;
        }

        if (errors.password) {
            if (
                errors.password.includes('required') ||
                errors.password.includes('validation.required')
            ) {
                result.password = 'Kata sandi baru wajib diisi.';
            } else if (
                errors.password.includes('confirmation') ||
                errors.password.includes('match')
            ) {
                result.password_confirmation =
                    'Konfirmasi kata sandi tidak sesuai.';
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
            result.password_confirmation =
                errors.password_confirmation.includes('required')
                    ? 'Konfirmasi kata sandi wajib diisi.'
                    : 'Konfirmasi kata sandi tidak sesuai.';
        }

        return result;
    }, [errors]);

    const setPasswordField = (field: PasswordField, value: string) => {
        setData(field, value);
        clearErrors('password', 'password_confirmation');
    };

    const setFieldFocus = (field: PasswordField, focused: boolean) => {
        setFocusedFields((current) => ({ ...current, [field]: focused }));
    };

    const submit = (event: React.FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        clearErrors();

        post(update().url, {
            preserveScroll: true,
            onSuccess: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <>
            <Head title="Atur Ulang Kata Sandi" />

            <Dialog open={Boolean(status)}>
                <DialogContent
                    overlayClassName="bg-black/20 backdrop-blur-sm duration-200 ease-out motion-reduce:animate-none motion-reduce:backdrop-blur-none"
                    className="w-[calc(100%-2rem)] max-w-md gap-0 overflow-hidden rounded-2xl border border-white/40 bg-card p-6 text-center shadow-[0_24px_64px_-28px_rgba(13,28,46,0.38),0_8px_24px_-16px_rgba(13,28,46,0.22)] duration-200 ease-out outline-none data-[state=closed]:slide-out-to-bottom-2 data-[state=closed]:zoom-out-[0.97] data-[state=open]:slide-in-from-bottom-2 data-[state=open]:zoom-in-[0.97] motion-reduce:animate-none sm:rounded-3xl sm:p-8 [&>button]:hidden"
                >
                    <DialogHeader className="items-center gap-0 text-center">
                        <div className="mb-5 flex h-16 w-16 items-center justify-center rounded-full border border-white/50 bg-card text-emerald-600 shadow-[inset_2px_2px_6px_rgba(209,217,230,0.7),inset_-2px_-2px_6px_rgba(255,255,255,0.55)] sm:mb-6 sm:h-20 sm:w-20">
                            <CheckCircle
                                className="h-8 w-8 opacity-90 sm:h-10 sm:w-10"
                                strokeWidth={1.5}
                            />
                        </div>
                        <DialogTitle className="mb-3 text-xl leading-tight font-bold tracking-tight text-foreground sm:text-2xl">
                            Kata Sandi Berhasil Diubah
                        </DialogTitle>
                        <DialogDescription className="mb-8 max-w-[320px] text-sm leading-relaxed text-muted-foreground">
                            Kata sandi Anda telah berhasil diperbarui. Silakan
                            masuk kembali menggunakan kata sandi baru Anda.
                        </DialogDescription>
                    </DialogHeader>

                    <TextLink
                        href={login()}
                        autoFocus
                        className="flex h-[52px] w-full items-center justify-center rounded-xl bg-primary px-6 text-sm font-semibold tracking-[0.05em] text-primary-foreground no-underline shadow-[0_6px_16px_-8px_rgba(6,122,193,0.55)] transition-all duration-200 hover:bg-primary/90 hover:no-underline hover:shadow-[0_8px_18px_-9px_rgba(6,122,193,0.5)] focus:ring-2 focus:ring-ring focus:outline-none active:shadow-[inset_2px_2px_5px_rgba(4,82,130,0.4)]"
                    >
                        Masuk Kembali
                    </TextLink>
                </DialogContent>
            </Dialog>

            <form className="flex flex-col gap-5" noValidate onSubmit={submit}>
                <div className="grid gap-5">
                    <div className="grid gap-2">
                        <div className="relative">
                            <input
                                id="email"
                                type="email"
                                name="email"
                                autoComplete="email"
                                value={data.email}
                                readOnly
                                tabIndex={1}
                                className={`peer neo-sunken w-full rounded-xl border bg-card px-4 pt-6 pb-2 text-sm text-foreground transition-all focus:ring-2 focus:ring-ring focus:outline-none ${translatedErrors.email ? 'border-destructive focus:ring-destructive/20' : 'border-border'}`}
                                aria-invalid={
                                    translatedErrors.email ? 'true' : 'false'
                                }
                                aria-describedby={
                                    translatedErrors.email
                                        ? 'email-error'
                                        : undefined
                                }
                            />
                            <label
                                htmlFor="email"
                                className="pointer-events-none absolute top-2 left-4 text-[10px] font-semibold text-muted-foreground/70"
                            >
                                Alamat Email
                            </label>
                        </div>
                        {translatedErrors.email && (
                            <p
                                id="email-error"
                                className="mt-1 text-sm font-medium text-destructive"
                            >
                                {translatedErrors.email}
                            </p>
                        )}
                    </div>

                    <div className="grid gap-2">
                        <div className="relative">
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoFocus
                                tabIndex={2}
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                value={data.password}
                                onChange={(event) =>
                                    setPasswordField(
                                        'password',
                                        event.target.value,
                                    )
                                }
                                onFocus={() => setFieldFocus('password', true)}
                                onBlur={() => setFieldFocus('password', false)}
                                className={`peer neo-sunken w-full rounded-xl border bg-card text-sm text-foreground transition-all focus-within:ring-2 focus-within:ring-ring ${translatedErrors.password ? 'border-destructive focus-within:ring-destructive/20' : 'border-border'}`}
                                inputClassName="pt-6 pb-2"
                                aria-invalid={
                                    translatedErrors.password ? 'true' : 'false'
                                }
                                aria-describedby={
                                    translatedErrors.password
                                        ? 'password-error'
                                        : undefined
                                }
                            />
                            <label
                                htmlFor="password"
                                className={`pointer-events-none absolute left-4 z-10 transition-all duration-200 ${
                                    focusedFields.password || data.password
                                        ? 'top-2 text-[10px] font-semibold text-muted-foreground/70'
                                        : 'top-3.5 text-sm text-muted-foreground/60'
                                }`}
                            >
                                Kata Sandi Baru
                            </label>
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
                        <div className="relative">
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                required
                                tabIndex={3}
                                autoComplete="new-password"
                                passwordrules={passwordRules}
                                value={data.password_confirmation}
                                onChange={(event) =>
                                    setPasswordField(
                                        'password_confirmation',
                                        event.target.value,
                                    )
                                }
                                onFocus={() =>
                                    setFieldFocus('password_confirmation', true)
                                }
                                onBlur={() =>
                                    setFieldFocus(
                                        'password_confirmation',
                                        false,
                                    )
                                }
                                className={`peer neo-sunken w-full rounded-xl border bg-card text-sm text-foreground transition-all focus-within:ring-2 focus-within:ring-ring ${translatedErrors.password_confirmation ? 'border-destructive focus-within:ring-destructive/20' : 'border-border'}`}
                                inputClassName="pt-6 pb-2"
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
                        tabIndex={4}
                        disabled={processing}
                        data-test="reset-password-button"
                    >
                        {processing && <Spinner className="h-4 w-4" />}
                        {processing ? 'Memproses...' : 'Atur Ulang Kata Sandi'}
                    </button>
                </div>
            </form>
        </>
    );
}

ResetPassword.layout = {
    title: 'Atur Ulang Kata Sandi',
    description: 'Masukkan kata sandi baru Anda di bawah ini.',
};
