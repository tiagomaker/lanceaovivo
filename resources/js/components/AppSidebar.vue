<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    CalendarDays,
    CalendarSync,
    ExternalLink,
    ChartColumn,
    RadioTower,
    Shield,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard, home } from '@/routes';
import { analytics } from '@/routes/admin';
import { index as autoImport } from '@/routes/admin/auto-import';
import { index as channels } from '@/routes/admin/channels';
import { index as games } from '@/routes/admin/games';
import { index as teams } from '@/routes/admin/teams';
import { index as users } from '@/routes/admin/users';
import type { NavItem } from '@/types';

const page = usePage();

const mainNavItems = computed<NavItem[]>(() => {
    const can = page.props.auth.can;

    const items: NavItem[] = [];

    if (can.view_games) {
        items.push({ title: 'Jogos', href: games(), icon: CalendarDays });
    }

    if (can.manage_teams) {
        items.push({ title: 'Times', href: teams(), icon: Shield });
    }

    if (can.manage_users) {
        items.push({
            title: page.props.userChannel ? 'Equipe' : 'Usuários',
            href: users(),
            icon: Users,
        });
    }

    if (can.manage_channels) {
        items.push({ title: 'Canais', href: channels(), icon: RadioTower });
        items.push({
            title: 'Importação automática',
            href: autoImport(),
            icon: CalendarSync,
        });
        items.push({
            title: 'Analytics',
            href: analytics(),
            icon: ChartColumn,
        });
    }

    return items;
});

// A channel's team goes to the channel's page; the main site's to the home page.
const footerNavItems = computed<NavItem[]>(() => [
    page.props.userChannel
        ? {
              title: 'Ver página do canal',
              href: page.props.userChannel.url,
              icon: ExternalLink,
          }
        : { title: 'Ver site público', href: home(), icon: ExternalLink },
]);
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
