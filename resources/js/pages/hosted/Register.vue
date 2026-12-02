<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';

defineOptions({
    layout: {
        title: 'Crie seu canal',
        description:
            'Uma página só sua para narrar os jogos do seu time, campeonato ou várzea. É de graça.',
    },
});

defineProps<{
    domain: string;
    passwordRules: string;
}>();

const channelName = ref('');
const slug = ref('');
const slugTouched = ref(false);

/** "Várzea do Bairro" → "varzea-do-bairro" */
function slugify(value: string): string {
    return value
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^[^a-z]+/, '')
        .replace(/-+$/, '')
        .slice(0, 30)
        .replace(/-+$/, '');
}

// The address follows the name until the person edits it themselves.
watch(channelName, (name) => {
    if (!slugTouched.value) {
        slug.value = slugify(name);
    }
});

function editSlug(value: string | number) {
    slugTouched.value = true;
    slug.value = String(value).toLowerCase();
}
</script>

<template>
    <Head title="Criar canal" />

    <Form
        action="/cadastro"
        method="post"
        :reset-on-success="['password', 'password_confirmation']"
        v-slot="{ errors, processing }"
        class="flex flex-col gap-6"
    >
        <div class="grid gap-5">
            <div class="grid gap-2">
                <Label for="channel_name">Nome do canal</Label>
                <Input
                    id="channel_name"
                    v-model="channelName"
                    name="channel_name"
                    required
                    v-focus
                    maxlength="80"
                    placeholder="Várzea do Bairro"
                    class="h-10"
                />
                <InputError :message="errors.channel_name" />
            </div>

            <div class="grid gap-2">
                <Label for="channel_slug">Endereço</Label>
                <div
                    class="flex h-10 items-center overflow-hidden rounded-md border border-input bg-transparent text-sm focus-within:border-ring focus-within:ring-[3px] focus-within:ring-ring/50"
                >
                    <span
                        class="shrink-0 border-r border-input bg-white/[0.04] px-2.5 py-2 text-chalk/60"
                        >{{ domain }}/</span
                    >
                    <input
                        id="channel_slug"
                        :value="slug"
                        name="channel_slug"
                        required
                        minlength="3"
                        maxlength="30"
                        pattern="[a-z][a-z0-9\-]*"
                        autocapitalize="none"
                        autocomplete="off"
                        spellcheck="false"
                        placeholder="varzea-do-bairro"
                        aria-describedby="channel_slug_hint"
                        class="h-full min-w-0 flex-1 bg-transparent px-2.5 outline-none placeholder:text-muted-foreground"
                        @input="
                            editSlug(($event.target as HTMLInputElement).value)
                        "
                    />
                </div>
                <p id="channel_slug_hint" class="text-xs text-chalk/55">
                    Letras minúsculas, números e hífens. É o link que você vai
                    mandar para a torcida.
                </p>
                <InputError :message="errors.channel_slug" />
            </div>

            <div class="grid gap-2">
                <Label for="name">Seu nome</Label>
                <Input
                    id="name"
                    name="name"
                    required
                    autocomplete="name"
                    class="h-10"
                />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="email">E-mail</Label>
                <Input
                    id="email"
                    type="email"
                    name="email"
                    required
                    autocomplete="email"
                    placeholder="voce@exemplo.com"
                    class="h-10"
                />
                <InputError :message="errors.email" />
            </div>

            <div class="grid gap-2">
                <Label for="password">Senha</Label>
                <PasswordInput
                    id="password"
                    name="password"
                    required
                    autocomplete="new-password"
                    :passwordrules="passwordRules"
                    class="h-10"
                />
                <InputError :message="errors.password" />
            </div>

            <div class="grid gap-2">
                <Label for="password_confirmation">Confirme a senha</Label>
                <PasswordInput
                    id="password_confirmation"
                    name="password_confirmation"
                    required
                    autocomplete="new-password"
                    class="h-10"
                />
                <InputError :message="errors.password_confirmation" />
            </div>

            <Button
                type="submit"
                class="mt-2 h-11 w-full text-[0.9375rem] font-semibold"
                :disabled="processing"
                data-test="register-button"
            >
                <Spinner v-if="processing" />
                Criar canal
            </Button>

            <p class="text-center text-sm text-chalk/70">
                Vamos mandar um link para confirmar o seu e-mail. Já tem conta?
                <TextLink :href="login()" class="text-chalk">Entrar</TextLink>
            </p>
        </div>
    </Form>
</template>
