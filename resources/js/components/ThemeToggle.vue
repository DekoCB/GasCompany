<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useAppearance } from '@/composables/useAppearance';
import { Check, Monitor, Moon, Sun } from 'lucide-vue-next';

const { appearance, isDark, updateAppearance } = useAppearance();

const options = [
    { value: 'light', Icon: Sun, label: 'Claro' },
    { value: 'dark', Icon: Moon, label: 'Oscuro' },
    { value: 'system', Icon: Monitor, label: 'Sistema' },
] as const;
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button variant="ghost" size="icon" class="relative h-9 w-9" aria-label="Cambiar tema">
                <Sun class="h-4 w-4 transition-all" :class="isDark ? 'scale-0 -rotate-90' : 'scale-100 rotate-0'" />
                <Moon class="absolute h-4 w-4 transition-all" :class="isDark ? 'scale-100 rotate-0' : 'scale-0 rotate-90'" />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-36">
            <DropdownMenuItem v-for="{ value, Icon, label } in options" :key="value" class="cursor-pointer" @select="updateAppearance(value)">
                <component :is="Icon" class="mr-2 h-4 w-4" />
                {{ label }}
                <Check v-if="appearance === value" class="ml-auto h-4 w-4 text-primary" />
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
