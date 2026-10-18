import { createInertiaApp } from '@inertiajs/react';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome':
            case name.startsWith('public/'):
            case name === 'dashboard/index':
            case name === 'dashboard/visitor':
            case name.startsWith('visitors/'):
            case name.startsWith('appointments/'):
            case name.startsWith('visits/'):
            case name.startsWith('queues/'):
            case name.startsWith('feedback/'):
            case name.startsWith('users/'):
            case name.startsWith('positions/'):
            case name.startsWith('services/'):
            case name.startsWith('teams/'):
            case name.startsWith('staff/'):
            case name.startsWith('service-hours/'):
            case name.startsWith('service-staff-mapping/'):
            case name.startsWith('service-ownership/'):
            case name.startsWith('service-monitoring/'):
            case name.startsWith('team-attendances/'):
            case name.startsWith('staff-visitors/'):
            case name.startsWith('history/'):
            case name.startsWith('leadership-correspondences/'):
            case name.startsWith('secretary/'):
            case name === 'settings/profile-visitor':
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return SettingsLayout;
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#067ac1',
        delay: 0,
        includeCSS: true,
        showSpinner: false,
    },
});

// This will set light / dark mode on load...
initializeTheme();
