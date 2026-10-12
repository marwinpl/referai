import { Link, usePage } from '@inertiajs/react';
import { LayoutGrid, Upload } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFolders } from '@/components/nav-folders';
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
    SidebarTrigger,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import { create } from '@/routes/analyses';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: 'Wgraj klip',
        href: create(),
        icon: Upload,
    },
];

export function AppSidebar() {
    const { matchFolders } = usePage().props;

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
                <NavFolders folders={matchFolders} />
            </SidebarContent>

            <SidebarFooter>
                {/* The collapse/expand trigger used to live in the page
                    header (AppSidebarHeader) — moved here so the header can
                    show a "back to dashboard" button instead when on the
                    upload page. */}
                <SidebarMenu>
                    <SidebarMenuItem className="flex items-center justify-between gap-2 group-data-[collapsible=icon]:flex-col">
                        <span className="px-2 text-xs text-sidebar-foreground/70 group-data-[collapsible=icon]:hidden">
                            Zwiń panel
                        </span>
                        <SidebarTrigger />
                    </SidebarMenuItem>
                </SidebarMenu>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
