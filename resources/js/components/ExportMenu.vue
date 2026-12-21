<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { usePermissions } from '@/composables/usePermissions';
import { Download, FileSpreadsheet, FileText, Sheet } from 'lucide-vue-next';

defineProps<{ list: string; permission: string }>();

const { can } = usePermissions();

const formats = [
    { value: 'xlsx', label: 'Excel', Icon: FileSpreadsheet },
    { value: 'pdf', label: 'PDF', Icon: FileText },
    { value: 'csv', label: 'CSV', Icon: Sheet },
];
</script>

<template>
    <DropdownMenu v-if="can(permission)">
        <DropdownMenuTrigger as-child>
            <Button variant="outline"><Download /> Exportar</Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-36">
            <DropdownMenuItem v-for="f in formats" :key="f.value" as-child class="cursor-pointer">
                <a :href="route('lists.export', { list, format: f.value })"><component :is="f.Icon" class="mr-2 size-4" /> {{ f.label }}</a>
            </DropdownMenuItem>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
