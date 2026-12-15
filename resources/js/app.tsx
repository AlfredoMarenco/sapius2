if (typeof window === 'undefined') {
    (global as any).window = {};
    (global as any).document = {};
    (global as any).requestAnimationFrame = (callback: any) => setTimeout(callback, 0);
}

import { createInertiaApp } from '@inertiajs/react';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import { Toaster } from '@/components/ui/sonner';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    resolve: (name) => {
        const pages = import.meta.glob('./pages/**/*.tsx', { eager: true });
        const page = (pages[`./pages/${name}.tsx`] as any).default;

        if (
            page.layout &&
            typeof page.layout === 'object' &&
            !Array.isArray(page.layout) &&
            'breadcrumbs' in page.layout
        ) {
            const layoutConfig = page.layout as { breadcrumbs?: any[] };
            page.layout = (p: any) => (
                <AppLayout breadcrumbs={layoutConfig.breadcrumbs}>
                    {p}
                </AppLayout>
            );
        } else if (page.layout === undefined) {
            if (name === 'Welcome' || name.startsWith('Public/')) {
                page.layout = null;
            } else if (name.startsWith('auth/')) {
                page.layout = (page: any) => <AuthLayout>{page}</AuthLayout>;
            } else if (name.startsWith('settings/')) {
                page.layout = (page: any) => (
                    <AppLayout>
                        <SettingsLayout>{page}</SettingsLayout>
                    </AppLayout>
                );
            } else {
                page.layout = (page: any) => <AppLayout>{page}</AppLayout>;
            }
        }

        return page;
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster position="top-right" />
            </TooltipProvider>
        );
    },
    progress: {
        color: '#4B5563',
    },
});

// This will set light / dark mode on load...
initializeTheme();
