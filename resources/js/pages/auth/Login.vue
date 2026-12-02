<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import AuthStatus from '@/components/AuthStatus.vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Entrar no painel',
        description:
            'Acesso de narradores e equipes. Use o e-mail e a senha da sua conta.',
    },
});

defineProps<{
    status?: string;
    canResetPassword: boolean;
    /** Only the hosted domain has public sign-up. */
    canRegister: boolean;
}>();
</script>

<template>
    <Head title="Entrar" />

    <AuthStatus :message="status" />

    <Form
        v-bind="store.form()"
        :reset-on-success="['password']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-5">
            <div class="grid gap-2">
                <Label for="email">E-mail</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    v-focus
                    :tabindex="1"
                    autocomplete="email"
                    placeholder="voce@exemplo.com"
                    class="h-10"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <div class="flex items-center justify-between">
                    <Label for="password">Senha</Label>
                    <TextLink
                        v-if="canResetPassword"
                        :href="request()"
                        class="text-sm text-chalk/75 hover:text-chalk"
                        :tabindex="5"
                    >
                        Esqueceu a senha?
                    </TextLink>
                </div>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    :tabindex="2"
                    autocomplete="current-password"
                    class="h-10"
                />
                <InputError :message="errors.password" />
            </div>

            <Label
                for="remember"
                class="flex w-fit items-center gap-3 font-normal text-chalk/85"
            >
                <Checkbox id="remember" name="remember" :tabindex="3" />
                <span>Manter conectado neste aparelho</span>
            </Label>

            <Button
                type="submit"
                class="mt-2 h-11 w-full text-[0.9375rem] font-semibold"
                :tabindex="4"
                :disabled="processing"
                data-test="login-button"
            >
                <Spinner v-if="processing" />
                Entrar
            </Button>

            <p v-if="canRegister" class="text-center text-sm text-chalk/70">
                Ainda não tem um canal?
                <TextLink href="/cadastro" class="text-chalk" :tabindex="6"
                    >Criar meu canal</TextLink
                >
            </p>
        </div>
    </Form>
</template>
