<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { CalendarDays, ExternalLink, Shield, Users } from '@lucide/vue';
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
        items.push({ title: 'Usuários', href: users(), icon: Users });
    }

    return items;
});

const footerNavItems: NavItem[] = [
    { title: 'Ver site público', href: home(), icon: ExternalLink },
];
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
