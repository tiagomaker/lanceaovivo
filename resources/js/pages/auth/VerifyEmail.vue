<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import AuthStatus from '@/components/AuthStatus.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Confirme seu e-mail',
        description:
            'Enviamos um link de confirmação para o seu e-mail. Abra a mensagem e clique no link para liberar o painel.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <Head title="Confirme seu e-mail" />

    <AuthStatus
        :message="
            status === 'verification-link-sent'
                ? 'Pronto, enviamos um novo link para o e-mail da sua conta.'
                : undefined
        "
    />

    <Form
        v-bind="send.form()"
        class="space-y-6 text-center"
        v-slot="{ processing }"
    >
        <Button
            :disabled="processing"
            variant="secondary"
            class="h-11 w-full text-[0.9375rem] font-semibold"
        >
            <Spinner v-if="processing" />
            Reenviar link de confirmação
        </Button>

        <p class="text-sm text-muted-foreground">
            Entrou com a conta errada?
            <TextLink :href="logout()" as="button">Sair</TextLink>
        </p>
    </Form>
</template>
