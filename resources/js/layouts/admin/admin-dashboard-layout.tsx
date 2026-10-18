import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
    Activity,
    AlertCircle,
    BarChart3,
    ChevronDown,
    History,
    Clock,
    UserCheck,
    Layers,
    LayoutDashboard,
    LogOut,
    Menu,
    ListOrdered,
    Mail,
    Settings,
    ShieldCheck,
    UserCog,
    Users,
    X,
} from 'lucide-react';
import { useState } from 'react';
import NotificationCenter from '@/components/notification-center';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Sheet, SheetContent, SheetTrigger } from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import { dashboard, logout } from '@/routes';
import { index as teamAttendanceIndex } from '@/routes/team-attendances';
import type { NotificationData } from '@/types';

type Props = {
    children: React.ReactNode;
    /**
     * 'admin' → Portal Admin branding, admin nav order.
     * 'staff' → Portal Staff branding, operational-first nav order.
     * 'front_office' → Portal Front Office branding, front office operational nav order.
     * 'secretary' → Portal Sekretaris branding, correspondence-first nav order.
     */
    variant?: 'admin' | 'staff' | 'front_office' | 'secretary';
};

type NavigationItem = {
    href: string;
    icon: React.ComponentType<{ className?: string }>;
    label: string;
};

const adminPrimaryNavigation: NavigationItem[] = [
    { href: '/dashboard', icon: LayoutDashboard, label: 'Beranda' },
    { href: '/daftar-antrean', icon: ListOrdered, label: 'Daftar Tiket' },
    { href: '/visitors', icon: Users, label: 'Pengunjung' },
    { href: '/riwayat', icon: History, label: 'Riwayat Pertemuan' },
    {
        href: teamAttendanceIndex.url(),
        icon: UserCheck,
        label: 'Kehadiran Tim Kerja',
    },
];

const frontOfficePrimaryNavigation: NavigationItem[] = [
    { href: '/dashboard', icon: LayoutDashboard, label: 'Beranda' },
    { href: '/daftar-antrean', icon: ListOrdered, label: 'Daftar Tiket' },
    { href: '/visitors', icon: Users, label: 'Pengunjung' },
    { href: '/riwayat', icon: History, label: 'Riwayat Pertemuan' },
    {
        href: teamAttendanceIndex.url(),
        icon: UserCheck,
        label: 'Kehadiran Tim Kerja',
    },
];

// Staff is an operational workspace: appointments and visits lead, the rest follow.
const staffPrimaryNavigation: NavigationItem[] = [
    { href: '/dashboard', icon: LayoutDashboard, label: 'Beranda' },
    { href: '/daftar-antrean', icon: ListOrdered, label: 'Daftar Tiket' },
    { href: '/riwayat', icon: History, label: 'Riwayat Pertemuan' },
];

const secretaryPrimaryNavigation: NavigationItem[] = [
    {
        href: '/secretary/dashboard',
        icon: LayoutDashboard,
        label: 'Dashboard',
    },
    {
        href: '/leadership-correspondences',
        icon: Mail,
        label: 'Korespondensi Pimpinan',
    },
    {
        href: '/secretary/statistics',
        icon: BarChart3,
        label: 'Statistik',
    },
];

const secondaryNavigation: NavigationItem[] = [
    { href: '/settings', icon: Settings, label: 'Pengaturan' },
];

