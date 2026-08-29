import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { AlertCircle, Lock, Mail, ShieldAlert, User } from 'lucide-react';
import { useState } from 'react';
import { Spinner } from '@/components/ui/spinner';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import type { Auth, Visitor } from '@/types';
import { send } from '@/routes/verification';
import { update as updateVisitorProfile } from '@/routes/profile/visitor';

type Props = {
    mustVerifyEmail: boolean;
    status?: string;
    visitorProfile?: Visitor | null;
};

const genderLabel = (gender: string | null) =>
    gender === 'L' ? 'Laki-laki' : gender === 'P' ? 'Perempuan' : '';

/** Mirrors Visitor::isProfileComplete — the backend remains the authority. */
function isProfileComplete(v: Visitor | null): boolean {
    return Boolean(
        v &&
            v.gender &&
            v.identification_type &&
            v.identification_number &&
            v.institution_name,
    );
}

export default function VisitorProfile({ mustVerifyEmail, status, visitorProfile }: Props) {
    const { auth, flash } = usePage<{ auth: Auth; flash?: { error?: string; success?: string } }>().props;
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
        gender: visitor?.gender ?? '',
        phone: visitor?.phone ?? '',
        identification_type: visitor?.identification_type ?? '',
        identification_number: visitor?.identification_number ?? '',
        institution_name: visitor?.institution_name ?? '',
        address: visitor?.address ?? '',
    });

    const [successMsg, setSuccessMsg] = useState('');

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
        setSuccessMsg('');
        profileForm.patch(updateVisitorProfile().url, {
            preserveScroll: true,
            onSuccess: () => setSuccessMsg('Profil berhasil diperbarui.'),
            onError: () => setSuccessMsg(''),
        });
    };

    const inputClass = (error?: string) =>
        `w-full bg-card text-foreground placeholder:text-muted-foreground/60 neo-sunken rounded-xl border px-4 py-3.5 text-sm focus:outline-none focus:ring-2 focus:ring-ring transition-all ${error ? 'border-destructive focus:ring-destructive/20' : 'border-border'}`;

    return (
        <VisitorDashboardLayout>
            <Head title="Profil Saya" />

            <div className="w-full min-w-0 max-w-4xl mx-auto flex flex-col p-4 sm:p-6 md:p-8">
                <div className="mb-6 sm:mb-8">
                    <h1 className="text-xl sm:text-2xl md:text-3xl font-bold text-foreground tracking-tight mb-2">
                        Profil Saya
                    </h1>
                    <p className="text-muted-foreground text-sm sm:text-base">
                        Kelola data akun dan data diri Anda. Data diri dipakai otomatis saat mengajukan janji temu.
                    </p>
                </div>

                {successMsg && (
                    <div className="mb-6 p-4 rounded-xl bg-emerald-50 text-emerald-700 text-sm border border-emerald-200 text-center font-medium shadow-sm">
                        {successMsg}
                    </div>
                )}

                {flash?.error && (
                    <div className="mb-6 p-4 rounded-xl bg-amber-50 text-amber-700 text-sm border border-amber-200 text-center font-medium shadow-sm">
                        <AlertCircle className="inline w-4 h-4 mr-1.5 -mt-0.5" />
                        {flash.error}
                    </div>
                )}

                {flash?.success && !successMsg && (
                    <div className="mb-6 p-4 rounded-xl bg-emerald-50 text-emerald-700 text-sm border border-emerald-200 text-center font-medium shadow-sm">
                        {flash.success}
                    </div>
                )}

                {!profileComplete && (
                    <div className="mb-6 p-4 sm:p-5 rounded-2xl bg-amber-50 text-amber-800 text-sm border border-amber-200 shadow-sm">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                            <div className="flex items-start gap-3">
                                <AlertCircle className="w-5 h-5 text-amber-600 shrink-0 mt-0.5" />
                                <div>
                                    <span className="font-semibold block text-foreground mb-0.5">Profil Belum Lengkap</span>
                                    <p className="text-amber-800/90 text-xs sm:text-sm">
                                        Lengkapi profil Anda agar dapat menggunakan seluruh layanan pengajuan janji temu.
                                    </p>
                                </div>
                            </div>
                            <Link
                                href="#visitor-data"
                                className="shrink-0 inline-flex items-center justify-center h-10 px-5 bg-primary text-primary-foreground neo-raised rounded-xl text-xs font-semibold hover:bg-primary/90 hover:shadow-neo-subtle active:neo-recessed transition-all"
                            >
                                Lengkapi Profil
                            </Link>
                        </div>
                    </div>
                )}

                <div className="flex flex-col gap-6 flex-1">
                    {/* Account */}
                    <div className="bg-card neo-raised rounded-2xl sm:rounded-3xl p-5 sm:p-6 md:p-8 border border-border">
                        <h2 className="text-lg font-semibold text-foreground mb-5 flex items-center gap-2">
                            <User className="w-5 h-5 text-primary" />
                            Data Akun
                        </h2>
                        <form onSubmit={handleAccountSubmit} className="flex flex-col gap-5">
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
                                <div className="grid gap-2">
                                    <label htmlFor="name" className="text-xs font-semibold text-muted-foreground/70 pl-1 uppercase tracking-[0.03em]">
                                        Nama <span className="text-destructive">*</span>
                                    </label>
                                    <div className="relative">
                                        <div className="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                            <User className="h-5 w-5 text-muted-foreground/50" />
                                        </div>
                                        <input
                                            id="name"
                                            type="text"
                                            value={accountForm.data.name}
                                            onChange={(e) => { accountForm.setData('name', e.target.value); accountForm.clearErrors('name'); }}
                                            required
                                            className={`${inputClass(accountForm.errors.name)} pl-11`}
                                        />
                                    </div>
                                    {accountForm.errors.name && (
                                        <p className="text-sm font-medium text-destructive mt-1 pl-1">
                                            {accountForm.errors.name.includes('required') ? 'Nama wajib diisi.' : accountForm.errors.name}
                                        </p>
                                    )}
                                </div>

                                <div className="grid gap-2">
                                    <label htmlFor="email" className="text-xs font-semibold text-muted-foreground/70 pl-1 uppercase tracking-[0.03em]">
                                        Alamat Email <span className="text-destructive">*</span>
                                    </label>
                                    <div className="relative">
                                        <div className="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                            <Mail className="h-5 w-5 text-muted-foreground/50" />
                                        </div>
                                        <input
                                            id="email"
                                            type="email"
                                            value={accountForm.data.email}
                                            onChange={(e) => { accountForm.setData('email', e.target.value); accountForm.clearErrors('email'); }}
                                            required
                                            className={`${inputClass(accountForm.errors.email)} pl-11`}
                                        />
                                    </div>
                                    {accountForm.errors.email && (
                                        <p className="text-sm font-medium text-destructive mt-1 pl-1">
                                            {accountForm.errors.email.includes('required') ? 'Email wajib diisi.' :
                                             accountForm.errors.email.includes('unique') ? 'Email tersebut sudah digunakan.' :
                                             accountForm.errors.email.includes('format') ? 'Format email tidak valid.' : accountForm.errors.email}
                                        </p>
                                    )}
                                </div>
                            </div>

                            {mustVerifyEmail && auth.user.email_verified_at === null && (
                                <div className="p-4 rounded-xl bg-amber-50 border border-amber-200 text-sm">
                                    <div className="flex items-start gap-3">
                                        <ShieldAlert className="w-5 h-5 text-amber-500 shrink-0 mt-0.5" />
                                        <div>
                                            <p className="text-amber-800 mb-1">Alamat email Anda belum diverifikasi.</p>
                                            <Link
                                                href={send()}
                                                method="post"
                                                as="button"
                                                className="text-amber-600 font-semibold hover:text-amber-800 underline underline-offset-2 transition-colors"
                                            >
                                                Kirim ulang email verifikasi
                                            </Link>
                                            {status === 'verification-link-sent' && (
                                                <p className="mt-2 text-emerald-600 font-medium">Tautan verifikasi baru telah dikirim.</p>
                                            )}
                                        </div>
                                    </div>
                                </div>
                            )}

                            <div className="flex justify-end pt-2">
                                <button
                                    type="submit"
                                    disabled={accountForm.processing}
                                    className="w-full sm:w-auto inline-flex items-center justify-center gap-2 h-[48px] px-6 bg-primary text-primary-foreground neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:bg-primary/90 hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 uppercase disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    {accountForm.processing && <Spinner className="w-4 h-4" />}
                                    {accountForm.processing ? 'MENYIMPAN...' : 'SIMPAN DATA AKUN'}
                                </button>
                            </div>
                        </form>
                    </div>

                    {/* Visitor profile */}
                    <div id="visitor-data" className="bg-card neo-raised rounded-2xl sm:rounded-3xl p-5 sm:p-6 md:p-8 border border-border">
                        <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-1 sm:gap-4 mb-5">
                            <h2 className="text-lg font-semibold text-foreground flex items-center gap-2">
                                <Lock className="w-5 h-5 text-primary" />
                                Data Diri
                            </h2>
                            <span className="text-xs text-muted-foreground/70">Dipakai otomatis pada pengajuan janji temu</span>
                        </div>
                        <form onSubmit={handleProfileSubmit} className="flex flex-col gap-5">
                            <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
                                <div className="grid gap-2">
                                    <label htmlFor="gender" className="text-xs font-semibold text-muted-foreground/70 pl-1 uppercase tracking-[0.03em]">
                                        Jenis Kelamin <span className="text-destructive">*</span>
                                    </label>
                                    <select
                                        id="gender"
                                        value={profileForm.data.gender}
                                        onChange={(e) => profileForm.setData('gender', e.target.value)}
                                        className={inputClass(profileForm.errors.gender)}
                                    >
                                        <option value="">Pilih jenis kelamin...</option>
                                        <option value="L">Laki-laki</option>
                                        <option value="P">Perempuan</option>
                                    </select>
                                    {profileForm.errors.gender && (
                                        <p className="text-sm font-medium text-destructive mt-1 pl-1">{profileForm.errors.gender}</p>
                                    )}
                                </div>

                                <div className="grid gap-2">
                                    <label htmlFor="phone" className="text-xs font-semibold text-muted-foreground/70 pl-1 uppercase tracking-[0.03em]">
                                        Nomor Telepon <span className="text-destructive">*</span>
                                    </label>
                                    <input
                                        id="phone"
                                        type="text"
                                        placeholder="Nomor telepon"
                                        value={profileForm.data.phone}
                                        onChange={(e) => profileForm.setData('phone', e.target.value)}
                                        className={inputClass(profileForm.errors.phone)}
                                    />
                                    {profileForm.errors.phone && (
                                        <p className="text-sm font-medium text-destructive mt-1 pl-1">{profileForm.errors.phone}</p>
                                    )}
                                </div>

                                <div className="grid gap-2">
                                    <label htmlFor="identification_type" className="text-xs font-semibold text-muted-foreground/70 pl-1 uppercase tracking-[0.03em]">
                                        Jenis Identitas <span className="text-destructive">*</span>
                                    </label>
                                    <select
                                        id="identification_type"
                                        value={profileForm.data.identification_type}
                                        onChange={(e) => {
                                            const val = e.target.value;
                                            profileForm.setData((prev) => ({
                                                ...prev,
                                                identification_type: val,
                                                identification_number: '',
                                            }));
                                        }}
                                        className={inputClass(profileForm.errors.identification_type)}
                                    >
                                        <option value="">Pilih jenis identitas...</option>
                                        <option value="NIK">NIK</option>
                                        <option value="NUPTK">NUPTK</option>
                                    </select>
                                    {profileForm.errors.identification_type && (
                                        <p className="text-sm font-medium text-destructive mt-1 pl-1">{profileForm.errors.identification_type}</p>
                                    )}
                                </div>

                                <div className="grid gap-2">
                                    <label htmlFor="identification_number" className="text-xs font-semibold text-muted-foreground/70 pl-1 uppercase tracking-[0.03em]">
                                        Nomor Identitas <span className="text-destructive">*</span>
                                    </label>
                                    <input
                                        id="identification_number"
                                        type="text"
                                        inputMode="numeric"
                                        pattern="[0-9]*"
                                        maxLength={16}
                                        autoComplete="off"
                                        placeholder="Nomor identitas"
                                        value={profileForm.data.identification_number}
                                        disabled={!profileForm.data.identification_type}
                                        onChange={(e) =>
                                            profileForm.setData(
                                                'identification_number',
                                                e.target.value.replace(/\D/g, '').slice(0, 16),
                                            )
                                        }
                                        aria-required="true"
                                        aria-describedby={
                                            profileForm.data.identification_type
                                                ? 'identification_number-hint'
                                                : 'identification_number-disabled-hint'
                                        }
                                        className={`${inputClass(profileForm.errors.identification_number)} font-mono`}
                                    />
                                    {profileForm.data.identification_type ? (
                                        <p
                                            id="identification_number-hint"
                                            className="text-[11px] text-muted-foreground/50 pl-1"
                                        >
                                            Masukkan 16 digit angka.
                                        </p>
                                    ) : (
                                        <p
                                            id="identification_number-disabled-hint"
                                            className="text-[11px] text-muted-foreground/50 pl-1"
                                        >
                                            Pilih jenis identitas terlebih dahulu.
                                        </p>
                                    )}
                                    {profileForm.errors.identification_number && (
                                        <p className="text-sm font-medium text-destructive mt-1 pl-1">{profileForm.errors.identification_number}</p>
                                    )}
                                </div>

                                <div className="grid gap-2 md:col-span-2">
                                    <label htmlFor="institution_name" className="text-xs font-semibold text-muted-foreground/70 pl-1 uppercase tracking-[0.03em]">
                                        Instansi <span className="text-destructive">*</span>
                                    </label>
                                    <input
                                        id="institution_name"
                                        type="text"
                                        placeholder="Nama instansi / institusi"
                                        value={profileForm.data.institution_name}
                                        onChange={(e) => profileForm.setData('institution_name', e.target.value)}
                                        className={inputClass(profileForm.errors.institution_name)}
                                    />
                                    {profileForm.errors.institution_name && (
                                        <p className="text-sm font-medium text-destructive mt-1 pl-1">{profileForm.errors.institution_name}</p>
                                    )}
                                </div>

                                <div className="grid gap-2 md:col-span-2">
                                    <label htmlFor="address" className="text-xs font-semibold text-muted-foreground/70 pl-1 uppercase tracking-[0.03em]">
                                        Alamat
                                    </label>
                                    <textarea
                                        id="address"
                                        rows={3}
                                        placeholder="Alamat lengkap"
                                        value={profileForm.data.address}
                                        onChange={(e) => profileForm.setData('address', e.target.value)}
                                        className={`${inputClass(profileForm.errors.address)} resize-none`}
                                    />
                                    {profileForm.errors.address && (
                                        <p className="text-sm font-medium text-destructive mt-1 pl-1">{profileForm.errors.address}</p>
                                    )}
                                </div>
                            </div>

                            <div className="flex justify-end pt-2">
                                <button
                                    type="submit"
                                    disabled={profileForm.processing}
                                    className="w-full sm:w-auto inline-flex items-center justify-center gap-2 h-[48px] px-6 bg-primary text-primary-foreground neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:bg-primary/90 hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 uppercase disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    {profileForm.processing && <Spinner className="w-4 h-4" />}
                                    {profileForm.processing ? 'MENYIMPAN...' : 'SIMPAN DATA DIRI'}
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </VisitorDashboardLayout>
    );
}
