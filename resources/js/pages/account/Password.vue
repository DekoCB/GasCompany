<script setup lang="ts">
import HeadingSmall from '@/components/HeadingSmall.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/AppLayout.vue';
import SettingsLayout from '@/layouts/settings/Layout.vue';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';

defineProps<{ forced?: boolean }>();

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Contraseña', href: '/settings/password' }];

const form = useForm({
    current_password: '',
    password: '',
    password_confirmation: '',
});

const submit = () => {
    form.put(route('password.update'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
        onError: (errors) => {
            if (errors.password) form.reset('password', 'password_confirmation');
            if (errors.current_password) form.reset('current_password');
        },
    });
};
</script>

<template>
    <AppLayout :breadcrumbs="breadcrumbs">
        <Head title="Contraseña" />

        <SettingsLayout>
            <div class="space-y-6">
                <p
                    v-if="forced"
                    class="rounded-md border border-warning/40 bg-warning/10 p-3 text-sm text-foreground"
                >
                    Tu contraseña fue asignada por un administrador. Debes cambiarla para continuar usando el sistema.
                </p>
                <HeadingSmall title="Cambiar contraseña" description="Mínimo 10 caracteres, con mayúsculas, minúsculas y números" />

                <form @submit.prevent="submit" class="space-y-6">
                    <div class="grid gap-2">
                        <Label for="current_password">Contraseña actual</Label>
                        <Input id="current_password" v-model="form.current_password" type="password" autocomplete="current-password" />
                        <InputError :message="form.errors.current_password" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="password">Nueva contraseña</Label>
                        <Input id="password" v-model="form.password" type="password" autocomplete="new-password" />
                        <InputError :message="form.errors.password" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="password_confirmation">Confirmar nueva contraseña</Label>
                        <Input id="password_confirmation" v-model="form.password_confirmation" type="password" autocomplete="new-password" />
                        <InputError :message="form.errors.password_confirmation" />
                    </div>

                    <Button :disabled="form.processing">Guardar contraseña</Button>
                </form>
            </div>
        </SettingsLayout>
    </AppLayout>
</template>
