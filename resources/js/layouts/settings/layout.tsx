import { Link, usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Separator } from '@/components/ui/separator';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn, toUrl } from '@/lib/utils';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';
import type { NavItem } from '@/types';

const sidebarNavItems: NavItem[] = [
    {
        title: 'Perfil',
        href: edit(),
        icon: null,
    },
    {
        title: 'Seguridad',
        href: editSecurity(),
        icon: null,
    },
    {
        title: 'Apariencia',
        href: editAppearance(),
        icon: null,
    },
    {
        title: 'Datos Fiscales (SAT)',
        href: '/settings/fiscal',
        icon: null,
    },
];

export default function SettingsLayout({ children }: PropsWithChildren) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { invoicingEnabled } = usePage<{ invoicingEnabled?: boolean }>().props;
    const isInvoicingEnabled = Boolean(invoicingEnabled);
    const visibleNavItems = sidebarNavItems.filter(
        (item) => isInvoicingEnabled || item.href !== '/settings/fiscal',
    );

    return (
        <div className="w-full px-4 py-6 sm:px-6 lg:px-8">
            <Heading
                title="Configuración"
                description="Administra la información de tu perfil y las preferencias de tu cuenta"
            />

            <div className="flex flex-col lg:flex-row lg:space-x-12">
                <aside className="w-full max-w-xl lg:w-48">
                    <nav
                        className="flex flex-col space-y-1 space-x-0"
                        aria-label="Configuración"
                    >
                        {visibleNavItems.map((item, index) => (
                            <Button
                                key={`${toUrl(item.href)}-${index}`}
                                size="sm"
                                variant="ghost"
                                asChild
                                className={cn('w-full justify-start', {
                                    'bg-muted': isCurrentOrParentUrl(item.href),
                                })}
                            >
                                <Link href={item.href}>
                                    {item.icon && (
                                        <item.icon className="h-4 w-4" />
                                    )}
                                    {item.title}
                                </Link>
                            </Button>
                        ))}
                    </nav>
                </aside>

                <Separator className="my-6 lg:hidden" />

                <div className="flex-1 min-w-0">
                    <section className="w-full max-w-4xl space-y-10">
                        {children}
                    </section>
                </div>
            </div>
        </div>
    );
}
