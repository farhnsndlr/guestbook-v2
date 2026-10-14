import { Link, usePage, router, useForm } from '@inertiajs/react';
import {
    Home,
    User as UserIcon,
    LogOut,
    Menu,
    X,
    AlertCircle,
    MessageSquare,
    History,
} from 'lucide-react';
import { useState } from 'react';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Sheet, SheetContent, SheetTrigger } from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { dashboard, logout } from '@/routes';

type Props = {
    children: React.ReactNode;
};

export default function VisitorDashboardLayout({ children }: Props) {
    const { auth } = usePage().props as any;
    const [mobileOpen, setMobileOpen] = useState(false);
    const [logoutModalOpen, setLogoutModalOpen] = useState(false);
    const { post: logoutPost, processing: logoutProcessing } = useForm();
    const { url } = usePage();

    const handleLogout = () => {
        logoutPost(logout().url, {
            onSuccess: () => router.flushAll(),
        });
    };

    const isCurrentRoute = (path: string) => {
        if (path === '/dashboard') {
            return url.startsWith('/dashboard');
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

    const renderNavLinks = () => (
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
                href="/riwayat"
                onClick={() => setMobileOpen(false)}
                className={`flex items-center gap-3 rounded-xl px-4 py-3 transition-all ${
                    isCurrentRoute('/riwayat')
                        ? 'bg-primary/10 font-semibold text-primary'
                        : 'text-muted-foreground hover:bg-primary/5 hover:text-primary'
                }`}
            >
                <History className="h-5 w-5 shrink-0" />
                <span className="truncate">Riwayat Pertemuan</span>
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
    const renderNavProfile = () => (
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

    const renderSidebarBranding = () => (
        <div className="shrink-0 p-6">
            <Link href={dashboard()} className="flex items-center gap-3">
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
        <div className="relative min-h-svh w-full min-w-0 overflow-x-hidden bg-card font-sans text-foreground">
            {/* Abstract Background Shapes */}
            <div
                className="neo-bg-shape-1 fixed hidden md:block"
                aria-hidden="true"
            />
            <div
                className="neo-bg-shape-2 fixed hidden md:block"
                aria-hidden="true"
            />
            <div
                className="neo-bg-shape-3 fixed hidden md:block"
                aria-hidden="true"
            />

            {/* Desktop Sidebar */}
            <aside className="neo-raised fixed z-20 hidden h-full w-64 flex-col border-r border-border bg-card md:flex">
                {renderSidebarBranding()}

                <div className="sidebar-scrollable mt-2 flex flex-1 flex-col overflow-y-auto px-4 py-2">
                    <div className="neo-sunken mb-4 flex flex-col rounded-xl border border-border bg-card px-4 py-3">
                        <span className="truncate text-sm font-semibold text-foreground">
                            {auth.user?.name}
                        </span>
                        <span className="truncate text-xs text-muted-foreground">
                            {auth.user?.email}
                        </span>
                    </div>

                    <nav className="flex flex-col gap-1">
                        {renderNavLinks()}
                        {renderNavProfile()}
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
            <header className="neo-raised fixed inset-x-0 top-0 z-30 flex h-16 min-w-0 items-center gap-2 border-b border-border bg-card/90 px-3 backdrop-blur sm:px-4 md:hidden">
                <Link
                    href={dashboard()}
                    className="flex min-w-0 flex-1 items-center gap-2 overflow-hidden"
                >
                    <div className="neo-raised flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-card p-1">
                        <img
                            alt="Logo"
                            className="h-full w-full rounded-full object-contain"
                            src="/logo-kemdiktisaintek.webp"
                        />
                    </div>
                    <span className="truncate text-sm font-bold tracking-tight text-primary">
                        Portal Tamu
                    </span>
                </Link>
                <Sheet open={mobileOpen} onOpenChange={setMobileOpen}>
                    <SheetTrigger asChild>
                        <button
                            type="button"
                            aria-label="Buka menu"
                            aria-expanded={mobileOpen}
                            aria-controls="mobile-navigation"
                            className="neo-raised active:neo-recessed ml-auto flex size-11 shrink-0 items-center justify-center rounded-xl text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        >
                            <Menu className="h-5 w-5" />
                        </button>
                    </SheetTrigger>
                    <SheetContent
                        id="mobile-navigation"
                        side="left"
                        aria-label="Menu Pengunjung"
                        className="w-64 gap-0 border-r border-border bg-card p-0 [&>button]:hidden"
                    >
                        <div className="flex shrink-0 items-center justify-between border-b border-border p-4">
                            <span className="font-bold tracking-tight text-primary">
                                Menu Pengunjung
                            </span>
                            <button
                                type="button"
                                onClick={() => setMobileOpen(false)}
                                aria-label="Tutup menu"
                                className="neo-raised active:neo-recessed flex size-11 items-center justify-center rounded-xl text-muted-foreground"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                        {renderSidebarBranding()}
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
                                {renderNavLinks()}
                                {renderNavProfile()}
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
                    </SheetContent>
                </Sheet>
            </header>

            {/* Main Content */}
            <main
                key={url}
                className="relative z-10 flex min-h-svh w-full max-w-full min-w-0 animate-in flex-col pt-16 duration-150 ease-out fade-in-0 md:ml-64 md:w-[calc(100%-16rem)] md:pt-0"
            >
                {children}
            </main>
        </div>
    );
}
