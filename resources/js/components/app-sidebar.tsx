import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useRole } from '@/hooks/use-role';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/react';
import { CalendarDays, CreditCard, FileText, Gauge, LayoutGrid, Settings2, Users } from 'lucide-react';
import AppLogo from './app-logo';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        url: '/dashboard',
        icon: LayoutGrid,
    },
    {
        title: 'Meter Readings',
        url: '/meter-readings',
        icon: Gauge,
    },
    {
        title: 'Bills',
        url: '/bills',
        icon: FileText,
    },
    {
        title: 'Billing Periods',
        url: '/billing-periods',
        icon: CalendarDays,
    },
    {
        title: 'Payments',
        url: '/payments',
        icon: CreditCard,
    },
];

export function AppSidebar() {
    const { isAdmin } = useRole();
    const navItems = isAdmin
        ? [...mainNavItems, { title: 'Users', url: '/users', icon: Users }, { title: 'Billing Setup', url: '/billing-setup', icon: Settings2 }]
        : mainNavItems;

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard">
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={navItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
