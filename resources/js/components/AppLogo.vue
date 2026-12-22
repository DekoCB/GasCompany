<script setup lang="ts">
import AppLogoIcon from '@/components/AppLogoIcon.vue';
</script>

<template>
    <div class="flex aspect-square size-9 items-center justify-center rounded-xl bg-gradient-to-br from-orange-400 to-orange-600 text-white shadow-[0_8px_18px_-6px_rgba(242,106,27,0.8)] ring-1 ring-white/25">
        <AppLogoIcon class="size-5" />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm leading-tight">
        <span class="truncate font-semibold tracking-tight">Envasadora Andina</span>
        <span class="truncate text-[11px] tracking-wide text-sidebar-foreground/60">Gas · ERP comercial</span>
    </div>
</template>
