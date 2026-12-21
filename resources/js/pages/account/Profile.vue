<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, useForm, usePage } from '@inertiajs/vue3';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Mi cuenta', href: '/settings/profile' }];

const user = usePage<SharedData>().props.auth.user;

const form = useForm({
    name: user.name,
    phone: user.phone ?? '',
});

const submit = () => form.patch(route('profile.update'), { preserveScroll: true });
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Mi cuenta" />

        <SettingsLayout>
            <div class="flex flex-col space-y-6">
                <HeadingSmall title="Información personal" description="Actualiza tu nombre y teléfono" />

                <form @submit.prevent="submit" class="space-y-6">
                    <div class="grid gap-2">
                        <Label for="name">Nombre</Label>
                        <Input id="name" v-model="form.name" required autocomplete="name" />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="phone">Teléfono</Label>
                        <Input id="phone" v-model="form.phone" autocomplete="tel" />
                        <InputError :message="form.errors.phone" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="email">Correo electrónico</Label>
                        <Input id="email" :model-value="user.email" disabled />
                        <p class="text-xs text-muted-foreground">El correo es tu acceso al sistema. Solo un administrador puede cambiarlo.</p>
                    </div>

                    <div class="grid gap-2">
                        <Label>Roles</Label>
                        <p class="text-sm text-muted-foreground">{{ user.roles?.join(', ') || 'Sin roles asignados' }}</p>
                    </div>

                    <Button :disabled="form.processing">Guardar</Button>
                </form>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
