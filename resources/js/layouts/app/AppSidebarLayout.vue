<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import { useFlashToasts } from '@/composables/useFlashToasts';
import type { BreadcrumbItemType } from '@/types';
import { Toaster } from 'vue-sonner';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

useFlashToasts();
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar" class="overflow-x-hidden text-foreground">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <main class="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <slot />
            </main>
        </AppContent>
        <Toaster position="top-right" rich-colors close-button />
    </AppShell>
</template>