const brand = (variant: 'admin' | 'staff' | 'front_office' | 'secretary') => {
    switch (variant) {
        case 'staff':
            return { portal: 'Portal Staff', mobileMenu: 'Menu Staff' };
        case 'front_office':
            return {
                portal: 'Portal Front Office',
                mobileMenu: 'Menu Front Office',
            };
        case 'secretary':
            return {
                portal: 'Portal Sekretaris',
                mobileMenu: 'Menu Sekretaris',
            };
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
                permissions?: string[];
            };
            can?: {
                manageUsers?: boolean;
                manageStaff?: boolean;
                managePositions?: boolean;
                manageTeams?: boolean;
                manageServices?: boolean;
                manageServiceOwnership?: boolean;
                manageServiceStaffMapping?: boolean;
                manageServiceHours?: boolean;
                manageGoogleCalendar?: boolean;
                viewMonitoring?: boolean;
                viewAssignedVisitors?: boolean;
            };
            notifications?: NotificationData;
        };
    };
    const { url } = usePage();
    const [mobileOpen, setMobileOpen] = useState(false);
    const [operationalOpen, setOperationalOpen] = useState(true);
    const [managementOpen, setManagementOpen] = useState(() =>
        [
            '/users',
            '/staff',
            '/teams',
            '/positions',
            '/services',
            '/service-ownership',
            '/service-hours',
        ].some((path) => url === path || url.startsWith(`${path}/`)),
    );
    const [logoutModalOpen, setLogoutModalOpen] = useState(false);
    const { post: logoutPost, processing: logoutProcessing } = useForm();

    const primaryNavigation =
        variant === 'staff'
            ? staffPrimaryNavigation
            : variant === 'front_office'
              ? frontOfficePrimaryNavigation
              : variant === 'secretary'
                ? secretaryPrimaryNavigation
                : adminPrimaryNavigation;
    const branding = brand(variant);
    const canViewCorrespondence =
        auth.user?.permissions?.includes('leadership-correspondence.view') ??
        false;
    const operationalNavigation = [
        ...primaryNavigation.slice(1),
        ...(variant !== 'secretary' && canViewCorrespondence
            ? [
                  {
                      href: '/leadership-correspondences',
                      icon: Mail,
                      label: 'Korespondensi Pimpinan',
                  },
              ]
            : []),
        ...(variant === 'staff' && auth.can?.viewAssignedVisitors
            ? [
                  {
                      href: '/pegawai/pengunjung',
                      icon: Users,
                      label: 'Pengunjung',
                  },
              ]
            : []),
        ...(auth.can?.viewMonitoring
            ? [
                  {
                      href: '/monitoring-layanan',
                      icon: Activity,
                      label: 'Monitoring Layanan',
                  },
              ]
            : []),
    ];
    const managementNavigation: NavigationItem[] =
        variant === 'secretary'
            ? []
            : [
                  ...(auth.can?.manageUsers
                      ? [{ href: '/users', icon: UserCog, label: 'Pengguna' }]
                      : []),
                  ...(auth.can?.manageStaff
                      ? [{ href: '/staff', icon: Users, label: 'Pegawai' }]
                      : []),
                  ...(auth.can?.manageTeams
                      ? [
                            {
                                href: '/teams',
                                icon: Users,
                                label: 'Tim Kerja',
                            },
                        ]
                      : []),
                  ...(auth.can?.manageServices
                      ? [{ href: '/services', icon: Layers, label: 'Layanan' }]
                      : []),
                  ...(auth.can?.manageServiceStaffMapping
                      ? [
                            {
                                href: '/service-staff-mapping',
                                icon: Users,
                                label: 'Mapping Pegawai–Layanan',
                            },
                        ]
                      : []),
                  ...(auth.can?.manageServiceOwnership
                      ? [
                            {
                                href: '/service-ownership',
                                icon: ShieldCheck,
                                label: 'Penanggung Jawab Layanan',
                            },
                        ]
                      : []),
                  ...(auth.can?.manageServiceHours
                      ? [
                            {
                                href: '/service-hours',
                                icon: Clock,
                                label: 'Jadwal Layanan',
                            },
                        ]
                      : []),
              ];

    const handleLogout = () => {
        logoutPost(logout().url, {
            onSuccess: () => router.flushAll(),
        });
    };

    const isCurrentRoute = (path: string): boolean => {
        if (path === '/dashboard') {
            return url === '/dashboard' || url.startsWith('/dashboard/');
        }

        if (path === '/riwayat') {
            return ['/riwayat', '/visits', '/appointments'].some(
                (route) => url === route || url.startsWith(`${route}/`),
            );
        }

        if (path === '/settings') {
            return url === '/settings' || url.startsWith('/settings/');
        }

        return url === path || url.startsWith(`${path}/`);
    };

    const NavLink = ({ href, icon: Icon, label }: NavigationItem) => {
        return (
            <Link
                href={href}
                onClick={() => setMobileOpen(false)}
                className={`flex items-center gap-3 rounded-xl px-4 py-3 transition-[color,background-color,border-color,box-shadow,transform] duration-200 ease-out ${
                    isCurrentRoute(href)
                        ? 'bg-primary/10 font-semibold text-primary shadow-[inset_2px_2px_5px_rgb(190_199_210/0.48),inset_-2px_-2px_5px_rgb(255_255_255/0.68)]'
                        : 'text-muted-foreground hover:bg-primary/5 hover:text-primary hover:shadow-[inset_1px_1px_3px_rgb(190_199_210/0.38),inset_-1px_-1px_3px_rgb(255_255_255/0.56)]'
                }`}
            >
                <span className="relative flex h-5 w-5 shrink-0 items-center justify-center">
                    <Icon className="h-5 w-5" />
                </span>
                <span className="min-w-0 whitespace-normal">{label}</span>
            </Link>
        );
    };

    const CollapsibleNavigationGroup = ({
        label,
        open,
        onToggle,
        items,
    }: {
        label: string;
        open: boolean;
        onToggle: () => void;
        items: NavigationItem[];
    }) => (
        <div>
            <button
                type="button"
                aria-expanded={open}
                onClick={onToggle}
                className="flex min-h-11 w-full items-center justify-between rounded-xl px-4 py-2.5 text-left text-xs font-bold tracking-[0.1em] text-muted-foreground uppercase transition-[color,background-color,box-shadow] duration-200 hover:bg-primary/5 hover:text-primary hover:shadow-[inset_1px_1px_3px_rgb(190_199_210/0.38),inset_-1px_-1px_3px_rgb(255_255_255/0.56)] focus-visible:ring-2 focus-visible:ring-primary/25 focus-visible:outline-none"
            >
                <span>{label}</span>
                <ChevronDown
                    className={`size-4 transition-transform duration-200 ${open ? 'rotate-180' : ''}`}
                />
            </button>
            <div
                className={`grid transition-[grid-template-rows,opacity] duration-200 ease-out ${open ? 'grid-rows-[1fr] opacity-100' : 'grid-rows-[0fr] opacity-0'}`}
            >
                <div className="overflow-hidden">
                    <div className="flex flex-col gap-1 pt-1 pl-2">
                        {items.map((item) => (
                            <NavLink key={item.href} {...item} />
                        ))}
                    </div>
                </div>
            </div>
        </div>
    );

    const renderSidebarContent = (mobile = false) => (
        <>
            <div
                className={
                    mobile ? 'shrink-0 px-5 pt-5 pr-14 pb-6' : 'shrink-0 p-6'
                }
            >
                <Link
                    href={
                        variant === 'secretary'
                            ? '/secretary/dashboard'
                            : dashboard()
                    }
                    className="flex min-w-0 items-center gap-3"
                >
                    <div className="neo-recessed flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-card p-1.5">
                        <img
                            alt="Logo"
                            className="h-full w-full rounded-full object-contain"
                            src="/logo-kemdiktisaintek.webp"
                        />
                    </div>
                    <div className="min-w-0">
                        <p className="text-sm leading-tight font-bold tracking-tight text-primary">
                            {mobile ? (
                                <>
                                    Direktorat
                                    <br />
                                    Sumber Daya
                                </>
                            ) : (
                                'Direktorat Sumber Daya'
                            )}
                        </p>
                        <p
                            className={`mt-1 text-[11px] font-medium tracking-[0.08em] text-muted-foreground ${mobile ? '' : 'uppercase'}`}
                        >
                            {branding.portal}
                        </p>
                    </div>
                </Link>
            </div>

            <div className="sidebar-scrollable flex flex-1 flex-col overflow-y-auto px-4 py-2">
                <div className="neo-subtle mb-4 flex flex-col rounded-xl border border-border bg-card px-4 py-3">
                    <span className="truncate text-sm font-semibold text-foreground">
                        {auth.user?.name}
                    </span>
                    <span className="truncate text-xs text-muted-foreground">
                        {auth.user?.email}
                    </span>
                </div>

                <nav className="flex flex-col gap-2">
                    {primaryNavigation.slice(0, 1).map((item) => (
                        <NavLink key={item.href} {...item} />
                    ))}
                    <CollapsibleNavigationGroup
                        label="Operasional"
                        open={operationalOpen}
                        onToggle={() => setOperationalOpen((open) => !open)}
                        items={operationalNavigation}
                    />
                    {managementNavigation.length > 0 && (
                        <CollapsibleNavigationGroup
                            label="Manajemen"
                            open={managementOpen}
                            onToggle={() => setManagementOpen((open) => !open)}
                            items={managementNavigation}
                        />
                    )}
                    {secondaryNavigation.map((item) => (
                        <NavLink key={item.href} {...item} />
                    ))}
                </nav>
            </div>

            <div className="mt-auto shrink-0 border-t border-border p-4">
                {!mobile && auth.notifications ? (
                    <div className="mb-2 flex items-center justify-between px-2">
                        <span className="text-xs font-semibold text-muted-foreground">
                            Notifikasi
                        </span>
                        <NotificationCenter data={auth.notifications} />
                    </div>
                ) : null}
                <button
                    type="button"
                    onClick={() => {
                        setMobileOpen(false);
                        setLogoutModalOpen(true);
                    }}
                    className="active:neo-recessed flex w-full items-center gap-3 rounded-xl px-4 py-3 text-left text-muted-foreground transition-[color,background-color,box-shadow] duration-200 hover:bg-destructive/10 hover:text-destructive"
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
        <div className="relative min-h-svh w-full min-w-0 overflow-x-hidden bg-card font-sans text-foreground">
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

            <aside className="neo-subtle fixed z-20 hidden h-full w-64 flex-col border-r border-border bg-card md:flex">
                {renderSidebarContent()}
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

            <header className="neo-raised fixed inset-x-0 top-0 z-30 flex h-16 min-w-0 items-center gap-2 border-b border-border bg-card/90 px-3 backdrop-blur sm:gap-3 sm:px-4 md:hidden">
                <Link
                    href={
                        variant === 'secretary'
                            ? '/secretary/dashboard'
                            : dashboard()
                    }
                    className="flex min-w-0 flex-1 items-center gap-2.5 overflow-hidden"
                >
                    <div className="neo-raised flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-card p-1">
                        <img
                            alt="Logo"
                            className="h-full w-full rounded-full object-contain"
                            src="/logo-kemdiktisaintek.webp"
                        />
                    </div>
                    <div className="min-w-0 leading-tight">
                        <p className="truncate text-[13px] font-bold tracking-tight text-primary sm:text-sm">
                            Direktorat Sumber Daya
                        </p>
                        <p className="mt-0.5 truncate text-[10px] font-medium tracking-[0.06em] text-muted-foreground sm:text-[11px]">
                            {branding.portal}
                        </p>
                    </div>
                </Link>
                <div className="ml-auto flex shrink-0 items-center gap-1">
                    {auth.notifications ? (
                        <NotificationCenter data={auth.notifications} />
                    ) : null}
                    <Sheet open={mobileOpen} onOpenChange={setMobileOpen}>
                        <SheetTrigger asChild>
                            <button
                                type="button"
                                aria-label="Buka menu"
                                aria-expanded={mobileOpen}
                                aria-controls="mobile-navigation"
                                className="neo-raised active:neo-recessed flex size-11 shrink-0 items-center justify-center rounded-xl text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            >
                                <Menu className="h-5 w-5" />
                            </button>
                        </SheetTrigger>
                        <SheetContent
                            id="mobile-navigation"
                            side="left"
                            aria-label={branding.mobileMenu}
                            className="w-64 gap-0 border-r border-border bg-card p-0 [&>button]:hidden"
                        >
                            <button
                                type="button"
                                onClick={() => setMobileOpen(false)}
                                aria-label="Tutup menu"
                                className="neo-raised active:neo-recessed absolute top-4 right-4 z-10 flex size-11 items-center justify-center rounded-xl text-muted-foreground transition-colors hover:text-foreground"
                            >
                                <X className="h-4 w-4" />
                            </button>
                            {renderSidebarContent(true)}
                        </SheetContent>
                    </Sheet>
                </div>
            </header>

            <main
                key={url}
                className="relative z-10 flex min-h-svh w-full max-w-full min-w-0 animate-in flex-col pt-16 duration-150 ease-out fade-in-0 md:ml-64 md:w-[calc(100%-16rem)] md:pt-0"
            >
                {children}
            </main>
        </div>
    );
}
