<script setup lang="ts">
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import HeadingSmall from '@/components/HeadingSmall.vue';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/vue3';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Apariencia', href: '/settings/appearance' }];
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Apariencia" />

        <SettingsLayout>
            <div class="space-y-6">
                <HeadingSmall title="Apariencia" description="Elige el modo claro, oscuro o el del sistema" />
                <AppearanceTabs />
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
