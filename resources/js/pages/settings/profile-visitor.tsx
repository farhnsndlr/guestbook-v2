import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CheckCircle2,
    Lock,
    Mail,
    ShieldAlert,
    User,
} from 'lucide-react';
import { useState } from 'react';
import DeleteUser from '@/components/delete-user';
import { InstitutionCombobox } from '@/components/institution-combobox';
import type { InstitutionItem } from '@/components/institution-combobox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import { update as updateVisitorProfile } from '@/routes/profile/visitor';
import { send } from '@/routes/verification';
import type { Auth, Visitor } from '@/types';

type Props = {
    mustVerifyEmail: boolean;
    status?: string;
    visitorProfile?: Visitor | null;
    institutions?: InstitutionItem[];
};

const emptySelectValue = '__empty__';

/** Mirrors Visitor::isProfileComplete — the backend remains the authority. */
function isProfileComplete(v: Visitor | null): boolean {
    return Boolean(
        v &&
        v.gender &&
        v.identification_type &&
        v.identification_number &&
        v.institution_name &&
        v.address,
    );
}

export default function VisitorProfile({
    mustVerifyEmail,
    status,
    visitorProfile,
    institutions = [],
}: Props) {
    const { auth, flash } = usePage<{
        auth: Auth;
        flash?: { error?: string; success?: string };
    }>().props;
    const visitor = visitorProfile ?? null;
    const profileComplete = isProfileComplete(visitor);

    // User account fields
    const accountForm = useForm({
        name: auth.user.name,
        email: auth.user.email,
        _method: 'PATCH',
    });

    // Visitor profile fields — the single source of truth for appointment prefill
    const profileForm = useForm({
        email: visitor?.email ?? auth.user.email,
        gender: visitor?.gender ?? '',
        phone: visitor?.phone ?? '',
        identification_type: visitor?.identification_type ?? '',
        identification_number: visitor?.identification_number ?? '',
        institution_name: visitor?.institution_name ?? '',
        address: visitor?.address ?? '',
    });

    const [successMsg, setSuccessMsg] = useState('');
    const [showSuccessModal, setShowSuccessModal] = useState(false);

    const handleAccountSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setSuccessMsg('');
        accountForm.post('/settings/profile', {
            preserveScroll: true,
            onSuccess: () => setSuccessMsg('Profil berhasil diperbarui.'),
            onError: () => setSuccessMsg(''),
        });
    };

    const handleProfileSubmit = (e: React.FormEvent) => {
        e.preventDefault();

        const idNum = profileForm.data.identification_number;

        if (!profileForm.data.gender) {
            profileForm.setError('gender', 'Jenis kelamin wajib dipilih.');

            return;
        }

        if (!profileForm.data.phone.trim()) {
            profileForm.setError('phone', 'Nomor telepon wajib diisi.');

            return;
        }

        if (/[^0-9]/.test(profileForm.data.phone)) {
            profileForm.setError(
                'phone',
                'Nomor telepon hanya boleh berisi angka (0–9).',
            );

            return;
        }

        if (!profileForm.data.identification_type) {
            profileForm.setError(
                'identification_type',
                'Jenis identitas wajib dipilih.',
            );

            return;
        }

        if (!idNum.trim()) {
            profileForm.setError(
                'identification_number',
                'Nomor identitas wajib diisi.',
            );

            return;
        }

        if (/[^0-9]/.test(idNum)) {
            profileForm.setError(
                'identification_number',
                'Nomor identitas hanya boleh berisi angka (0–9).',
            );

            return;
        }

        if (idNum.length !== 16) {
            profileForm.setError(
                'identification_number',
                'Nomor identitas harus terdiri dari 16 digit angka.',
            );

            return;
        }

        if (!profileForm.data.institution_name.trim()) {
            profileForm.setError(
                'institution_name',
                'Nama instansi wajib diisi.',
            );

            return;
        }

        if (!profileForm.data.address.trim()) {
            profileForm.setError('address', 'Alamat tinggal wajib diisi.');

            return;
        }

        profileForm.patch(updateVisitorProfile().url, {
            preserveScroll: true,
            onSuccess: () => {
                setShowSuccessModal(true);
            },
            onError: () => {
                setShowSuccessModal(false);
            },
        });
    };

    const inputClass = (error?: string, multiline = false) =>
        `${multiline ? 'min-h-24 py-3.5' : 'h-12 py-0 data-[size=default]:h-12'} w-full min-w-0 bg-card text-foreground placeholder:text-muted-foreground/60 neo-sunken rounded-xl border px-4 text-sm focus:outline-none focus:ring-2 focus:ring-ring transition-all disabled:cursor-not-allowed disabled:bg-muted/60 disabled:opacity-60 disabled:shadow-none ${error ? 'border-destructive focus:ring-destructive/20' : 'border-border'}`;

    return (
        <VisitorDashboardLayout>
            <Head title="Profil Saya" />

            <div className="mx-auto flex w-full max-w-4xl min-w-0 flex-col p-4 sm:p-6 md:p-8">
                <div className="mb-6 sm:mb-8">
                    <h1 className="mb-2 text-xl font-bold tracking-tight text-foreground sm:text-2xl md:text-3xl">
                        Profil Saya
                    </h1>
                    <p className="text-sm text-muted-foreground sm:text-base">
                        Kelola data akun dan data diri Anda. Data diri dipakai
                        otomatis saat mengajukan janji temu.
                    </p>
                </div>

                {successMsg && (
                    <div className="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-center text-sm font-medium text-emerald-700 neo-subtle">
                        {successMsg}
                    </div>
                )}

                {flash?.error && (
                    <div className="mb-6 rounded-xl border border-amber-200 bg-amber-50 p-4 text-center text-sm font-medium text-amber-700 neo-subtle">
                        <AlertCircle className="-mt-0.5 mr-1.5 inline h-4 w-4" />
                        {flash.error}
                    </div>
                )}

                {flash?.success && !successMsg && (
                    <div className="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-center text-sm font-medium text-emerald-700 neo-subtle">
                        {flash.success}
                    </div>
                )}

                {!profileComplete && (
                    <div className="mb-6 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800 neo-subtle sm:p-5">
                        <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                            <div className="flex items-start gap-3">
                                <AlertCircle className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                                <div>
                                    <span className="mb-0.5 block font-semibold text-foreground">
                                        Profil Belum Lengkap
                                    </span>
                                    <p className="text-xs text-amber-800/90 sm:text-sm">
                                        Lengkapi profil Anda agar dapat
                                        menggunakan seluruh layanan pengajuan
                                        janji temu.
                                    </p>
                                </div>
                            </div>
                            <Link
                                href="#visitor-data"
                                className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex h-10 shrink-0 items-center justify-center rounded-xl bg-primary px-5 text-xs font-semibold text-primary-foreground transition-all hover:bg-primary/90"
                            >
                                Lengkapi Profil
                            </Link>
                        </div>
                    </div>
                )}

                <div className="flex flex-1 flex-col gap-6">
                    {/* Account */}
                    <div className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:rounded-3xl sm:p-6 md:p-8">
                        <h2 className="mb-5 flex items-center gap-2 text-lg font-semibold text-foreground">
                            <User className="h-5 w-5 text-primary" />
                            Data Akun
                        </h2>
                        <form
                            onSubmit={handleAccountSubmit}
                            noValidate
                            className="flex flex-col gap-5"
                        >
                            <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <label
                                        htmlFor="name"
                                        className="pl-1 text-xs font-semibold tracking-[0.03em] text-muted-foreground/70 uppercase"
                                    >
                                        Nama{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </label>
                                    <div className="relative">
                                        <div className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4">
                                            <User className="h-5 w-5 text-muted-foreground/50" />
                                        </div>
                                        <input
                                            id="name"
                                            type="text"
                                            value={accountForm.data.name}
                                            onChange={(e) => {
                                                accountForm.setData(
                                                    'name',
                                                    e.target.value,
                                                );
                                                accountForm.clearErrors('name');
                                            }}
                                            required
                                            className={`${inputClass(accountForm.errors.name)} pl-11`}
                                        />
                                    </div>
                                    {accountForm.errors.name && (
                                        <p className="mt-1 pl-1 text-sm font-medium text-destructive">
                                            {accountForm.errors.name.includes(
                                                'required',
                                            )
                                                ? 'Nama wajib diisi.'
                                                : accountForm.errors.name}
                                        </p>
                                    )}
                                </div>

                                <div className="grid gap-2">
                                    <label
                                        htmlFor="email"
                                        className="pl-1 text-xs font-semibold tracking-[0.03em] text-muted-foreground/70 uppercase"
                                    >
                                        Alamat Email{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </label>
                                    <div className="relative">
                                        <div className="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4">
                                            <Mail className="h-5 w-5 text-muted-foreground/50" />
                                        </div>
                                        <input
                                            id="email"
                                            type="email"
                                            value={accountForm.data.email}
                                            onChange={(e) => {
                                                accountForm.setData(
                                                    'email',
                                                    e.target.value,
                                                );
                                                accountForm.clearErrors(
                                                    'email',
                                                );
                                            }}
                                            required
                                            className={`${inputClass(accountForm.errors.email)} pl-11`}
                                        />
                                    </div>
                                    {accountForm.errors.email && (
                                        <p className="mt-1 pl-1 text-sm font-medium text-destructive">
                                            {accountForm.errors.email.includes(
                                                'required',
                                            )
                                                ? 'Email wajib diisi.'
                                                : accountForm.errors.email.includes(
                                                        'unique',
                                                    )
                                                  ? 'Email tersebut sudah digunakan.'
                                                  : accountForm.errors.email.includes(
                                                          'format',
                                                      )
                                                    ? 'Format email tidak valid.'
                                                    : accountForm.errors.email}
                                        </p>
                                    )}
                                </div>
                            </div>

                            {mustVerifyEmail &&
                                auth.user.email_verified_at === null && (
                                    <div className="rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm">
                                        <div className="flex items-start gap-3">
                                            <ShieldAlert className="mt-0.5 h-5 w-5 shrink-0 text-amber-500" />
                                            <div>
                                                <p className="mb-1 text-amber-800">
                                                    Alamat email Anda belum
                                                    diverifikasi.
                                                </p>
                                                <Link
                                                    href={send()}
                                                    method="post"
                                                    as="button"
                                                    className="font-semibold text-amber-600 underline underline-offset-2 transition-colors hover:text-amber-800"
                                                >
                                                    Kirim ulang email verifikasi
                                                </Link>
                                                {status ===
                                                    'verification-link-sent' && (
                                                    <p className="mt-2 font-medium text-emerald-600">
                                                        Tautan verifikasi baru
                                                        telah dikirim.
                                                    </p>
                                                )}
                                            </div>
                                        </div>
                                    </div>
                                )}

                            <div className="flex justify-end pt-2">
                                <button
                                    type="submit"
                                    disabled={accountForm.processing}
                                    className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex h-[48px] w-full items-center justify-center gap-2 rounded-xl bg-primary px-6 text-sm font-semibold tracking-[0.05em] text-primary-foreground uppercase transition-all duration-200 hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto"
                                >
                                    {accountForm.processing && (
                                        <Spinner className="h-4 w-4" />
                                    )}
                                    {accountForm.processing
                                        ? 'MENYIMPAN...'
                                        : 'SIMPAN DATA AKUN'}
                                </button>
                            </div>
                        </form>
                    </div>

                    {/* Visitor profile */}
                    <div
                        id="visitor-data"
                        className="neo-subtle rounded-2xl border border-border bg-card p-5 sm:rounded-3xl sm:p-6 md:p-8"
                    >
                        <div className="mb-5 flex flex-col justify-between gap-1 sm:flex-row sm:items-center sm:gap-4">
                            <h2 className="flex items-center gap-2 text-lg font-semibold text-foreground">
                                <Lock className="h-5 w-5 text-primary" />
                                Data Diri
                            </h2>
                            <span className="text-xs text-muted-foreground/70">
                                Dipakai otomatis pada pengajuan janji temu
                            </span>
                        </div>
                        <form
                            onSubmit={handleProfileSubmit}
                            noValidate
                            className="flex flex-col gap-5"
                        >
                            <div className="grid grid-cols-1 gap-5 md:grid-cols-2">
                                <div className="grid gap-2">
                                    <label
                                        htmlFor="gender"
                                        className="pl-1 text-xs font-semibold tracking-[0.03em] text-muted-foreground/70 uppercase"
                                    >
                                        Jenis Kelamin{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </label>
                                    <Select
                                        value={profileForm.data.gender}
                                        onValueChange={(value) =>
                                            profileForm.setData(
                                                'gender',
                                                value === emptySelectValue
                                                    ? ''
                                                    : value,
                                            )
                                        }
                                        required
                                    >
                                        <SelectTrigger
                                            id="gender"
                                            aria-required="true"
                                            aria-invalid={Boolean(
                                                profileForm.errors.gender,
                                            )}
                                            className={inputClass(
                                                profileForm.errors.gender,
                                            )}
                                        >
                                            <SelectValue placeholder="Pilih jenis kelamin..." />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem
                                                value={emptySelectValue}
                                            >
                                                Pilih jenis kelamin...
                                            </SelectItem>
                                            <SelectItem value="L">
                                                Laki-laki
                                            </SelectItem>
                                            <SelectItem value="P">
                                                Perempuan
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    {profileForm.errors.gender && (
                                        <p className="mt-1 pl-1 text-sm font-medium text-destructive">
                                            {profileForm.errors.gender}
                                        </p>
                                    )}
                                </div>

                                <div className="grid gap-2">
                                    <label
                                        htmlFor="phone"
                                        className="pl-1 text-xs font-semibold tracking-[0.03em] text-muted-foreground/70 uppercase"
                                    >
                                        Nomor Telepon{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </label>
                                    <input
                                        id="phone"
                                        type="text"
                                        inputMode="numeric"
                                        autoComplete="tel"
                                        placeholder="08xxxxxxx"
                                        value={profileForm.data.phone}
                                        onChange={(e) => {
                                            const val = e.target.value;
                                            profileForm.setData('phone', val);

                                            if (!val) {
                                                profileForm.clearErrors(
                                                    'phone',
                                                );
                                            } else if (/[^0-9]/.test(val)) {
                                                profileForm.setError(
                                                    'phone',
                                                    'Nomor telepon hanya boleh berisi angka (0–9).',
                                                );
                                            } else {
                                                profileForm.clearErrors(
                                                    'phone',
                                                );
                                            }
                                        }}
                                        aria-invalid={Boolean(
                                            profileForm.errors.phone,
                                        )}
                                        aria-describedby={
                                            profileForm.errors.phone
                                                ? 'phone-error'
                                                : undefined
                                        }
                                        className={`${inputClass(profileForm.errors.phone)} font-mono`}
                                    />
                                    {profileForm.errors.phone && (
                                        <p
                                            id="phone-error"
                                            role="alert"
                                            className="mt-1 pl-1 text-sm font-medium text-destructive"
                                        >
                                            {profileForm.errors.phone}
                                        </p>
                                    )}
                                </div>

                                <div className="grid min-w-0 grid-cols-1 gap-5 md:col-span-2 md:grid-cols-2 md:items-start">
                                    <div className="flex min-w-0 flex-col gap-2">
                                        <label
                                            htmlFor="identification_type"
                                            className="pl-1 text-xs font-semibold tracking-[0.03em] text-muted-foreground/70 uppercase"
                                        >
                                            Jenis Identitas{' '}
                                            <span className="text-destructive">
                                                *
                                            </span>
                                        </label>
                                        <Select
                                            value={
                                                profileForm.data
                                                    .identification_type
                                            }
                                            onValueChange={(value) => {
                                                const identificationType =
                                                    value === emptySelectValue
                                                        ? ''
                                                        : value;

                                                profileForm.setData(
                                                    (previousData) => ({
                                                        ...previousData,
                                                        identification_type:
                                                            identificationType,
                                                        identification_number:
                                                            '',
                                                    }),
                                                );
                                            }}
                                            required
                                        >
                                            <SelectTrigger
                                                id="identification_type"
                                                aria-required="true"
                                                aria-invalid={Boolean(
                                                    profileForm.errors
                                                        .identification_type,
                                                )}
                                                className={inputClass(
                                                    profileForm.errors
                                                        .identification_type,
                                                )}
                                            >
                                                <SelectValue placeholder="Pilih jenis identitas..." />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem
                                                    value={emptySelectValue}
                                                >
                                                    Pilih jenis identitas...
                                                </SelectItem>
                                                <SelectItem value="NIK">
                                                    NIK
                                                </SelectItem>
                                                <SelectItem value="NUPTK">
                                                    NUPTK
                                                </SelectItem>
                                            </SelectContent>
                                        </Select>
                                        {profileForm.errors
                                            .identification_type && (
                                            <p className="mt-1 pl-1 text-sm font-medium text-destructive">
                                                {
                                                    profileForm.errors
                                                        .identification_type
                                                }
                                            </p>
                                        )}
                                    </div>

                                    <div className="flex min-w-0 flex-col gap-2">
                                        <div className="flex items-center justify-between">
                                            <label
                                                htmlFor="identification_number"
                                                className="pl-1 text-xs font-semibold tracking-[0.03em] text-muted-foreground/70 uppercase"
                                            >
                                                Nomor Identitas{' '}
                                                <span className="text-destructive">
                                                    *
                                                </span>
                                            </label>
                                            {profileForm.data
                                                .identification_number ? (
                                                <span
                                                    className={`font-mono text-[11px] transition-colors ${
                                                        profileForm.data
                                                            .identification_number
                                                            .length === 16 &&
                                                        /^\d+$/.test(
                                                            profileForm.data
                                                                .identification_number,
                                                        )
                                                            ? 'font-medium text-primary'
                                                            : 'font-medium text-destructive'
                                                    }`}
                                                >
                                                    {
                                                        profileForm.data
                                                            .identification_number
                                                            .length
                                                    }
                                                    /16 digit
                                                </span>
                                            ) : null}
                                        </div>
                                        <input
                                            id="identification_number"
                                            type="text"
                                            inputMode="numeric"
                                            autoComplete="off"
                                            placeholder="Masukkan 16 digit angka"
                                            value={
                                                profileForm.data
                                                    .identification_number
                                            }
                                            disabled={
                                                !profileForm.data
                                                    .identification_type
                                            }
                                            onChange={(e) => {
                                                const val = e.target.value;
                                                profileForm.setData(
                                                    'identification_number',
                                                    val,
                                                );

                                                if (!val) {
                                                    profileForm.clearErrors(
                                                        'identification_number',
                                                    );
                                                } else if (/[^0-9]/.test(val)) {
                                                    profileForm.setError(
                                                        'identification_number',
                                                        'Nomor identitas hanya boleh berisi angka (0–9).',
                                                    );
                                                } else if (val.length !== 16) {
                                                    profileForm.setError(
                                                        'identification_number',
                                                        'Nomor identitas harus terdiri dari 16 digit angka.',
                                                    );
                                                } else {
                                                    profileForm.clearErrors(
                                                        'identification_number',
                                                    );
                                                }
                                            }}
                                            aria-required="true"
                                            aria-invalid={Boolean(
                                                profileForm.errors
                                                    .identification_number,
                                            )}
                                            aria-describedby={`${
                                                profileForm.data
                                                    .identification_type
                                                    ? 'identification_number-hint'
                                                    : 'identification_number-disabled-hint'
                                            }${
                                                profileForm.errors
                                                    .identification_number
                                                    ? ' identification_number-error'
                                                    : ''
                                            }`}
                                            className={`${inputClass(profileForm.errors.identification_number)} font-mono`}
                                        />
                                        <div className="flex min-w-0 flex-col gap-1">
                                            {profileForm.errors
                                                .identification_number ? (
                                                <p
                                                    id="identification_number-error"
                                                    role="alert"
                                                    className="min-w-0 text-sm leading-tight font-medium break-words text-destructive"
                                                >
                                                    {
                                                        profileForm.errors
                                                            .identification_number
                                                    }
                                                </p>
                                            ) : profileForm.data
                                                  .identification_type ? (
                                                <p
                                                    id="identification_number-hint"
                                                    className="text-[11px] leading-tight text-muted-foreground/60"
                                                >
                                                    Harus terdiri dari 16 digit
                                                    angka sesuai KTP/NUPTK.
                                                </p>
                                            ) : (
                                                <p
                                                    id="identification_number-disabled-hint"
                                                    className="text-[11px] leading-tight text-muted-foreground/60"
                                                >
                                                    Pilih jenis identitas
                                                    terlebih dahulu.
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                </div>

                                <div className="grid gap-2 md:col-span-2">
                                    <label
                                        htmlFor="institution_name"
                                        className="pl-1 text-xs font-semibold tracking-[0.03em] text-muted-foreground/70 uppercase"
                                    >
                                        Instansi{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </label>
                                    <InstitutionCombobox
                                        id="institution_name"
                                        name="institution_name"
                                        value={
                                            profileForm.data.institution_name
                                        }
                                        onChange={(val) => {
                                            profileForm.setData(
                                                'institution_name',
                                                val,
                                            );
                                            profileForm.clearErrors(
                                                'institution_name',
                                            );
                                        }}
                                        initialInstitutions={institutions}
                                        placeholder="Pilih atau cari nama instansi..."
                                        disabled={profileForm.processing}
                                        hasError={Boolean(
                                            profileForm.errors.institution_name,
                                        )}
                                    />
                                    {profileForm.errors.institution_name && (
                                        <p className="mt-1 pl-1 text-sm font-medium text-destructive">
                                            {
                                                profileForm.errors
                                                    .institution_name
                                            }
                                        </p>
                                    )}
                                </div>

                                <div className="grid gap-2 md:col-span-2">
                                    <label
                                        htmlFor="address"
                                        className="pl-1 text-xs font-semibold tracking-[0.03em] text-muted-foreground/70 uppercase"
                                    >
                                        Alamat Tinggal{' '}
                                        <span className="text-destructive">
                                            *
                                        </span>
                                    </label>
                                    <textarea
                                        id="address"
                                        rows={3}
                                        placeholder="Alamat lengkap tempat tinggal"
                                        value={profileForm.data.address}
                                        onChange={(e) => {
                                            const val = e.target.value;
                                            profileForm.setData('address', val);

                                            if (val.trim()) {
                                                profileForm.clearErrors(
                                                    'address',
                                                );
                                            }
                                        }}
                                        required
                                        aria-required="true"
                                        aria-invalid={Boolean(
                                            profileForm.errors.address,
                                        )}
                                        aria-describedby={
                                            profileForm.errors.address
                                                ? 'address-error'
                                                : undefined
                                        }
                                        className={`${inputClass(profileForm.errors.address, true)} resize-none`}
                                    />
                                    {profileForm.errors.address && (
                                        <p
                                            id="address-error"
                                            role="alert"
                                            className="mt-1 pl-1 text-sm font-medium text-destructive"
                                        >
                                            {profileForm.errors.address}
                                        </p>
                                    )}
                                </div>
                            </div>

                            <div className="flex justify-end pt-2">
                                <button
                                    type="submit"
                                    disabled={profileForm.processing}
                                    className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex h-[48px] w-full items-center justify-center gap-2 rounded-xl bg-primary px-6 text-sm font-semibold tracking-[0.05em] text-primary-foreground uppercase transition-all duration-200 hover:bg-primary/90 disabled:cursor-not-allowed disabled:opacity-50 sm:w-auto"
                                >
                                    {profileForm.processing && (
                                        <Spinner className="h-4 w-4" />
                                    )}
                                    {profileForm.processing
                                        ? 'MENYIMPAN...'
                                        : 'SIMPAN DATA DIRI'}
                                </button>
                            </div>
                        </form>
                    </div>

                    <DeleteUser />
                </div>
            </div>

            <Dialog
                open={showSuccessModal}
                onOpenChange={(open) => {
                    if (!open) {
                        router.visit('/dashboard');
                    }
                }}
            >
                <DialogContent
                    onPointerDownOutside={(e) => e.preventDefault()}
                    onEscapeKeyDown={(e) => e.preventDefault()}
                    className="flex max-h-[90vh] w-[calc(100%-2rem)] max-w-md flex-col items-center gap-0 overflow-y-auto rounded-2xl bg-card p-5 text-center outline-none sm:rounded-3xl sm:p-8 [&>button]:hidden"
                >
                    <div className="neo-sunken mb-4 flex h-14 w-14 shrink-0 items-center justify-center rounded-full border border-emerald-200 bg-emerald-50 text-emerald-600 sm:mb-6 sm:h-20 sm:w-20">
                        <CheckCircle2 className="h-7 w-7 sm:h-10 sm:w-10" />
                    </div>
                    <DialogTitle className="mb-2 text-xl font-bold tracking-tight text-foreground sm:mb-3 sm:text-2xl">
                        Profil Berhasil Dilengkapi
                    </DialogTitle>
                    <DialogDescription className="mb-6 text-sm leading-relaxed text-muted-foreground">
                        Data profil Anda telah berhasil dilengkapi. Anda
                        sekarang dapat menggunakan layanan Portal Layanan
                        Ditdaya.
                    </DialogDescription>
                    <div className="mt-2 flex w-full">
                        <button
                            type="button"
                            onClick={() => router.visit('/dashboard')}
                            className="neo-raised hover:shadow-neo-subtle active:neo-recessed inline-flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-primary px-6 text-sm font-semibold tracking-[0.05em] text-primary-foreground uppercase transition-all duration-200 hover:bg-primary/90 focus:ring-2 focus:ring-ring focus:outline-none sm:h-[52px]"
                        >
                            Ke Dashboard
                        </button>
                    </div>
                </DialogContent>
            </Dialog>
        </VisitorDashboardLayout>
    );
}
