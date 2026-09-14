import { Link, usePage, router, useForm } from '@inertiajs/react';
import {
    Home,
    Calendar,
    User as UserIcon,
    LogOut,
    Menu,
    X,
    AlertCircle,
    MessageSquare,
    History,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';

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
        if (path === '/dashboard') {
            return url.startsWith('/dashboard');
        }

        // Appointment surfaces: index, detail, edit, and the /janji-temu create route.
        if (path === '/appointments') {
            return (
                url.startsWith('/appointments') || url.startsWith('/janji-temu')
            );
        }

        if (path === '/riwayat') {
            return url.startsWith('/riwayat');
        }

        if (path === '/feedback-saya') {
            return url.startsWith('/feedback-saya');
        }

        if (path === '/settings/profile') {
            return url.startsWith('/settings/profile');
        }

        return false;
    };

    const NavLinks = () => (
        <>
            <Link
                href="/dashboard"
                onClick={() => setMobileOpen(false)}
                className={`flex items-center gap-3 rounded-xl px-4 py-3 transition-all ${
                    isCurrentRoute('/dashboard')
                        ? 'bg-primary/10 font-semibold text-primary'
                        : 'text-muted-foreground hover:bg-primary/5 hover:text-primary'
                }`}
            >
                <Home className="h-5 w-5 shrink-0" />
                <span className="truncate">Beranda</span>
            </Link>
            <Link
                href="/appointments"
                onClick={() => setMobileOpen(false)}
                className={`flex items-center gap-3 rounded-xl px-4 py-3 transition-all ${
                    isCurrentRoute('/appointments')
                        ? 'bg-primary/10 font-semibold text-primary'
                        : 'text-muted-foreground hover:bg-primary/5 hover:text-primary'
                }`}
            >
                <Calendar className="h-5 w-5 shrink-0" />
                <span className="truncate">Janji Temu Saya</span>
            </Link>
            <Link
                href="/riwayat"
                onClick={() => setMobileOpen(false)}
                className={`flex items-center gap-3 rounded-xl px-4 py-3 transition-all ${
                    isCurrentRoute('/riwayat')
                        ? 'bg-primary/10 font-semibold text-primary'
                        : 'text-muted-foreground hover:bg-primary/5 hover:text-primary'
                }`}
            >
                <History className="h-5 w-5 shrink-0" />
                <span className="truncate">Riwayat Pertemuan Saya</span>
            </Link>
            <Link
                href="/feedback-saya"
                onClick={() => setMobileOpen(false)}
                className={`flex items-center gap-3 rounded-xl px-4 py-3 transition-all ${
                    isCurrentRoute('/feedback-saya')
                        ? 'bg-primary/10 font-semibold text-primary'
                        : 'text-muted-foreground hover:bg-primary/5 hover:text-primary'
                }`}
            >
                <MessageSquare className="h-5 w-5 shrink-0" />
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
                className={`flex items-center gap-3 rounded-xl px-4 py-3 transition-all ${
                    isCurrentRoute('/settings/profile')
                        ? 'bg-primary/10 font-semibold text-primary'
                        : 'text-muted-foreground hover:bg-primary/5 hover:text-primary'
                }`}
            >
                <UserIcon className="h-5 w-5 shrink-0" />
                <span className="truncate">Profil</span>
            </Link>
        </>
    );

    const SidebarBranding = () => (
        <div className="shrink-0 p-6">
            <Link href="/" className="flex items-center gap-3">
                <div className="neo-raised flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-card p-1.5">
                    <img
                        alt="Logo"
                        className="h-full w-full rounded-full object-contain"
                        src="/logo-kemdiktisaintek.webp"
                    />
                </div>
                <span className="text-sm leading-tight font-bold tracking-tight text-primary">
                    Direktorat
                    <br />
                    Sumber Daya
                </span>
            </Link>
        </div>
    );

    return (
        <div className="relative flex min-h-svh w-full overflow-x-hidden bg-card font-sans text-foreground">
            {/* Abstract Background Shapes */}
            <div className="neo-bg-shape-1 fixed" aria-hidden="true" />
            <div className="neo-bg-shape-2 fixed" aria-hidden="true" />
            <div className="neo-bg-shape-3 fixed" aria-hidden="true" />

            {/* Desktop Sidebar */}
            <aside className="neo-raised fixed z-20 hidden h-full w-64 flex-col border-r border-border bg-card md:flex">
                <SidebarBranding />

                <div className="mt-2 flex flex-1 flex-col overflow-y-auto px-4 py-2">
                    <div className="neo-sunken mb-4 flex flex-col rounded-xl border border-border bg-card px-4 py-3">
                        <span className="truncate text-sm font-semibold text-foreground">
                            {auth.user?.name}
                        </span>
                        <span className="truncate text-xs text-muted-foreground">
                            {auth.user?.email}
                        </span>
                    </div>

                    <nav className="flex flex-col gap-1">
                        <NavLinks />
                        <NavProfile />
                    </nav>
                </div>

                <div className="mt-auto shrink-0 border-t border-border p-4">
                    <button
                        type="button"
                        onClick={() => setLogoutModalOpen(true)}
                        className="flex w-full items-center gap-3 rounded-xl px-4 py-3 text-left text-muted-foreground transition-all hover:bg-destructive/10 hover:text-destructive"
                    >
                        <LogOut className="h-5 w-5 shrink-0" />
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
                    <div className="neo-sunken mb-5 flex h-16 w-16 items-center justify-center rounded-full border border-border bg-card text-destructive sm:mb-6 sm:h-20 sm:w-20">
                        <AlertCircle
                            className="h-8 w-8 opacity-90 sm:h-10 sm:w-10"
                            strokeWidth={1.5}
                        />
                    </div>
                    <DialogTitle className="mb-3 text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                        Keluar dari Akun?
                    </DialogTitle>
                    <DialogDescription className="mb-8 text-sm leading-relaxed text-muted-foreground">
                        Apakah Anda yakin ingin keluar dari akun Anda?
                    </DialogDescription>

                    <div className="flex w-full gap-3">
                        <button
                            type="button"
                            onClick={() => setLogoutModalOpen(false)}
                            disabled={logoutProcessing}
                            className="neo-raised hover:shadow-neo-subtle active:neo-recessed flex h-[52px] flex-1 items-center justify-center rounded-xl bg-card px-4 text-sm font-semibold tracking-[0.05em] text-muted-foreground transition-all duration-200 focus:ring-2 focus:ring-ring focus:outline-none disabled:opacity-50"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            onClick={handleLogout}
                            disabled={logoutProcessing}
                            className="flex h-[52px] flex-1 items-center justify-center gap-2 rounded-xl bg-destructive px-4 text-sm font-semibold tracking-[0.05em] text-destructive-foreground shadow-sm transition-all duration-200 hover:bg-destructive/90 focus:ring-2 focus:ring-destructive/30 focus:outline-none active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            {logoutProcessing && (
                                <Spinner className="h-4 w-4" />
                            )}
                            {logoutProcessing ? 'Memproses...' : 'Keluar'}
                        </button>
                    </div>
                </DialogContent>
            </Dialog>

            {/* Mobile Header */}
            <div className="neo-raised fixed top-0 z-30 flex h-16 w-full items-center justify-between border-b border-border bg-card/90 px-4 backdrop-blur md:hidden">
                <Link href="/" className="flex items-center gap-2">
                    <div className="neo-raised flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-card p-1">
                        <img
                            alt="Logo"
                            className="h-full w-full rounded-full object-contain"
                            src="/logo-kemdiktisaintek.webp"
                        />
                    </div>
                    <span className="text-sm font-bold tracking-tight text-primary">
                        Portal Tamu
                    </span>
                </Link>
                <button
                    type="button"
                    onClick={() => setMobileOpen(true)}
                    aria-label="Buka menu"
                    className="neo-raised active:neo-recessed flex h-10 w-10 items-center justify-center rounded-xl text-muted-foreground"
                >
                    <Menu className="h-5 w-5" />
                </button>
            </div>

            {/* Mobile Drawer */}
            {mobileOpen && (
                <div className="fixed inset-0 z-50 flex animate-in bg-foreground/20 backdrop-blur-sm duration-200 fade-in-0 md:hidden">
                    <div className="neo-raised flex h-full w-64 animate-in flex-col bg-card duration-250 ease-out slide-in-from-left">
                        <div className="flex shrink-0 items-center justify-between border-b border-border p-4">
                            <span className="font-bold tracking-tight text-primary">
                                Menu Pengunjung
                            </span>
                            <button
                                type="button"
                                onClick={() => setMobileOpen(false)}
                                aria-label="Tutup menu"
                                className="neo-raised active:neo-recessed flex h-8 w-8 items-center justify-center rounded-xl text-muted-foreground"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                        <SidebarBranding />
                        <div className="flex-1 overflow-y-auto p-4">
                            <div className="neo-sunken mb-4 flex flex-col rounded-xl border border-border bg-card px-4 py-3">
                                <span className="truncate text-sm font-semibold text-foreground">
                                    {auth.user?.name}
                                </span>
                                <span className="truncate text-xs text-muted-foreground">
                                    {auth.user?.email}
                                </span>
                            </div>
                            <nav className="flex flex-col gap-1">
                                <NavLinks />
                                <NavProfile />
                            </nav>
                        </div>
                        <div className="mt-auto shrink-0 border-t border-border p-4">
                            <button
                                type="button"
                                onClick={() => {
                                    setMobileOpen(false);
                                    setLogoutModalOpen(true);
                                }}
                                className="flex w-full items-center gap-3 rounded-xl px-4 py-3 text-left text-muted-foreground transition-all hover:bg-destructive/10 hover:text-destructive"
                            >
                                <LogOut className="h-5 w-5 shrink-0" />
                                <span className="font-medium">Keluar</span>
                            </button>
                        </div>
                    </div>
                    <div
                        className="flex-1"
                        onClick={() => setMobileOpen(false)}
                    />
                </div>
            )}

            {/* Main Content */}
            <main
                key={url}
                className="relative z-10 flex min-h-svh w-full min-w-0 flex-1 animate-in flex-col pt-16 duration-150 ease-out fade-in-0 md:ml-64 md:pt-0"
            >
                {children}
            </main>
        </div>
    );
}
