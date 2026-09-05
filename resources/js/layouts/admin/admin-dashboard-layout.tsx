import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    Briefcase,
    CalendarDays,
    ClipboardCheck,
    Clock,
    UserCheck,
    Layers,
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
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { edit as editProfile } from '@/routes/profile';

type Props = {
    children: React.ReactNode;
    /**
     * 'admin' → Portal Admin branding, admin nav order.
     * 'staff' → Portal Staff branding, operational-first nav order.
     * 'front_office' → Portal Front Office branding, front office operational nav order.
     */
    variant?: 'admin' | 'staff' | 'front_office';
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
    { href: '/staff-attendances', icon: UserCheck, label: 'Absensi Pegawai' },
    { href: '/feedback', icon: MessageSquare, label: 'Feedback' },
];

const frontOfficePrimaryNavigation: NavigationItem[] = [
    { href: '/dashboard', icon: LayoutDashboard, label: 'Beranda' },
    { href: '/visitors', icon: Users, label: 'Pengunjung' },
    { href: '/appointments', icon: CalendarDays, label: 'Janji Temu' },
    { href: '/visits', icon: ClipboardCheck, label: 'Kunjungan' },
    { href: '/staff-attendances', icon: UserCheck, label: 'Absensi Pegawai' },
];

// Staff is an operational workspace: appointments and visits lead, the rest follow.
const staffPrimaryNavigation: NavigationItem[] = [
    { href: '/dashboard', icon: LayoutDashboard, label: 'Beranda' },
    { href: '/appointments', icon: CalendarDays, label: 'Janji Temu' },
    { href: '/visits', icon: ClipboardCheck, label: 'Kunjungan' },
    { href: '/feedback', icon: MessageSquare, label: 'Feedback' },
];

const secondaryNavigation: NavigationItem[] = [
    { href: editProfile().url, icon: UserCircle, label: 'Profil' },
];

const brand = (variant: 'admin' | 'staff' | 'front_office') => {
    switch (variant) {
        case 'staff':
            return { portal: 'Portal Staff', mobileMenu: 'Menu Staff' };
        case 'front_office':
            return { portal: 'Portal Front Office', mobileMenu: 'Menu Front Office' };
        default:
            return { portal: 'Portal Admin', mobileMenu: 'Menu Admin' };
    }
};

