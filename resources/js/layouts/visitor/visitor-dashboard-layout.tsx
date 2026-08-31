import { Link, usePage, router, useForm } from '@inertiajs/react';
import { Home, Calendar, User as UserIcon, LogOut, Menu, X, AlertCircle, MessageSquare } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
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
                        ? 'bg-primary/10 text-primary font-semibold'
                        : 'text-muted-foreground hover:bg-primary/5 hover:text-primary'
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
                        ? 'bg-primary/10 text-primary font-semibold'
                        : 'text-muted-foreground hover:bg-primary/5 hover:text-primary'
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
                        ? 'bg-primary/10 text-primary font-semibold'
                        : 'text-muted-foreground hover:bg-primary/5 hover:text-primary'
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
            <div className="mt-3 border-t border-border pt-3" />
            <Link
                href="/settings/profile"
                onClick={() => setMobileOpen(false)}
                className={`flex items-center gap-3 px-4 py-3 rounded-xl transition-all ${
                    isCurrentRoute('/settings/profile')
                        ? 'bg-primary/10 text-primary font-semibold'
                        : 'text-muted-foreground hover:bg-primary/5 hover:text-primary'
                }`}
            >
                <UserIcon className="w-5 h-5 shrink-0" />
                <span className="truncate">Profil</span>
            </Link>
        </>
    );

    const SidebarBranding = () => (
        <div className="p-6 shrink-0">
            <Link href="/" className="flex items-center gap-3">
                <div className="w-10 h-10 neo-raised rounded-full flex items-center justify-center p-1.5 bg-card shrink-0">
                    <img alt="Logo" className="w-full h-full object-contain rounded-full" src="/logo-kemdiktisaintek.webp" />
                </div>
                <span className="font-bold text-primary tracking-tight leading-tight text-sm">
                    Direktorat<br />Sumber Daya
                </span>
            </Link>
        </div>
    );

    return (
        <div className="min-h-svh bg-card text-foreground font-sans flex relative overflow-x-hidden w-full">
            {/* Abstract Background Shapes */}
            <div className="neo-bg-shape-1 fixed" aria-hidden="true" />
            <div className="neo-bg-shape-2 fixed" aria-hidden="true" />
            <div className="neo-bg-shape-3 fixed" aria-hidden="true" />

            {/* Desktop Sidebar */}
            <aside className="hidden md:flex flex-col w-64 fixed h-full z-20 bg-card border-r border-border neo-raised">
                <SidebarBranding />

                <div className="px-4 py-2 mt-2 flex-1 overflow-y-auto flex flex-col">
                    <div className="px-4 py-3 neo-sunken rounded-xl border border-border flex flex-col mb-4 bg-card">
                        <span className="text-sm font-semibold text-foreground truncate">{auth.user?.name}</span>
                        <span className="text-xs text-muted-foreground truncate">{auth.user?.email}</span>
                    </div>

                    <nav className="flex flex-col gap-1">
                        <NavLinks />
                        <NavProfile />
                    </nav>
                </div>

                <div className="mt-auto p-4 border-t border-border shrink-0">
                    <button
                        type="button"
                        onClick={() => setLogoutModalOpen(true)}
                        className="w-full flex items-center gap-3 px-4 py-3 rounded-xl text-muted-foreground hover:bg-destructive/10 hover:text-destructive transition-all text-left"
                    >
                        <LogOut className="w-5 h-5 shrink-0" />
                        <span className="font-medium">Keluar</span>
                    </button>
                </div>
            </aside>

            {/* Logout Confirmation Modal */}
            <Dialog
                open={logoutModalOpen}
                onOpenChange={(nextOpen) => {
                    if (!nextOpen && !logoutProcessing) {
                        setLogoutModalOpen(false);
                    }
                }}
            >
                <DialogContent
                    onPointerDownOutside={(event) => {
                        if (logoutProcessing) {
                            event.preventDefault();
                        }
                    }}
                    onEscapeKeyDown={(event) => event.preventDefault()}
                    className="flex w-[calc(100%-2rem)] max-w-sm flex-col items-center gap-0 rounded-2xl bg-card p-6 text-center sm:rounded-3xl sm:p-8 [&>button]:hidden"
                >
                        <div className="w-16 h-16 sm:w-20 sm:h-20 mb-5 sm:mb-6 rounded-full bg-card neo-sunken flex items-center justify-center border border-border text-destructive">
                            <AlertCircle className="w-8 h-8 sm:w-10 sm:h-10 opacity-90" strokeWidth={1.5} />
                        </div>
                        <DialogTitle className="text-xl sm:text-2xl font-bold text-foreground tracking-tight mb-3">
                            Keluar dari Akun?
                        </DialogTitle>
                        <DialogDescription className="text-sm text-muted-foreground leading-relaxed mb-8">
                            Apakah Anda yakin ingin keluar dari akun Anda?
                        </DialogDescription>

                        <div className="flex gap-3 w-full">
                            <button
                                type="button"
                                onClick={() => setLogoutModalOpen(false)}
                                disabled={logoutProcessing}
                                className="flex-1 flex items-center justify-center h-[52px] px-4 bg-card text-muted-foreground neo-raised rounded-xl text-sm tracking-[0.05em] font-semibold hover:shadow-neo-subtle active:neo-recessed transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-ring disabled:opacity-50"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                onClick={handleLogout}
                                disabled={logoutProcessing}
                                className="flex-1 flex items-center justify-center gap-2 h-[52px] px-4 bg-destructive text-destructive-foreground rounded-xl shadow-sm text-sm tracking-[0.05em] font-semibold hover:bg-destructive/90 active:scale-[0.98] transition-all duration-200 focus:outline-none focus:ring-2 focus:ring-destructive/30 disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                {logoutProcessing && <Spinner className="w-4 h-4" />}
                                {logoutProcessing ? 'Memproses...' : 'Keluar'}
                            </button>
                        </div>
                </DialogContent>
            </Dialog>

            {/* Mobile Header */}
            <div className="md:hidden fixed top-0 w-full h-16 bg-card/90 backdrop-blur border-b border-border z-30 flex items-center justify-between px-4 neo-raised">
                <Link href="/" className="flex items-center gap-2">
                    <div className="w-8 h-8 neo-raised rounded-full flex items-center justify-center p-1 bg-card shrink-0">
                        <img alt="Logo" className="w-full h-full object-contain rounded-full" src="/logo-kemdiktisaintek.webp" />
                    </div>
                    <span className="font-bold text-primary tracking-tight text-sm">Portal Tamu</span>
                </Link>
                <button
                    type="button"
                    onClick={() => setMobileOpen(true)}
                    aria-label="Buka menu"
                    className="w-10 h-10 neo-raised rounded-xl flex items-center justify-center text-muted-foreground active:neo-recessed"
                >
                    <Menu className="w-5 h-5" />
                </button>
            </div>

            {/* Mobile Drawer */}
            {mobileOpen && (
                <div className="md:hidden fixed inset-0 z-50 bg-foreground/20 backdrop-blur-sm flex animate-in fade-in-0 duration-200">
                    <div className="w-64 h-full bg-card neo-raised flex flex-col animate-in slide-in-from-left duration-250 ease-out">
                        <div className="p-4 flex items-center justify-between border-b border-border shrink-0">
                            <span className="font-bold text-primary tracking-tight">Menu Pengunjung</span>
                            <button
                                type="button"
                                onClick={() => setMobileOpen(false)}
                                aria-label="Tutup menu"
                                className="w-8 h-8 neo-raised rounded-xl flex items-center justify-center text-muted-foreground active:neo-recessed"
                            >
                                <X className="w-4 h-4" />
                            </button>
                        </div>
                        <SidebarBranding />
                        <div className="p-4 flex-1 overflow-y-auto">
                            <div className="px-4 py-3 neo-sunken rounded-xl border border-border flex flex-col mb-4 bg-card">
                                <span className="text-sm font-semibold text-foreground truncate">{auth.user?.name}</span>
                                <span className="text-xs text-muted-foreground truncate">{auth.user?.email}</span>
                            </div>
                            <nav className="flex flex-col gap-1">
                                <NavLinks />
                                <NavProfile />
                            </nav>
                        </div>
                        <div className="mt-auto p-4 border-t border-border shrink-0">
                            <button
                                type="button"
                                onClick={() => {
                                    setMobileOpen(false);
                                    setLogoutModalOpen(true);
                                }}
                                className="w-full flex items-center gap-3 px-4 py-3 rounded-xl text-muted-foreground hover:bg-destructive/10 hover:text-destructive transition-all text-left"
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
