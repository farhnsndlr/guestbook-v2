import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    CalendarDays,
    ClipboardCheck,
    LayoutDashboard,
    LogOut,
    Menu,
    MessageSquare,
    UserCircle,
    UserCog,
    Users,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { edit as editProfile } from '@/routes/profile';

type Props = {
    children: React.ReactNode;
    /**
     * 'admin' → Portal Admin branding, admin nav order.
     * 'staff' → Portal Staff branding, operational-first nav order.
     */
    variant?: 'admin' | 'staff';
};

type NavigationItem = {
    href: string;
    icon: React.ComponentType<{ className?: string }>;
    label: string;
};

const adminPrimaryNavigation: NavigationItem[] = [
    { href: '/dashboard', icon: LayoutDashboard, label: 'Beranda' },
    { href: '/visitors', icon: Users, label: 'Pengunjung' },
    { href: '/appointments', icon: CalendarDays, label: 'Janji Temu' },
    { href: '/visits', icon: ClipboardCheck, label: 'Kunjungan' },
    { href: '/feedback', icon: MessageSquare, label: 'Feedback' },
];

// Staff is an operational workspace: appointments and visits lead, the rest follow.
const staffPrimaryNavigation: NavigationItem[] = [
    { href: '/dashboard', icon: LayoutDashboard, label: 'Beranda' },
    { href: '/appointments', icon: CalendarDays, label: 'Janji Temu' },
    { href: '/visits', icon: ClipboardCheck, label: 'Kunjungan' },
    { href: '/visitors', icon: Users, label: 'Pengunjung' },
    { href: '/feedback', icon: MessageSquare, label: 'Feedback' },
];

const secondaryNavigation: NavigationItem[] = [
    { href: editProfile().url, icon: UserCircle, label: 'Profil' },
];

const brand = (variant: 'admin' | 'staff') =>
    variant === 'staff'
        ? { portal: 'Portal Staff', mobileMenu: 'Menu Staff' }
        : { portal: 'Portal Admin', mobileMenu: 'Menu Admin' };