export default function AdminDashboardLayout({
    children,
    variant = 'admin',
}: Props) {
    const { auth } = usePage().props as {
        auth: {
            user?: {
                name?: string;
                email?: string;
            };
            can?: {
                manageUsers?: boolean;
                manageStaff?: boolean;
                managePositions?: boolean;
                manageServices?: boolean;
                manageServiceHours?: boolean;
            };
            notifications?: {
                unread_count?: number;
            };
        };
    };
    const { url } = usePage();
    const [mobileOpen, setMobileOpen] = useState(false);
    const [logoutModalOpen, setLogoutModalOpen] = useState(false);
    const { post: logoutPost, processing: logoutProcessing } = useForm();

    const primaryNavigation =
        variant === 'staff'
            ? staffPrimaryNavigation
            : variant === 'front_office'
              ? frontOfficePrimaryNavigation
              : adminPrimaryNavigation;
    const branding = brand(variant);
    const hasUnreadNotifications = (auth.notifications?.unread_count ?? 0) > 0;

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

    const NavLink = ({ href, icon: Icon, label }: NavigationItem) => {
        const showUnreadIndicator =
            href === '/dashboard' && hasUnreadNotifications;

        return (
            <Link
                href={href}
                onClick={() => setMobileOpen(false)}
                className={`flex items-center gap-3 rounded-xl px-4 py-3 transition-[color,background-color,border-color,box-shadow] duration-150 ease-out ${
                    isCurrentRoute(href)
                        ? 'bg-primary/10 font-semibold text-primary'
                        : 'text-muted-foreground hover:bg-primary/5 hover:text-primary'
                }`}
            >
                <span className="relative flex h-5 w-5 shrink-0 items-center justify-center">
                    <Icon className="h-5 w-5" />
                    {showUnreadIndicator ? (
                        <span
                            className="absolute -top-0.5 -right-0.5 h-2 w-2 animate-in rounded-full bg-destructive ring-2 ring-card duration-150 fade-in-0 zoom-in-50 motion-reduce:animate-none"
                            aria-hidden="true"
                            data-testid="unread-notification-dot"
                        />
                    ) : null}
                </span>
                <span className="truncate">{label}</span>
                {showUnreadIndicator ? (
                    <span className="sr-only">
                        Ada notifikasi yang belum dibaca
                    </span>
                ) : null}
            </Link>
        );
    };

    const SidebarContent = ({ mobile = false }: { mobile?: boolean }) => (
        <>
            <div className="shrink-0 p-6">
                <Link href="/" className="flex items-center gap-3">
                    <div className="neo-raised flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-card p-1.5">
                        <img
                            alt="Logo"
                            className="h-full w-full rounded-full object-contain"
                            src="/logo-kemdiktisaintek.webp"
                        />
                    </div>
                    <div className="min-w-0">
                        <p className="text-sm leading-tight font-bold tracking-tight text-primary">
                            Direktorat
                            <br />
                            Sumber Daya
                        </p>
                        <p className="mt-1 text-[11px] font-medium tracking-[0.08em] text-muted-foreground uppercase">
                            {branding.portal}
                        </p>
                    </div>
                </Link>
            </div>

            <div className="flex flex-1 flex-col overflow-y-auto px-4 py-2">
                <div className="neo-sunken mb-4 flex flex-col rounded-xl border border-border bg-card px-4 py-3">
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
                        <NavLink
                            href="/users"
                            icon={UserCog}
                            label="Manajemen Pengguna"
                        />
                    )}
                    {auth.can?.manageStaff && (
                        <NavLink
                            href="/staff"
                            icon={Users}
                            label="Master Pegawai"
                        />
                    )}
                    {auth.can?.managePositions && (
                        <NavLink
                            href="/positions"
                            icon={Briefcase}
                            label="Kelola Jabatan"
                        />
                    )}
                    {auth.can?.manageServices && (
                        <NavLink
                            href="/services"
                            icon={Layers}
                            label="Manajemen Layanan"
                        />
                    )}
                    {auth.can?.manageServiceHours && (
                        <NavLink
                            href="/service-hours"
                            icon={Clock}
                            label="Kelola Waktu Layanan"
                        />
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

            {mobile ? null : (
                <div className="pointer-events-none absolute inset-y-0 right-0 w-px bg-white/40" />
            )}
        </>
    );

    return (
        <div className="relative flex min-h-svh w-full overflow-x-hidden bg-card font-sans text-foreground">
            <div className="neo-bg-shape-1 fixed" aria-hidden="true" />
            <div className="neo-bg-shape-2 fixed" aria-hidden="true" />
            <div className="neo-bg-shape-3 fixed" aria-hidden="true" />

            <aside className="neo-raised fixed z-20 hidden h-full w-64 flex-col border-r border-border bg-card md:flex">
                <SidebarContent />
            </aside>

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
                                className="neo-raised hover:shadow-neo-subtle active:neo-recessed flex h-[52px] flex-1 items-center justify-center rounded-xl bg-card px-4 text-sm font-semibold tracking-[0.05em] text-muted-foreground transition-[color,background-color,box-shadow] duration-150 focus:ring-2 focus:ring-ring focus:outline-none disabled:opacity-50"
                            >
                                Batal
                            </button>
                            <button
                                type="button"
                                onClick={handleLogout}
                                disabled={logoutProcessing}
                                className="flex h-[52px] flex-1 items-center justify-center gap-2 rounded-xl bg-destructive px-4 text-sm font-semibold tracking-[0.05em] text-destructive-foreground transition-[background-color,transform,opacity] duration-150 hover:bg-destructive/90 focus:ring-2 focus:ring-destructive/30 focus:outline-none active:scale-[0.98] disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {logoutProcessing ? (
                                    <Spinner className="h-4 w-4" />
                                ) : null}
                                {logoutProcessing ? 'Memproses...' : 'Keluar'}
                            </button>
                        </div>
                </DialogContent>
            </Dialog>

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
                        {branding.portal}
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

            {mobileOpen ? (
                <div className="fixed inset-0 z-50 flex animate-in bg-foreground/20 backdrop-blur-sm duration-200 fade-in-0 md:hidden">
                    <div className="neo-raised flex h-full w-64 animate-in flex-col bg-card duration-250 ease-out slide-in-from-left">
                        <div className="flex items-center justify-between border-b border-border p-4">
                            <span className="font-bold tracking-tight text-primary">
                                {branding.mobileMenu}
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
                        <SidebarContent mobile />
                    </div>
                    <div
                        className="flex-1"
                        onClick={() => setMobileOpen(false)}
                    />
                </div>
            ) : null}

            <main
                key={url}
                className="relative z-10 flex min-h-svh w-full min-w-0 flex-1 animate-in flex-col pt-16 duration-150 ease-out fade-in-0 md:ml-64 md:pt-0"
            >
                {children}
            </main>
        </div>
    );
}
