<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Crown, Pencil, Trash2, UserPlus } from '@lucide/vue';
import { computed } from 'vue';
import ConfirmDelete from '@/components/admin/ConfirmDelete.vue';
import ListPagination from '@/components/admin/ListPagination.vue';
import ListSearch from '@/components/admin/ListSearch.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { create, destroy, edit, index } from '@/routes/admin/users';
import type { Pagination, Permission, PermissionOption } from '@/types';

type PanelUser = {
    id: number;
    name: string;
    email: string;
    is_master: boolean;
    permissions: Permission[];
    created_at: string | null;
};

const props = defineProps<{
    users: PanelUser[];
    pagination: Pagination;
    search: string;
    permissions: PermissionOption[];
}>();

defineOptions({
    layout: { breadcrumbs: [{ title: 'Usuários', href: index() }] },
});

const page = usePage();
const me = computed(() => page.props.auth.user);

const labels = computed(
    () =>
        Object.fromEntries(
            props.permissions.map((option) => [option.key, option.label]),
        ) as Record<Permission, string>,
);

function canEdit(user: PanelUser): boolean {
    return !user.is_master || user.id === me.value.id;
}

function canDelete(user: PanelUser): boolean {
    return !user.is_master && user.id !== me.value.id;
}
</script>

<template>
    <Head title="Usuários" />

    <div class="mx-auto w-full max-w-5xl space-y-8 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Usuários"
                description="Quem entra no painel e o que cada pessoa pode fazer. A conta master tem acesso total e não pode ser excluída."
            />
            <Button as-child>
                <Link :href="create()">
                    <UserPlus class="size-4" />
                    Novo usuário
                </Link>
            </Button>
        </div>

        <ListSearch
            :search="search"
            placeholder="Buscar por nome ou e-mail"
            label="Buscar usuários"
        />

        <p
            v-if="users.length === 0"
            class="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
        >
            Nenhum usuário encontrado para “{{ search }}”.
        </p>

        <ul v-else class="divide-y rounded-xl border bg-card">
            <li
                v-for="user in users"
                :key="user.id"
                class="flex flex-wrap items-center gap-4 p-4"
                :data-test="`user-${user.id}`"
            >
                <div class="min-w-0 flex-1">
                    <p class="flex flex-wrap items-center gap-2 font-semibold">
                        <span class="truncate">{{ user.name }}</span>
                        <Badge v-if="user.is_master" class="gap-1">
                            <Crown class="size-3" />
                            Master
                        </Badge>
                        <Badge v-if="user.id === me.id" variant="outline">
                            Você
                        </Badge>
                    </p>
                    <p class="truncate text-sm text-muted-foreground">
                        {{ user.email }}
                    </p>
                    <p class="mt-2 flex flex-wrap gap-1.5">
                        <template v-if="user.is_master">
                            <span class="text-xs text-muted-foreground"
                                >Todas as permissões</span
                            >
                        </template>
                        <template v-else-if="user.permissions.length === 0">
                            <span class="text-xs text-destructive"
                                >Sem permissões: só acessa o próprio
                                perfil</span
                            >
                        </template>
                        <template v-else>
                            <Badge
                                v-for="permission in user.permissions"
                                :key="permission"
                                variant="secondary"
                                class="font-normal"
                            >
                                {{ labels[permission] ?? permission }}
                            </Badge>
                        </template>
                    </p>
                </div>

                <div class="flex items-center gap-1">
                    <Button
                        v-if="canEdit(user)"
                        as-child
                        variant="ghost"
                        size="icon"
                        class="size-8"
                    >
                        <Link
                            :href="edit(user.id)"
                            :aria-label="`Editar ${user.name}`"
                        >
                            <Pencil class="size-4" />
                        </Link>
                    </Button>
                    <ConfirmDelete
                        v-if="canDelete(user)"
                        :title="`Remover ${user.name}?`"
                        description="A pessoa perde o acesso ao painel na hora. Os jogos e lances que ela registrou continuam."
                        confirm-label="Remover acesso"
                        :href="destroy(user.id)"
                    >
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8 text-muted-foreground hover:text-destructive"
                            :aria-label="`Remover ${user.name}`"
                        >
                            <Trash2 class="size-4" />
                        </Button>
                    </ConfirmDelete>
                </div>
            </li>
        </ul>

        <ListPagination
            :pagination="pagination"
            :noun="['usuário', 'usuários']"
        />
    </div>
</template>