export default function AdminDashboardLayout({ children, variant = 'admin' }: Props) {
    const { auth } = usePage().props as {
        auth: {
            user?: {
                name?: string;
                email?: string;
            };
            can?: {
                manageUsers?: boolean;
            };
        };
    };
    const { url } = usePage();
    const [mobileOpen, setMobileOpen] = useState(false);
    const [logoutModalOpen, setLogoutModalOpen] = useState(false);
    const { post: logoutPost, processing: logoutProcessing } = useForm();

    const primaryNavigation = variant === 'staff' ? staffPrimaryNavigation : adminPrimaryNavigation;
    const branding = brand(variant);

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

    const isCurrentRoute = (path: string): boolean => {
        if (path === '/dashboard') {
            return url === '/dashboard' || url.startsWith('/dashboard/');
        }

        return url === path || url.startsWith(`${path}/`);
    };

    const NavLink = ({ href, icon: Icon, label }: NavigationItem) => (
        <Link
            href={href}
            onClick={() => setMobileOpen(false)}
            className={`flex items-center gap-3 rounded-xl px-4 py-3 transition-[color,background-color,border-color,box-shadow] duration-150 ease-out ${
                isCurrentRoute(href)
                    ? 'bg-primary/10 text-primary font-semibold'
                    : 'text-muted-foreground hover:bg-primary/5 hover:text-primary'
            }`}
        >
            <Icon className="h-5 w-5 shrink-0" />
            <span className="truncate">{label}</span>
        </Link>
    );

    const SidebarContent = ({ mobile = false }: { mobile?: boolean }) => (
        <>
            <div className="p-6 shrink-0">
                <Link href="/" className="flex items-center gap-3">
                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-card p-1.5 neo-raised">
                        <img
                            alt="Logo"
                            className="h-full w-full rounded-full object-contain"
                            src="/logo-kemdiktisaintek.webp"
                        />
                    </div>
                    <div className="min-w-0">
                        <p className="text-sm font-bold leading-tight tracking-tight text-primary">
                            Direktorat
                            <br />
                            Sumber Daya
                        </p>
                        <p className="mt-1 text-[11px] font-medium uppercase tracking-[0.08em] text-muted-foreground">
                            {branding.portal}
                        </p>
                    </div>
                </Link>
            </div>

            <div className="flex flex-1 flex-col overflow-y-auto px-4 py-2">
                <div className="mb-4 flex flex-col rounded-xl border border-border bg-card px-4 py-3 neo-sunken">
                    <span className="truncate text-sm font-semibold text-foreground">
                        {auth.user?.name}
                    </span>
                    <span className="truncate text-xs text-muted-foreground">
                        {auth.user?.email}
                    </span>
                </div>

                <nav className="flex flex-col gap-1">
                    {primaryNavigation.map((item) => (
                        <NavLink key={item.href} {...item} />
                    ))}
                    {auth.can?.manageUsers && (
                        <NavLink href="/users" icon={UserCog} label="Manajemen Pengguna" />
                    )}
                </nav>

                <div className="my-2 h-px rounded-full bg-white/60" />

                <nav className="flex flex-col gap-1">
                    {secondaryNavigation.map((item) => (
                        <NavLink key={item.href} {...item} />
                    ))}
                </nav>
            </div>

            <div className="mt-auto shrink-0 border-t border-border p-4">
                <button
                    type="button"
                    onClick={() => {
                        setMobileOpen(false);
                        setLogoutModalOpen(true);
                    }}
                    className="flex w-full items-center gap-3 rounded-xl px-4 py-3 text-left text-muted-foreground transition-[color,background-color] duration-150 hover:bg-destructive/10 hover:text-destructive"
                >
                    <LogOut className="h-5 w-5 shrink-0" />
                    <span className="font-medium">Keluar</span>
                </button>
            </div>

            {mobile ? null : <div className="pointer-events-none absolute inset-y-0 right-0 w-px bg-white/40" />}
        </>
    );

    return (
        <div className="relative flex min-h-svh bg-card font-sans text-foreground overflow-x-hidden w-full">
            <div className="neo-bg-shape-1 fixed" aria-hidden="true" />
            <div className="neo-bg-shape-2 fixed" aria-hidden="true" />
            <div className="neo-bg-shape-3 fixed" aria-hidden="true" />

            <aside className="fixed z-20 hidden h-full w-64 flex-col border-r border-border bg-card neo-raised md:flex">
                <SidebarContent />
            </aside>

            {logoutModalOpen ? (
                <div
                    className="fixed inset-0 z-[60] flex items-center justify-center bg-black/25 p-4 backdrop-blur-md animate-in fade-in-0 duration-200 ease-out motion-reduce:animate-none sm:p-6"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="logout-modal-title"
                >
                    <div className="flex w-full max-w-sm flex-col items-center rounded-2xl border border-white/50 bg-card p-6 text-center shadow-[0_24px_70px_-24px_rgba(13,28,46,0.42),0_10px_28px_-16px_rgba(13,28,46,0.24)] animate-in fade-in-0 zoom-in-[0.97] slide-in-from-bottom-2 duration-200 ease-out motion-reduce:animate-none sm:rounded-3xl sm:p-8">
                        <div className="mb-5 flex h-16 w-16 items-center justify-center rounded-full border border-border bg-card text-destructive neo-sunken sm:mb-6 sm:h-20 sm:w-20">
                            <AlertCircle className="h-8 w-8 opacity-90 sm:h-10 sm:w-10" strokeWidth={1.5} />
                        </div>
                        <h3 id="logout-modal-title" className="mb-3 text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                            Keluar dari Akun?
                        </h3>
                        <p className="mb-8 text-sm leading-relaxed text-muted-foreground">
                            Apakah Anda yakin ingin keluar dari akun Anda?
                        </p>

                        <div className="flex w-full gap-3">
                            <button
                                type="button"
                                onClick={() => setLogoutModalOpen(false)}
                                disabled={logoutProcessing}
                                className="flex h-[52px] flex-1 items-center justify-center rounded-xl bg-card px-4 text-sm font-semibold tracking-[0.05em] text-muted-foreground transition-[color,background-color,box-shadow] duration-150 neo-raised hover:shadow-neo-subtle focus:outline-none focus:ring-2 focus:ring-ring active:neo-recessed disabled:opacity-50"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                onClick={handleLogout}
                                disabled={logoutProcessing}
                                className="flex h-[52px] flex-1 items-center justify-center gap-2 rounded-xl bg-destructive px-4 text-sm font-semibold tracking-[0.05em] text-destructive-foreground transition-[background-color,transform,opacity] duration-150 hover:bg-destructive/90 focus:outline-none focus:ring-2 focus:ring-destructive/30 active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {logoutProcessing ? <Spinner className="h-4 w-4" /> : null}
                                {logoutProcessing ? 'Memproses...' : 'Keluar'}
                            </button>
                        </div>
                    </div>
                    <div
                        className="absolute inset-0 -z-10"
                        onClick={() => !logoutProcessing && setLogoutModalOpen(false)}
                    />
                </div>
            ) : null}

            <div className="fixed top-0 z-30 flex h-16 w-full items-center justify-between border-b border-border bg-card/90 px-4 backdrop-blur neo-raised md:hidden">
                <Link href="/" className="flex items-center gap-2">
                    <div className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-card p-1 neo-raised">
                        <img
                            alt="Logo"
                            className="h-full w-full rounded-full object-contain"
                            src="/logo-kemdiktisaintek.webp"
                        />
                    </div>
                    <span className="text-sm font-bold tracking-tight text-primary">{branding.portal}</span>
                </Link>
                <button
                    type="button"
                    onClick={() => setMobileOpen(true)}
                    aria-label="Buka menu"
                    className="flex h-10 w-10 items-center justify-center rounded-xl text-muted-foreground neo-raised active:neo-recessed"
                >
                    <Menu className="h-5 w-5" />
                </button>
            </div>

            {mobileOpen ? (
                <div className="fixed inset-0 z-50 flex bg-foreground/20 backdrop-blur-sm md:hidden animate-in fade-in-0 duration-200">
                    <div className="flex h-full w-64 flex-col bg-card neo-raised animate-in slide-in-from-left duration-250 ease-out">
                        <div className="flex items-center justify-between border-b border-border p-4">
                            <span className="font-bold tracking-tight text-primary">{branding.mobileMenu}</span>
                            <button
                                type="button"
                                onClick={() => setMobileOpen(false)}
                                aria-label="Tutup menu"
                                className="flex h-8 w-8 items-center justify-center rounded-xl text-muted-foreground neo-raised active:neo-recessed"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                        <SidebarContent mobile />
                    </div>
                    <div className="flex-1" onClick={() => setMobileOpen(false)} />
                </div>
            ) : null}

            <main key={url} className="relative z-10 flex min-h-svh w-full min-w-0 flex-1 flex-col pt-16 md:ml-64 md:pt-0 animate-in fade-in-0 duration-150 ease-out">
                {children}
            </main>
        </div>
    );
}
