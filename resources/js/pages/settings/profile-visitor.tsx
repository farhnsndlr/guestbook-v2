import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { User, Mail, ShieldAlert } from 'lucide-react';
import { useState } from 'react';
import { Spinner } from '@/components/ui/spinner';
import VisitorDashboardLayout from '@/layouts/visitor/visitor-dashboard-layout';
import type { Auth } from '@/types';
import { send } from '@/routes/verification';

type Props = {
    mustVerifyEmail: boolean;
    status?: string;
};

export default function VisitorProfile({ mustVerifyEmail, status }: Props) {
    const { auth } = usePage<{ auth: Auth }>().props;

    const { data, setData, post, processing, errors, clearErrors } = useForm({
        name: auth.user.name,
        email: auth.user.email,
        _method: 'PATCH',
    });

    const [successMsg, setSuccessMsg] = useState('');

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        setSuccessMsg('');
        post('/settings/profile', {
            preserveScroll: true,
            onSuccess: () => setSuccessMsg('Profil berhasil diperbarui.'),
            onError: () => setSuccessMsg(''),
        });
    };

    return (
        <VisitorDashboardLayout>
            <Head title="Profil Saya" />

            <div className="w-full h-full p-6 md:p-8 max-w-2xl mx-auto flex flex-col">
                <div className="mb-6 sm:mb-8">
                    <h1 className="text-2xl md:text-3xl font-bold text-[#0d1c2e] tracking-tight mb-2">
                        Profil Saya
                    </h1>
                    <p className="text-[#404751]">
                        Perbarui informasi nama dan alamat email Anda.
                    </p>
                </div>

                <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 border border-white/40 flex-1">
                    {/* Success Message */}
                    {successMsg && (
                        <div className="mb-6 p-4 rounded-xl bg-green-50 text-green-700 text-sm border border-green-200 text-center font-medium shadow-sm">
                            {successMsg}
                        </div>
                    )}

                    <form onSubmit={handleSubmit} className="flex flex-col gap-6">
                        {/* Name Field */}
                        <div className="grid gap-2">
                            <label htmlFor="name" className="text-xs font-semibold text-[#404751]/70 pl-1 uppercase tracking-[0.03em]">
                                Nama <span className="text-red-400">*</span>
                            </label>
                            <div className="relative">
                                <div className="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                    <User className="h-5 w-5 text-[#404751]/50" />
                                </div>
                                <input
                                    id="name"
                                    type="text"
                                    value={data.name}
                                    onChange={(e) => {
                                        setData('name', e.target.value);
                                        clearErrors('name');
                                    }}
                                    required
                                    className={`w-full bg-[#f0f2f5] neo-sunken rounded-xl border pl-11 pr-4 py-3.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#067ac1]/20 transition-all ${errors.name ? 'border-red-300 focus:ring-red-500/20' : 'border-white/40'}`}
                                />
                            </div>
                            {errors.name && (
                                <p className="text-sm font-medium text-red-500 mt-1 pl-1">
                                    {errors.name.includes('required') ? 'Nama wajib diisi.' : errors.name}
                                </p>
                            )}
                        </div>

                        {/* Email Field */}
                        <div className="grid gap-2">
                            <label htmlFor="email" className="text-xs font-semibold text-[#404751]/70 pl-1 uppercase tracking-[0.03em]">
                                Alamat Email <span className="text-red-400">*</span>
                            </label>
                            <div className="relative">
                                <div className="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                    <Mail className="h-5 w-5 text-[#404751]/50" />
                                </div>
                                <input
                                    id="email"
                                    type="email"
                                    value={data.email}
                                    onChange={(e) => {
                                        setData('email', e.target.value);
                                        clearErrors('email');
                                    }}
                                    required
                                    className={`w-full bg-[#f0f2f5] neo-sunken rounded-xl border pl-11 pr-4 py-3.5 text-sm focus:outline-none focus:ring-2 focus:ring-[#067ac1]/20 transition-all ${errors.email ? 'border-red-300 focus:ring-red-500/20' : 'border-white/40'}`}
                                />
                            </div>
                            {errors.email && (
                                <p className="text-sm font-medium text-red-500 mt-1 pl-1">
                                    {errors.email.includes('required') ? 'Email wajib diisi.' :
                                     errors.email.includes('unique') ? 'Email tersebut sudah digunakan.' :
                                     errors.email.includes('format') ? 'Format email tidak valid.' : errors.email}
                                </p>
                            )}
                        </div>

                        {/* Unverified Email Warning */}
                        {mustVerifyEmail && auth.user.email_verified_at === null && (
                            <div className="mt-2 p-4 rounded-xl bg-amber-50 border border-amber-200 text-sm">
                                <div className="flex items-start gap-3">
                                    <ShieldAlert className="w-5 h-5 text-amber-500 shrink-0 mt-0.5" />
                                    <div>
                                        <p className="text-amber-800 mb-1">
                                            Alamat email Anda belum diverifikasi.
                                        </p>
                                        <Link
                                            href={send()}
                                            method="post"
                                            as="button"
                                            className="text-amber-600 font-semibold hover:text-amber-800 underline underline-offset-2 transition-colors"
                                        >
                                            Kirim ulang email verifikasi
                                        </Link>

                                        {status === 'verification-link-sent' && (
                                            <p className="mt-2 text-green-600 font-medium">
                                                Tautan verifikasi baru telah dikirim ke alamat email Anda.
                                            </p>
                                        )}
                                    </div>
                                </div>
                            </div>
                        )}

                        <div className="mt-4 border-t border-white/40 pt-6">
                            <button
                                type="submit"
                                disabled={processing}
                                className="w-full flex items-center justify-center gap-2 h-[52px] px-6 bg-[#067ac1] text-white neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 uppercase disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                {processing && <Spinner className="w-4 h-4" />}
                                {processing ? 'MENYIMPAN...' : 'SIMPAN PERUBAHAN'}
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </VisitorDashboardLayout>
    );
}

VisitorProfile.layout = null;