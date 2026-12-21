<script setup lang="ts">
import AuthLayout from '@/layouts/auth/AuthSimpleLayout.vue';

defineProps<{
    title?: string;
    description?: string;
    hero?: boolean;
}>();
</script>

<template>
    <AuthLayout :title="title" :description="description" :hero="hero">
        <slot />
    </AuthLayout>
</template>
