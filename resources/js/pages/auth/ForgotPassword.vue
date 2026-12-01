<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import AuthStatus from '@/components/AuthStatus.vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Esqueceu a senha?',
        description:
            'Informe o e-mail da sua conta e enviaremos um link para você criar uma senha nova.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Recuperar senha" />

    <AuthStatus :message="status" />

    <div class="space-y-6">
        <Form v-bind="email.form()" v-slot="{ errors, processing }">
            <div class="grid gap-2">
                <Label for="email">E-mail</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    autocomplete="off"
                    v-focus
                    placeholder="voce@exemplo.com"
                    class="h-10"
                />
                <InputError :message="errors.email" />
            </div>

            <Button
                class="mt-6 h-11 w-full text-[0.9375rem] font-semibold"
                :disabled="processing"
                data-test="email-password-reset-link-button"
            >
                <Spinner v-if="processing" />
                Enviar link de redefinição
            </Button>
        </Form>

        <p class="text-center text-sm text-muted-foreground">
            Lembrou a senha?
            <TextLink :href="login()">Voltar para o login</TextLink>
        </p>
    </div>
</template>
