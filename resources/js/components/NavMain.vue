<script setup lang="ts">
import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { resolveIcon } from '@/lib/icons';
import type { NavGroup, SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';

defineProps<{ groups: NavGroup[] }>();

const page = usePage<SharedData>();

/** Activo si la URL actual (sin query) es la del ítem o cuelga de ella. */
const isActive = (href: string): boolean => {
    const path = page.url.split('?')[0];
    return path === href || path.startsWith(href + '/');
};
</script>

<template>
    <SidebarGroup v-for="group in groups" :key="group.key" class="px-2 py-1">
        <SidebarGroupLabel>{{ group.label }}</SidebarGroupLabel>
        <SidebarMenu>
            <SidebarMenuItem v-for="item in group.items" :key="item.key">
                <SidebarMenuButton as-child :is-active="isActive(item.href)" :tooltip="item.title">
                    <Link :href="item.href">
                        <component :is="resolveIcon(item.icon)" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
