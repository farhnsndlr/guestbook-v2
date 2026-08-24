import { Link, usePage, router, useForm } from '@inertiajs/react';
import { Home, Calendar, User as UserIcon, LogOut, Menu, X, AlertCircle, MessageSquare } from 'lucide-react';
import { useEffect, useState } from 'react';
import { logout } from '@/routes';
import { Spinner } from '@/components/ui/spinner';

type Props = {
    children: React.ReactNode;
};

export default function VisitorDashboardLayout({ children }: Props) {
    const { auth } = usePage().props as any;
    const [mobileOpen, setMobileOpen] = useState(false);
    const [logoutModalOpen, setLogoutModalOpen] = useState(false);
    const { post: logoutPost, processing: logoutProcessing } = useForm();
    const { url } = usePage();

    useEffect(() => {
        if (mobileOpen) {
            document.body.style.overflow = 'hidden';
        } else {
            document.body.style.overflow = '';
        }
        return () => {
            document.body.style.overflow = '';
        };
    }, [mobileOpen]);

    const handleLogout = () => {
        logoutPost(logout().url, {
            onSuccess: () => router.flushAll(),
        });
    };

    const isCurrentRoute = (path: string) => {
        if (path === '/dashboard') return url.startsWith('/dashboard');
        // Appointment surfaces: index, detail, edit, and the /janji-temu create route.
        if (path === '/appointments') return url.startsWith('/appointments') || url.startsWith('/janji-temu');
        if (path === '/feedback') return url.startsWith('/feedback');
        if (path === '/settings/profile') return url.startsWith('/settings/profile');
        return false;
    };

    const NavLinks = () => (
        <>
            <Link
                href="/dashboard"
                onClick={() => setMobileOpen(false)}
                className={`flex items-center gap-3 px-4 py-3 rounded-xl transition-all ${
                    isCurrentRoute('/dashboard')
                        ? 'bg-[#067ac1]/10 text-[#067ac1] font-semibold'
                        : 'text-[#404751] hover:bg-[#067ac1]/5 hover:text-[#067ac1]'
                }`}
            >
                <Home className="w-5 h-5 shrink-0" />
                <span className="truncate">Beranda</span>
            </Link>
            <Link
                href="/appointments"
                onClick={() => setMobileOpen(false)}
                className={`flex items-center gap-3 px-4 py-3 rounded-xl transition-all ${
                    isCurrentRoute('/appointments')
                        ? 'bg-[#067ac1]/10 text-[#067ac1] font-semibold'
                        : 'text-[#404751] hover:bg-[#067ac1]/5 hover:text-[#067ac1]'
                }`}
            >
                <Calendar className="w-5 h-5 shrink-0" />
                <span className="truncate">Janji Temu Saya</span>
            </Link>
            <Link
                href="/feedback"
                onClick={() => setMobileOpen(false)}
                className={`flex items-center gap-3 px-4 py-3 rounded-xl transition-all ${
                    isCurrentRoute('/feedback')
                        ? 'bg-[#067ac1]/10 text-[#067ac1] font-semibold'
                        : 'text-[#404751] hover:bg-[#067ac1]/5 hover:text-[#067ac1]'
                }`}
            >
                <MessageSquare className="w-5 h-5 shrink-0" />
                <span className="truncate">Feedback</span>
            </Link>
        </>
    );

    // Secondary navigation: Profil, kept compact and adjacent to the primary
    // list with a slim divider (mirrors the AdminDashboardLayout pattern).
    const NavProfile = () => (
        <>
            <div className="mt-3 border-t border-white/40 pt-3" />
            <Link
                href="/settings/profile"
                onClick={() => setMobileOpen(false)}
                className={`flex items-center gap-3 px-4 py-3 rounded-xl transition-all ${
                    isCurrentRoute('/settings/profile')
                        ? 'bg-[#067ac1]/10 text-[#067ac1] font-semibold'
                        : 'text-[#404751] hover:bg-[#067ac1]/5 hover:text-[#067ac1]'
                }`}
            >
                <UserIcon className="w-5 h-5 shrink-0" />
                <span className="truncate">Profil</span>
            </Link>
        </>
    );

    return (
        <div className="min-h-svh bg-[#f0f2f5] text-[#0d1c2e] font-sans flex relative">
            {/* Abstract Background Shapes */}
            <div className="neo-bg-shape-1 fixed" aria-hidden="true" />
            <div className="neo-bg-shape-2 fixed" aria-hidden="true" />
            <div className="neo-bg-shape-3 fixed" aria-hidden="true" />

            {/* Desktop Sidebar */}
            <aside className="hidden md:flex flex-col w-64 fixed h-full z-20 bg-[#f0f2f5] border-r border-white/40 neo-raised">
                <div className="p-6 shrink-0">
                    <Link href="/" className="flex items-center gap-3">
                        <div className="w-10 h-10 neo-raised rounded-full flex items-center justify-center p-1.5 bg-[#f0f2f5] shrink-0">
                            <img alt="Logo" className="w-full h-full object-contain rounded-full" src="/logo-kemdiktisaintek.webp" />
                        </div>
                        <span className="font-bold text-[#067ac1] tracking-tight leading-tight text-sm">
                            Direktorat<br />Sumber Daya
                        </span>
                    </Link>
                </div>

                <div className="px-4 py-2 mt-2 flex-1 overflow-y-auto flex flex-col">
                    <div className="px-4 py-3 neo-sunken rounded-xl border border-white/40 flex flex-col mb-4 bg-[#f0f2f5]">
                        <span className="text-sm font-semibold text-[#0d1c2e] truncate">{auth.user?.name}</span>
                        <span className="text-xs text-[#404751] truncate">{auth.user?.email}</span>
                    </div>

                    <nav className="flex flex-col gap-1">
                        <NavLinks />
                        <NavProfile />
                    </nav>
                </div>

                <div className="mt-auto p-4 border-t border-white/30 shrink-0">
                    <button
                        type="button"
                        onClick={() => setLogoutModalOpen(true)}
                        className="w-full flex items-center gap-3 px-4 py-3 rounded-xl text-[#404751] hover:bg-red-50 hover:text-red-500 transition-all text-left"
                    >
                        <LogOut className="w-5 h-5 shrink-0" />
                        <span className="font-medium">Keluar</span>
                    </button>
                </div>
            </aside>

            {/* Logout Confirmation Modal */}
            {logoutModalOpen && (
                <div
                    className="fixed inset-0 z-[60] flex items-center justify-center bg-[#0d1c2e]/40 p-4 sm:p-6 transition-opacity animate-in fade-in-0 duration-200"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="logout-modal-title"
                >
                    <div className="bg-[#f0f2f5] neo-raised rounded-2xl sm:rounded-3xl p-6 sm:p-8 max-w-sm w-full border border-white/40 flex flex-col items-center text-center animate-in fade-in-0 zoom-in-95 duration-200 ease-out">
                        <div className="w-16 h-16 sm:w-20 sm:h-20 mb-5 sm:mb-6 rounded-full bg-[#f0f2f5] neo-sunken flex items-center justify-center border border-white/20 text-red-500">
                            <AlertCircle className="w-8 h-8 sm:w-10 sm:h-10 opacity-90" strokeWidth={1.5} />
                        </div>
                        <h3 id="logout-modal-title" className="text-xl sm:text-2xl font-bold text-[#0d1c2e] tracking-tight mb-3">
                            Keluar dari Akun?
                        </h3>
                        <p className="text-sm text-[#404751] leading-relaxed mb-8">
                            Apakah Anda yakin ingin keluar dari akun Anda?
                        </p>

                        <div className="flex gap-3 w-full">
                            <button
                                type="button"
                                onClick={() => setLogoutModalOpen(false)}
                                disabled={logoutProcessing}
                                className="flex-1 flex items-center justify-center h-[52px] px-4 bg-[#f0f2f5] text-[#404751] neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-[#067ac1]/30 disabled:opacity-50"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                onClick={handleLogout}
                                disabled={logoutProcessing}
                                className="flex-1 flex items-center justify-center gap-2 h-[52px] px-4 bg-red-500 text-white rounded-xl shadow-sm text-sm tracking-[0.05em] font-semibold hover:bg-red-600 active:scale-[0.98] transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-red-400/30 disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                {logoutProcessing && <Spinner className="w-4 h-4" />}
                                {logoutProcessing ? 'Memproses...' : 'Keluar'}
                            </button>
                        </div>
                    </div>
                    {/* Backdrop click handler */}
                    <div className="absolute inset-0 -z-10" onClick={() => !logoutProcessing && setLogoutModalOpen(false)} />
                </div>
            )}

            {/* Mobile Header */}
            <div className="md:hidden fixed top-0 w-full h-16 bg-[#f0f2f5]/90 backdrop-blur border-b border-white/40 z-30 flex items-center justify-between px-4 neo-raised">
                <Link href="/" className="flex items-center gap-2">
                    <div className="w-8 h-8 neo-raised rounded-full flex items-center justify-center p-1 bg-[#f0f2f5] shrink-0">
                        <img alt="Logo" className="w-full h-full object-contain rounded-full" src="/logo-kemdiktisaintek.webp" />
                    </div>
                    <span className="font-bold text-[#067ac1] tracking-tight text-sm">Portal Tamu</span>
                </Link>
                <button
                    type="button"
                    onClick={() => setMobileOpen(true)}
                    aria-label="Buka menu"
                    className="w-10 h-10 neo-raised rounded-xl flex items-center justify-center text-[#404751] active:neo-recessed"
                >
                    <Menu className="w-5 h-5" />
                </button>
            </div>

            {/* Mobile Drawer */}
            {mobileOpen && (
                <div className="md:hidden fixed inset-0 z-50 bg-[#0d1c2e]/20 backdrop-blur-sm flex animate-in fade-in-0 duration-200">
                    <div className="w-64 h-full bg-[#f0f2f5] neo-raised flex flex-col animate-in slide-in-from-left duration-250 ease-out">
                        <div className="p-4 flex items-center justify-between border-b border-white/30 shrink-0">
                            <span className="font-bold text-[#067ac1] tracking-tight">Menu Pengunjung</span>
                            <button
                                type="button"
                                onClick={() => setMobileOpen(false)}
                                aria-label="Tutup menu"
                                className="w-8 h-8 neo-raised rounded-xl flex items-center justify-center text-[#404751] active:neo-recessed"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>
                        <div className="p-4 flex-1 overflow-y-auto">
                            <div className="px-4 py-3 neo-sunken rounded-xl border border-white/40 flex flex-col mb-4 bg-[#f0f2f5]">
                                <span className="text-sm font-semibold text-[#0d1c2e] truncate">{auth.user?.name}</span>
                                <span className="text-xs text-[#404751] truncate">{auth.user?.email}</span>
                            </div>
                            <nav className="flex flex-col gap-1">
                                <NavLinks />
                                <NavProfile />
                            </nav>
                        </div>
                        <div className="mt-auto p-4 border-t border-white/30 shrink-0">
                            <button
                                type="button"
                                onClick={() => {
                                    setMobileOpen(false);
                                    setLogoutModalOpen(true);
                                }}
                                className="w-full flex items-center gap-3 px-4 py-3 rounded-xl text-[#404751] hover:bg-red-50 hover:text-red-500 transition-all text-left"
                            >
                                <LogOut className="w-5 h-5 shrink-0" />
                                <span className="font-medium">Keluar</span>
                            </button>
                        </div>
                    </div>
                    <div className="flex-1" onClick={() => setMobileOpen(false)} />
                </div>
            )}

            {/* Main Content */}
            <main key={url} className="flex-1 md:ml-64 relative z-10 pt-16 md:pt-0 min-h-svh flex flex-col w-full min-w-0 animate-in fade-in-0 duration-150 ease-out">
                {children}
            </main>
        </div>
    );
}