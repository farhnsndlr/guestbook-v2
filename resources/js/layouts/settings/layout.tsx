import { Link, usePage } from '@inertiajs/react';
import { Calendar, Lock, User } from 'lucide-react';
import type { PropsWithChildren } from 'react';
import AdminDashboardLayout from '@/layouts/admin/admin-dashboard-layout';
import { toUrl } from '@/lib/utils';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

type SettingsTabItem = {
    title: string;
    href: string;
    icon: React.ComponentType<{ className?: string }>;
};

const baseTabs: SettingsTabItem[] = [
    {
        title: 'Profil',
        href: toUrl(edit()),
        icon: User,
    },
    {
        title: 'Keamanan',
        href: toUrl(editSecurity()),
        icon: Lock,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { auth } = usePage().props as {
        auth?: {
            user?: {
                roles?: string[];
                permissions?: string[];
            };
            can?: {
                manageGoogleCalendar?: boolean;
            };
        };
    };
    const { url } = usePage();

    const userRoles = auth?.user?.roles ?? [];
    const layoutVariant: 'admin' | 'staff' | 'front_office' | 'secretary' =
        userRoles.includes('Sekretaris Pimpinan') ||
        userRoles.includes('Secretary')
            ? 'secretary'
            : userRoles.includes('Staff')
              ? 'staff'
              : userRoles.includes('Front Office')
                ? 'front_office'
                : 'admin';

    // Capability / permission based authorization without hardcoded role check
    const canManageGoogleCalendar = Boolean(
        auth?.can?.manageGoogleCalendar ||
            auth?.user?.permissions?.includes('google-calendar.manage'),
    );

    const tabs: SettingsTabItem[] = canManageGoogleCalendar
        ? [
              ...baseTabs,
              {
                  title: 'Integrasi Sistem',
                  href: '/settings/google-calendar',
                  icon: Calendar,
              },
          ]
        : baseTabs;

    const isActive = (href: string) => {
        return url === href || url.startsWith(`${href}/`);
    };

    return (
        <AdminDashboardLayout variant={layoutVariant}>
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-4 p-3 sm:p-4 md:p-6">
                {/* Header Card */}
                <header className="neo-subtle rounded-xl border border-border bg-card p-4 sm:p-5">
                    <h1 className="text-xl font-bold tracking-tight text-foreground sm:text-2xl">
                        Pengaturan
                    </h1>
                    <p className="mt-1 text-xs text-muted-foreground sm:text-sm">
                        Kelola profil dan pengaturan akun Anda
                    </p>
                </header>

                {/* Horizontal Navigation Tabs */}
                <nav
                    aria-label="Pengaturan"
                    className="flex flex-wrap items-center gap-2 border-b border-border/60 pb-1"
                >
                    {tabs.map((tab) => {
                        const Icon = tab.icon;
                        const active = isActive(tab.href);

                        return (
                            <Link
                                key={tab.href}
                                href={tab.href}
                                className={`inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-xs font-semibold tracking-wide transition-[color,background-color,border-color,box-shadow,transform] duration-200 ease-out sm:text-sm ${
                                    active
                                        ? 'bg-primary/10 font-bold text-primary shadow-[inset_2px_2px_5px_rgb(190_199_210/0.48),inset_-2px_-2px_5px_rgb(255_255_255/0.68)]'
                                        : 'neo-raised bg-card text-muted-foreground hover:bg-primary/5 hover:text-primary hover:shadow-[inset_1px_1px_3px_rgb(190_199_210/0.38),inset_-1px_-1px_3px_rgb(255_255_255/0.56)]'
                                }`}
                            >
                                <Icon className="h-4 w-4 shrink-0" />
                                <span>{tab.title}</span>
                            </Link>
                        );
                    })}
                </nav>

                {/* Content Area */}
                <div className="min-w-0 flex-1">{children}</div>
            </div>
        </AdminDashboardLayout>
    );
}
