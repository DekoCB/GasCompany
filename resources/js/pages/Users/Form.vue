<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import PageHeader from '@/components/PageHeader.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BreadcrumbItem, SelectOption } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { LoaderCircle } from 'lucide-vue-next';
import { computed } from 'vue';

interface EditableUser {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    is_active: boolean;
    roles: string[];
}

const props = defineProps<{
    user: EditableUser | null;
    roleOptions: SelectOption[];
}>();

const isEdit = computed(() => props.user !== null);

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Usuarios', href: '/usuarios' },
    { title: isEdit.value ? 'Editar' : 'Nuevo', href: '#' },
];

const form = useForm({
    name: props.user?.name ?? '',
    email: props.user?.email ?? '',
    phone: props.user?.phone ?? '',
    password: '',
    password_confirmation: '',
    roles: [...(props.user?.roles ?? [])] as string[],
});

const toggleRole = (value: string, checked: boolean | 'indeterminate') => {
    form.roles = checked === true ? [...new Set([...form.roles, value])] : form.roles.filter((r) => r !== value);
};

const submit = () => {
    const options = { preserveScroll: true, onFinish: () => form.reset('password', 'password_confirmation') };

    if (props.user) {
        form.put(route('users.update', { user: props.user.id }), options);
    } else {
        form.post(route('users.store'), options);
    }
};
</script>

<template>
    <Head :title="isEdit ? 'Editar usuario' : 'Nuevo usuario'" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <PageHeader
            :title="isEdit ? 'Editar usuario' : 'Nuevo usuario'"
            :description="isEdit ? 'Deja la contraseña en blanco para no cambiarla.' : 'El usuario podrá cambiar su contraseña desde Mi cuenta.'"
        />

        <form class="max-w-2xl" @submit.prevent="submit">
            <Card>
                <CardContent class="grid gap-5 pt-6">
                    <div class="grid gap-2">
                        <Label for="name">Nombre completo</Label>
                        <Input id="name" v-model="form.name" required autocomplete="off" />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="email">Correo electrónico</Label>
                            <Input id="email" v-model="form.email" type="email" required autocomplete="off" />
                            <InputError :message="form.errors.email" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="phone">Teléfono (opcional)</Label>
                            <Input id="phone" v-model="form.phone" autocomplete="off" />
                            <InputError :message="form.errors.phone" />
                        </div>
                    </div>

                    <div class="grid gap-5 sm:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="password">{{ isEdit ? 'Nueva contraseña' : 'Contraseña' }}</Label>
                            <Input id="password" v-model="form.password" type="password" :required="!isEdit" autocomplete="new-password" />
                            <InputError :message="form.errors.password" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="password_confirmation">Confirmar contraseña</Label>
                            <Input
                                id="password_confirmation"
                                v-model="form.password_confirmation"
                                type="password"
                                :required="!isEdit || form.password !== ''"
                                autocomplete="new-password"
                            />
                        </div>
                    </div>
                    <p class="-mt-2 text-xs text-muted-foreground">Mínimo 10 caracteres, con mayúsculas, minúsculas y números.</p>

                    <fieldset class="grid gap-3">
                        <legend class="mb-1 text-sm leading-none font-medium">Roles</legend>
                        <div class="grid gap-2 sm:grid-cols-2">
                            <Label
                                v-for="role in roleOptions"
                                :key="role.value"
                                :for="`role-${role.value}`"
                                class="flex cursor-pointer items-center gap-3 rounded-md border p-3 font-normal hover:bg-accent"
                            >
                                <Checkbox
                                    :id="`role-${role.value}`"
                                    :model-value="form.roles.includes(role.value)"
                                    @update:model-value="toggleRole(role.value, $event)"
                                />
                                {{ role.label }}
                            </Label>
                        </div>
                        <InputError :message="form.errors.roles" />
                    </fieldset>

                    <InputError :message="(form.errors as Record<string, string>).user" />

                    <div class="flex items-center gap-3">
                        <Button type="submit" :disabled="form.processing">
                            <LoaderCircle v-if="form.processing" class="animate-spin" />
                            {{ isEdit ? 'Guardar cambios' : 'Crear usuario' }}
                        </Button>
                        <Button variant="outline" as-child>
                            <Link :href="route('users.index')">Cancelar</Link>
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </form>
    </AppLayout>
</template>
