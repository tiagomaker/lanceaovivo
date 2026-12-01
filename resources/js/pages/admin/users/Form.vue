<script setup lang="ts">
import { Form, Head, Link } from '@inertiajs/vue3';
import { Crown } from '@lucide/vue';
import { computed } from 'vue';
import UserController from '@/actions/App/Http/Controllers/Admin/UserController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { index } from '@/routes/admin/users';
import type { Permission, PermissionOption } from '@/types';

type EditableUser = {
    id: number;
    name: string;
    email: string;
    is_master: boolean;
    permissions: Permission[];
};

const props = defineProps<{
    user: EditableUser | null;
    permissions: PermissionOption[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Usuários', href: index() },
            { title: 'Cadastro', href: '#' },
        ],
    },
});

const action = computed(() =>
    props.user
        ? UserController.update.form(props.user.id)
        : UserController.store.form(),
);

// New accounts start as narrators, the most common role.
const initial = computed<Permission[]>(
    () => props.user?.permissions ?? ['narrate'],
);
</script>

<template>
    <Head :title="user ? 'Editar usuário' : 'Novo usuário'" />

    <div class="mx-auto w-full max-w-2xl space-y-8 p-4 md:p-6">
        <Heading
            :title="user ? 'Editar usuário' : 'Novo usuário'"
            :description="
                user
                    ? 'Altere os dados de acesso e o que a pessoa pode fazer no painel.'
                    : 'A pessoa entra com este e-mail e senha. Você pode mudar as permissões depois.'
            "
        />

        <Form v-bind="action" class="space-y-8" v-slot="{ errors, processing }">
            <fieldset class="grid gap-4 rounded-xl border bg-card p-4 sm:p-6">
                <legend class="px-1 text-sm font-semibold">Acesso</legend>

                <div class="grid gap-2">
                    <Label for="name">Nome</Label>
                    <Input
                        id="name"
                        name="name"
                        :default-value="user?.name"
                        required
                        autocomplete="off"
                        :aria-invalid="!!errors.name"
                    />
                    <InputError :message="errors.name" />
                </div>

                <div class="grid gap-2">
                    <Label for="email">E-mail</Label>
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        :default-value="user?.email"
                        required
                        autocomplete="off"
                        :aria-invalid="!!errors.email"
                    />
                    <InputError :message="errors.email" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label for="password">{{
                            user ? 'Nova senha' : 'Senha'
                        }}</Label>
                        <Input
                            id="password"
                            type="password"
                            name="password"
                            :required="!user"
                            autocomplete="new-password"
                            :placeholder="
                                user ? 'Deixe em branco para manter' : ''
                            "
                            :aria-invalid="!!errors.password"
                        />
                        <InputError :message="errors.password" />
                    </div>
                    <div class="grid gap-2">
                        <Label for="password_confirmation"
                            >Confirmar senha</Label
                        >
                        <Input
                            id="password_confirmation"
                            type="password"
                            name="password_confirmation"
                            :required="!user"
                            autocomplete="new-password"
                        />
                    </div>
                </div>
            </fieldset>

            <fieldset class="grid gap-3 rounded-xl border bg-card p-4 sm:p-6">
                <legend class="px-1 text-sm font-semibold">Permissões</legend>

                <p
                    v-if="user?.is_master"
                    class="flex items-center gap-2 rounded-lg bg-muted px-3 py-2 text-sm"
                >
                    <Crown class="size-4 shrink-0" />
                    Esta é a conta master: ela sempre tem todas as permissões.
                </p>

                <label
                    v-for="option in permissions"
                    :key="option.key"
                    class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-colors has-checked:border-primary/60 has-checked:bg-primary/5 has-disabled:cursor-not-allowed has-disabled:opacity-70"
                >
                    <input
                        type="checkbox"
                        name="permissions[]"
                        :value="option.key"
                        :checked="
                            user?.is_master || initial.includes(option.key)
                        "
                        :disabled="user?.is_master"
                        class="mt-0.5 size-4 shrink-0 accent-primary"
                        :data-test="`permission-${option.key}`"
                    />
                    <span class="text-sm">
                        <span class="block font-medium">{{
                            option.label
                        }}</span>
                        <span class="block text-muted-foreground">{{
                            option.description
                        }}</span>
                    </span>
                </label>

                <InputError :message="errors.permissions" />
            </fieldset>

            <div class="flex flex-wrap items-center gap-3">
                <Button type="submit" :disabled="processing">
                    {{ user ? 'Salvar alterações' : 'Cadastrar usuário' }}
                </Button>
                <Button as-child variant="ghost">
                    <Link :href="index()">Cancelar</Link>
                </Button>
            </div>
        </Form>
    </div>
</template>
