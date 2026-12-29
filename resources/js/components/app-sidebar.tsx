import { Link, usePage } from '@inertiajs/react';
import {
    Award,
    Calendar,
    CalendarDays,
    CheckCircle,
    Copy,
    Flag,
    Home,
    Info,
    LayoutTemplate,
    List,
    Mail,
    MessageSquare,
    Package,
    PieChart,
    Plus,
    ReceiptText,
    Settings,
    Smartphone,
    Tag,
    Tv,
    UploadCloud,
    Users,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { NavItem, NavGroup, Auth } from '@/types';

export function AppSidebar() {
    const { auth, invoicingEnabled } = usePage<{
        auth: Auth;
        invoicingEnabled?: boolean;
    }>().props;
    const isInvoicingEnabled = Boolean(invoicingEnabled);
    const userRole = auth.user?.role?.toLowerCase();
    const isAdmin = userRole === 'admin' || userRole === 'administrador';
    const isAlsoInstructor = Boolean((auth.user as { also_instructor?: boolean } | undefined)?.also_instructor);
    const isInstructor = userRole === 'instructor';

    const adminGroups: NavGroup[] = [
        {
            items: [
                {
                    title: 'Cursos Activos',
                    href: '/admin',
                    icon: Home,
                },
            ],
        },
        {
            label: 'Usuarios',
            items: [
                {
                    title: 'Lista',
                    href: '/admin/users',
                    icon: Users,
                },
            ],
        },
        {
            label: 'Cursos',
            items: [
                {
                    title: 'Lista',
                    href: '/admin/cursos',
                    icon: List,
                },
                {
                    title: 'Agregar',
                    href: '/admin/cursos/create',
                    icon: Plus,
                },
                {
                    title: 'Copiar',
                    href: '/admin/cursos/copy',
                    icon: Copy,
                },
                {
                    title: 'Categorías',
                    href: '/admin/categories',
                    icon: Tag,
                },
                {
                    title: 'Programación',
                    href: '/admin/registro/programacion',
                    icon: CalendarDays,
                },
                {
                    title: 'Certificados',
                    href: '/admin/certificates',
                    icon: Award,
                },
                {
                    title: 'Logística y Envíos',
                    href: '/admin/envios',
                    icon: Package,
                },
                ...(isAdmin && isAlsoInstructor
                    ? [
                          {
                              title: 'Mis Cursos (Vista Docente)',
                              href: '/instructor/cursos',
                              icon: Users,
                          },
                      ]
                    : []),
            ],
        },
        {
            label: 'Comunicaciones',
            items: [
                {
                    title: 'Correos predefinidos',
                    href: '/admin/comunicaciones/correos-predefinidos',
                    icon: Mail,
                },
            ],
        },
        {
            label: 'Configuraciones',
            items: [
                {
                    title: 'Landing',
                    href: '/admin/configuraciones',
                    icon: Tv,
                },
                {
                    title: 'Administrables',
                    href: '/admin/manageable',
                    icon: LayoutTemplate,
                },
                {
                    title: 'Reviews',
                    href: '/admin/reviews',
                    icon: CheckCircle,
                },
                {
                    title: 'Actualizador App',
                    href: '/admin/electron/updater',
                    icon: UploadCloud,
                },
                {
                    title: 'Soporte y Bot IA',
                    href: '/admin/soporte',
                    icon: MessageSquare,
                },
                {
                    title: 'Correos y Plantillas',
                    href: '/admin/correos',
                    icon: Mail,
                },
            ],
        },
        {
            label: 'Reportes',
            items: [
                {
                    title: 'Reportes',
                    href: '/admin/reports',
                    icon: PieChart,
                },
                {
                    title: 'Facturación SAT',
                    href: '/admin/facturacion',
                    icon: ReceiptText,
                },
            ],
        },
    ];

    const instructorGroups: NavGroup[] = [
        {
            items: [
                {
                    title: 'Dashboard',
                    href: '/instructor',
                    icon: Home,
                },
            ],
        },
        {
            label: 'Opciones',
            items: [
                {
                    title: 'Mis Cursos',
                    href: '/instructor/cursos',
                    icon: List,
                },
                {
                    title: 'Soporte Técnico',
                    href: '/instructor/soporte',
                    icon: Info,
                },
                {
                    title: 'Vista Previa de Correos',
                    href: '/instructor/correos',
                    icon: Mail,
                },
            ],
        },
    ];

    const studentGroups: NavGroup[] = [
        {
            items: [
                {
                    title: 'Cursos Activos',
                    href: '/alumno',
                    icon: Home,
                },
            ],
        },
        {
            label: 'Opciones',
            items: [
                {
                    title: 'Mi Calendario',
                    href: '/alumno/calendario',
                    icon: Calendar,
                },
                {
                    title: 'Mis Certificados',
                    href: '/alumno/certificados',
                    icon: Award,
                },
                {
                    title: 'Mis Envíos',
                    href: '/alumno/envios',
                    icon: Package,
                },
                {
                    title: 'Apps y Dispositivos',
                    href: '/alumno/dispositivos',
                    icon: Smartphone,
                },
                {
                    title: 'Facturación (SAT)',
                    href: '/alumno/facturacion',
                    icon: ReceiptText,
                },
                {
                    title: 'Cursos disponibles',
                    href: '/alumno/cursos',
                    icon: Flag,
                },
                {
                    title: 'Guías disponibles',
                    href: '/alumno/guias',
                    icon: Flag,
                },
                {
                    title: 'Simuladores disponibles',
                    href: '/alumno/simuladores',
                    icon: Flag,
                },
                {
                    title: 'Tu Opinión',
                    href: '/alumno/tu-opinion',
                    icon: MessageSquare,
                },
                {
                    title: 'Soporte Técnico',
                    href: '/alumno/soporte',
                    icon: Info,
                },
            ],
        },
    ];

    const groups = (
        isAdmin
            ? adminGroups
            : isInstructor
              ? instructorGroups
              : studentGroups
    ).map((group) => ({
        ...group,
        items: group.items.filter(
            (item) =>
                isInvoicingEnabled ||
                (item.href !== '/admin/facturacion' &&
                    item.href !== '/alumno/facturacion'),
        ),
    }));

    const footerNavItems: NavItem[] = [
        {
            title: 'Configuración',
            href: '/settings',
            icon: Settings,
        },
    ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link
                                href={
                                    isAdmin
                                        ? '/admin'
                                        : isInstructor
                                          ? '/instructor'
                                          : '/alumno'
                                }
                                prefetch
                            >
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain groups={groups} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
