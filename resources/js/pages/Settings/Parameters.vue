<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import SettingsTabs from '@/components/SettingsTabs.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { usePermissions } from '@/composables/usePermissions';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed } from 'vue';

interface Parameter {
    key: string;
    group: string;
    label: string;
    description: string | null;
    type: 'string' | 'integer' | 'decimal' | 'boolean';
    value: string | number | boolean | null;
}

const props = defineProps<{ parameters: Parameter[] }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Configuración', href: '/configuracion/empresa' }];

const { can } = usePermissions();
const readOnly = !can('settings.configure');

const form = useForm({
    values: Object.fromEntries(props.parameters.map((p) => [p.key, p.value])) as Record<string, string | number | boolean | null>,
});

const groups = computed(() => {
    const map = new Map<string, Parameter[]>();
    props.parameters.forEach((p) => map.set(p.group, [...(map.get(p.group) ?? []), p]));
    return [...map.entries()];
});

const errorFor = (key: string) => (form.errors as Record<string, string>)[`values.${key}`];

const submit = () => form.put(route('parameters.update'), { preserveScroll: true });
</script>

<template>
    <Head title="Configuración · Parámetros" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader title="Configuración" description="Políticas de negocio del sistema. Cada cambio queda registrado en la auditoría." />
        <SettingsTabs />

        <form class="max-w-3xl space-y-6" @submit.prevent="submit">
            <Card v-for="[group, items] in groups" :key="group">
                <CardHeader>
                    <CardTitle class="text-base">{{ group }}</CardTitle>
                </CardHeader>
                <CardContent class="grid gap-6">
                    <div v-for="param in items" :key="param.key" class="grid gap-2">
                        <template v-if="param.type === 'boolean'">
                            <Label :for="param.key" class="flex cursor-pointer items-start gap-3 font-medium">
                                <Checkbox
                                    :id="param.key"
                                    class="mt-0.5"
                                    :model-value="form.values[param.key] === true"
                                    :disabled="readOnly"
                                    @update:model-value="form.values[param.key] = $event === true"
                                />
                                <span>
                                    {{ param.label }}
                                    <span v-if="param.description" class="block text-sm font-normal text-muted-foreground">{{
                                        param.description
                                    }}</span>
                                </span>
                            </Label>
                        </template>
                        <template v-else>
                            <Label :for="param.key">{{ param.label }}</Label>
                            <Input
                                :id="param.key"
                                v-model="form.values[param.key] as string"
                                :inputmode="param.type === 'string' ? 'text' : 'decimal'"
                                class="max-w-xs tabular"
                                :disabled="readOnly"
                            />
                            <p v-if="param.description" class="text-sm text-muted-foreground">{{ param.description }}</p>
                        </template>
                        <InputError :message="errorFor(param.key)" />
                    </div>
                </CardContent>
            </Card>

            <Button v-if="!readOnly" type="submit" :disabled="form.processing">
                <LoaderCircle v-if="form.processing" class="animate-spin" />
                Guardar parámetros
            </Button>
        </form>
    </AppLayout>
</template>
