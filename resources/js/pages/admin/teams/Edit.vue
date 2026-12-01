<script setup lang="ts">
import { Form, Head, Link, useForm } from '@inertiajs/vue3';
import {
    Ban,
    Check,
    ImageUp,
    Link2,
    Pencil,
    Plus,
    Trash2,
    X,
} from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import TeamController from '@/actions/App/Http/Controllers/Admin/TeamController';
import ConfirmDelete from '@/components/admin/ConfirmDelete.vue';
import NativeSelect from '@/components/admin/NativeSelect.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import TeamCrest from '@/components/match/TeamCrest.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { byPosition } from '@/lib/match';
import {
    destroy as destroyPlayer,
    store as storePlayer,
    update as updatePlayer,
} from '@/routes/admin/players';
import { destroy, index } from '@/routes/admin/teams';
import type { CrestShape, Option, Player, PositionCode, Team } from '@/types';

type CrestSource = 'none' | 'upload' | 'link';

const props = defineProps<{
    team: (Team & { crest_link: string | null; players: Player[] }) | null;
    positions: Option<PositionCode>[];
    crestShapes: Option<CrestShape>[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Times', href: index() },
            { title: 'Time', href: '#' },
        ],
    },
});

// Live preview of the crest while the colors and sigla are being picked.
const preview = ref({
    name: props.team?.name ?? '',
    short_name: props.team?.short_name ?? '',
    primary_color: props.team?.primary_color ?? '#1f7a4d',
    secondary_color: props.team?.secondary_color ?? '#ffffff',
});

// Crest: a drawn shape, optionally replaced by an official image (uploaded file or link).
const shape = ref<CrestShape>(props.team?.crest_shape ?? 'classic');
const source = ref<CrestSource>(initialSource());
const link = ref(props.team?.crest_link ?? '');
// Kept out of the template: a literal "https://" attribute trips up vue-tsc's template codegen.
const linkPlaceholder = 'https://exemplo.com/escudo.png';
const linkPreview = ref(link.value);
const linkBroken = ref(false);
const fileInput = ref<HTMLInputElement | null>(null);
const fileUrl = ref<string | null>(null);
const fileName = ref('');

// An uploaded crest is the one the team has that is not a link.
const savedUpload = computed(() =>
    props.team?.crest_link ? null : (props.team?.crest_url ?? null),
);

function initialSource(): CrestSource {
    if (props.team?.crest_link) {
        return 'link';
    }

    return props.team?.crest_url ? 'upload' : 'none';
}

function releasePreview() {
    if (fileUrl.value) {
        URL.revokeObjectURL(fileUrl.value);
    }

    fileUrl.value = null;
    fileName.value = '';
}

function clearFile() {
    releasePreview();

    if (fileInput.value) {
        fileInput.value.value = '';
    }
}

function pickFile(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0];
    // Only drop the previous preview: emptying the input here would discard the file just chosen.
    releasePreview();

    if (file) {
        fileUrl.value = URL.createObjectURL(file);
        fileName.value = file.name;
    }
}

// Wait for a pause in typing before fetching the linked image.
let linkTimer: ReturnType<typeof setTimeout> | undefined;
watch(link, (value) => {
    clearTimeout(linkTimer);
    linkTimer = setTimeout(() => {
        linkPreview.value = value.trim();
        linkBroken.value = false;
    }, 450);
});

onBeforeUnmount(() => {
    clearTimeout(linkTimer);
    clearFile();
});

// After saving, the server's copy becomes the source of truth.
watch(
    () => props.team?.id,
    () => {
        shape.value = props.team?.crest_shape ?? 'classic';
        source.value = initialSource();
        link.value = linkPreview.value = props.team?.crest_link ?? '';
        clearFile();
    },
);

const crestUrl = computed(() => {
    if (source.value === 'upload') {
        return fileUrl.value ?? savedUpload.value;
    }

    if (
        source.value === 'link' &&
        /^https?:\/\/\S+$/i.test(linkPreview.value)
    ) {
        return linkPreview.value;
    }

    return null;
});

const crest = computed(() => ({
    ...preview.value,
    name: preview.value.name || 'novo time',
    short_name: (preview.value.short_name || '?').toUpperCase(),
    crest_shape: shape.value,
    crest_url: crestUrl.value,
}));

// The shape tiles always show the drawn crest, image or not.
const drawn = computed(() => ({ ...crest.value, crest_url: null }));

const sources: { value: CrestSource; label: string; icon: typeof Ban }[] = [
    { value: 'none', label: 'Sem imagem', icon: Ban },
    { value: 'upload', label: 'Enviar imagem', icon: ImageUp },
    { value: 'link', label: 'Link da imagem', icon: Link2 },
];

const action = computed(() =>
    props.team
        ? TeamController.update.form(props.team.id)
        : TeamController.store.form(),
);

// Roster.
const players = computed(() =>
    [...(props.team?.players ?? [])].sort(byPosition),
);
const positionLabel = computed(() =>
    Object.fromEntries(props.positions.map((p) => [p.value, p.label])),
);
const takenNumbers = computed(
    () => new Set(players.value.map((p) => p.number)),
);

function nextFreeNumber(): number | '' {
    for (let n = 1; n <= 99; n++) {
        if (!takenNumbers.value.has(n)) {
            return n;
        }
    }

    return '';
}

const addForm = useForm<{
    name: string;
    number: number | '';
    position: PositionCode;
}>({
    name: '',
    number: nextFreeNumber(),
    position: 'MF',
});

function addPlayer() {
    if (!props.team) {
        return;
    }

    addForm.post(storePlayer(props.team.id).url, {
        preserveScroll: true,
        onSuccess: () => {
            const position = addForm.position;
            addForm.reset();
            addForm.position = position;
            addForm.number = nextFreeNumber();
            nextTick(() => document.getElementById('new-player-name')?.focus());
        },
    });
}

const editingId = ref<number | null>(null);
const editForm = useForm<{
    name: string;
    number: number | '';
    position: PositionCode;
}>({
    name: '',
    number: '',
    position: 'MF',
});

function startEdit(player: Player) {
    editingId.value = player.id;
    editForm.clearErrors();
    editForm.name = player.name;
    editForm.number = player.number;
    editForm.position = player.position;
    nextTick(() =>
        document.getElementById(`player-${player.id}-name`)?.focus(),
    );
}

function saveEdit() {
    if (editingId.value === null) {
        return;
    }

    editForm.put(updatePlayer(editingId.value).url, {
        preserveScroll: true,
        onSuccess: () => (editingId.value = null),
    });
}

const counts = computed(() => {
    const c: Record<string, number> = {};
    players.value.forEach((p) => (c[p.position] = (c[p.position] ?? 0) + 1));

    return c;
});
</script>

<template>
    <Head :title="team ? team.name : 'Novo time'" />

    <div class="mx-auto w-full max-w-4xl space-y-10 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="team ? team.name : 'Novo time'"
                :description="
                    team
                        ? 'Dados do clube e elenco usado nas escalações.'
                        : 'Comece pelos dados do clube. O elenco vem logo depois.'
                "
            />
            <ConfirmDelete
                v-if="team"
                :title="`Excluir ${team.name}?`"
                description="O time e todo o elenco saem do sistema. Times com jogos cadastrados não podem ser excluídos."
                confirm-label="Excluir time"
                :href="destroy(team.id)"
            >
                <Button
                    variant="ghost"
                    class="text-muted-foreground hover:text-destructive"
                >
                    <Trash2 class="size-4" />
                    Excluir time
                </Button>
            </ConfirmDelete>
        </div>

        <Form
            v-bind="action"
            class="grid gap-6 rounded-xl border bg-card p-4 sm:p-6 md:grid-cols-[9rem_1fr]"
            v-slot="{ errors, processing }"
            @success="clearFile"
        >
            <div
                class="flex flex-col items-center gap-3 md:sticky md:top-4 md:self-start md:pt-6"
            >
                <TeamCrest
                    :team="crest"
                    class="h-36 w-32"
                    @image-load="linkBroken = false"
                    @image-error="linkBroken = source === 'link'"
                />
                <p class="text-center text-xs text-muted-foreground">
                    Assim o escudo aparece no placar.
                </p>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div class="grid gap-2 sm:col-span-2">
                    <Label for="name">Nome</Label>
                    <Input
                        id="name"
                        v-model="preview.name"
                        name="name"
                        required
                        maxlength="80"
                        placeholder="Esporte Clube Serrano"
                    />
                    <InputError :message="errors.name" />
                </div>
                <div class="grid gap-2">
                    <Label for="short_name">Sigla</Label>
                    <Input
                        id="short_name"
                        v-model="preview.short_name"
                        name="short_name"
                        required
                        maxlength="4"
                        class="uppercase"
                        placeholder="SER"
                    />
                    <p class="text-xs text-muted-foreground">
                        Até 4 letras. Vai no escudo e no placar compacto.
                    </p>
                    <InputError :message="errors.short_name" />
                </div>
                <div class="grid gap-2">
                    <Label for="city">Cidade</Label>
                    <Input
                        id="city"
                        name="city"
                        maxlength="80"
                        :default-value="team?.city ?? ''"
                        placeholder="Caxias do Sul"
                    />
                    <InputError :message="errors.city" />
                </div>
                <div class="grid gap-2">
                    <Label for="primary_color">Cor principal</Label>
                    <div class="flex items-center gap-2">
                        <input
                            id="primary_color"
                            v-model="preview.primary_color"
                            name="primary_color"
                            type="color"
                            class="h-9 w-12 cursor-pointer rounded-md border bg-transparent p-1"
                        />
                        <span
                            class="font-mono text-sm text-muted-foreground uppercase"
                            >{{ preview.primary_color }}</span
                        >
                    </div>
                    <InputError :message="errors.primary_color" />
                </div>
                <div class="grid gap-2">
                    <Label for="secondary_color">Cor secundária</Label>
                    <div class="flex items-center gap-2">
                        <input
                            id="secondary_color"
                            v-model="preview.secondary_color"
                            name="secondary_color"
                            type="color"
                            class="h-9 w-12 cursor-pointer rounded-md border bg-transparent p-1"
                        />
                        <span
                            class="font-mono text-sm text-muted-foreground uppercase"
                            >{{ preview.secondary_color }}</span
                        >
                    </div>
                    <InputError :message="errors.secondary_color" />
                </div>
                <div class="grid gap-2 sm:col-span-2">
                    <Label for="coach">Técnico</Label>
                    <Input
                        id="coach"
                        name="coach"
                        maxlength="80"
                        :default-value="team?.coach ?? ''"
                    />
                    <InputError :message="errors.coach" />
                </div>

                <fieldset class="grid gap-3 border-t pt-5 sm:col-span-2">
                    <legend class="sr-only">Escudo</legend>
                    <div
                        role="radiogroup"
                        aria-labelledby="crest-shape-label"
                        class="grid gap-2"
                    >
                        <span id="crest-shape-label" class="text-sm font-medium"
                            >Formato do escudo</span
                        >
                        <div class="grid grid-cols-3 gap-2 sm:grid-cols-6">
                            <label
                                v-for="s in crestShapes"
                                :key="s.value"
                                class="flex cursor-pointer flex-col items-center gap-1.5 rounded-lg border bg-background px-1 pt-2.5 pb-2 text-xs text-muted-foreground transition-colors hover:border-foreground/30 has-[:checked]:border-primary has-[:checked]:bg-primary/5 has-[:checked]:font-medium has-[:checked]:text-foreground has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                            >
                                <input
                                    v-model="shape"
                                    type="radio"
                                    name="crest_shape"
                                    :value="s.value"
                                    class="sr-only"
                                />
                                <TeamCrest
                                    :team="{ ...drawn, crest_shape: s.value }"
                                    class="h-12 w-11"
                                    aria-hidden="true"
                                />
                                {{ s.label }}
                            </label>
                        </div>
                        <InputError :message="errors.crest_shape" />
                    </div>

                    <div
                        role="radiogroup"
                        aria-labelledby="crest-source-label"
                        class="mt-2 grid gap-2"
                    >
                        <span
                            id="crest-source-label"
                            class="text-sm font-medium"
                            >Escudo oficial</span
                        >
                        <div
                            class="inline-flex w-full flex-wrap gap-1 rounded-lg border bg-muted/50 p-1 sm:w-auto sm:justify-self-start"
                        >
                            <label
                                v-for="option in sources"
                                :key="option.value"
                                class="flex flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-md px-3 py-1.5 text-sm text-muted-foreground transition-colors hover:text-foreground has-[:checked]:bg-background has-[:checked]:text-foreground has-[:checked]:shadow-sm has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring sm:flex-none"
                            >
                                <input
                                    v-model="source"
                                    type="radio"
                                    name="crest_source"
                                    :value="option.value"
                                    class="sr-only"
                                />
                                <component :is="option.icon" class="size-4" />
                                {{ option.label }}
                            </label>
                        </div>

                        <div v-show="source === 'upload'" class="grid gap-2">
                            <Label for="crest_file" class="sr-only"
                                >Imagem do escudo</Label
                            >
                            <input
                                id="crest_file"
                                ref="fileInput"
                                name="crest_file"
                                type="file"
                                accept="image/png,image/jpeg,image/webp,image/gif"
                                :disabled="source !== 'upload'"
                                class="block w-full cursor-pointer rounded-md border bg-background text-sm text-muted-foreground file:mr-3 file:cursor-pointer file:border-0 file:border-r file:bg-muted file:px-3 file:py-2 file:text-sm file:font-medium file:text-foreground"
                                @change="pickFile"
                            />
                            <p class="text-xs text-muted-foreground">
                                <template v-if="fileName"
                                    >Nova imagem: {{ fileName }}. Ela substitui
                                    a atual quando você salvar.</template
                                >
                                <template v-else-if="savedUpload"
                                    >A imagem enviada antes continua valendo.
                                    Escolha outra para trocar.</template
                                >
                                <template v-else
                                    >PNG, JPG, WebP ou GIF com até 2 MB. Fundo
                                    transparente fica melhor no
                                    placar.</template
                                >
                            </p>
                            <InputError :message="errors.crest_file" />
                        </div>

                        <div v-show="source === 'link'" class="grid gap-2">
                            <Label for="crest_link" class="sr-only"
                                >Link da imagem do escudo</Label
                            >
                            <Input
                                id="crest_link"
                                v-model="link"
                                name="crest_link"
                                type="url"
                                inputmode="url"
                                maxlength="2048"
                                :placeholder="linkPlaceholder"
                                :disabled="source !== 'link'"
                            />
                            <p
                                v-if="linkBroken"
                                class="text-xs text-destructive"
                            >
                                Não foi possível carregar essa imagem. Confira o
                                link; até lá, o placar mostra o escudo
                                desenhado.
                            </p>
                            <p v-else class="text-xs text-muted-foreground">
                                Cole o endereço direto de uma imagem (termina em
                                .png, .jpg, .webp…).
                            </p>
                            <InputError :message="errors.crest_link" />
                        </div>

                        <p
                            v-if="source !== 'none'"
                            class="text-xs text-muted-foreground"
                        >
                            O formato escolhido acima aparece quando não há
                            imagem ou ela não carrega.
                        </p>
                        <InputError :message="errors.crest_source" />
                    </div>
                </fieldset>

                <div class="flex flex-wrap items-center gap-3 sm:col-span-2">
                    <Button type="submit" :disabled="processing">{{
                        team ? 'Salvar time' : 'Criar time'
                    }}</Button>
                    <Button as-child variant="ghost">
                        <Link :href="index()">Voltar para times</Link>
                    </Button>
                </div>
            </div>
        </Form>

        <section v-if="team" aria-labelledby="roster-title" class="space-y-4">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 id="roster-title" class="text-lg font-semibold">
                        Elenco
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        {{ players.length }} jogadores<template
                            v-if="players.length"
                            >:
                            <template
                                v-for="(p, i) in positions.filter(
                                    (p) => counts[p.value],
                                )"
                                :key="p.value"
                                >{{ i ? ', ' : '' }}{{ counts[p.value] }}
                                {{ p.label.toLowerCase() }}</template
                            ></template
                        >
                    </p>
                </div>
            </div>

            <form
                class="grid gap-3 rounded-xl border bg-muted/40 p-3 sm:grid-cols-[5rem_1fr_11rem_auto] sm:items-start"
                @submit.prevent="addPlayer"
            >
                <div class="grid gap-1">
                    <Label
                        for="new-player-number"
                        class="sr-only sm:not-sr-only sm:text-xs sm:text-muted-foreground"
                        >Camisa</Label
                    >
                    <Input
                        id="new-player-number"
                        v-model.number="addForm.number"
                        type="number"
                        min="1"
                        max="99"
                        required
                        placeholder="Nº"
                    />
                </div>
                <div class="grid gap-1">
                    <Label
                        for="new-player-name"
                        class="sr-only sm:not-sr-only sm:text-xs sm:text-muted-foreground"
                        >Nome</Label
                    >
                    <Input
                        id="new-player-name"
                        v-model="addForm.name"
                        required
                        maxlength="80"
                        placeholder="Nome do jogador"
                    />
                </div>
                <div class="grid gap-1">
                    <Label
                        for="new-player-position"
                        class="sr-only sm:not-sr-only sm:text-xs sm:text-muted-foreground"
                        >Posição</Label
                    >
                    <NativeSelect
                        id="new-player-position"
                        v-model="addForm.position"
                    >
                        <option
                            v-for="p in positions"
                            :key="p.value"
                            :value="p.value"
                        >
                            {{ p.label }}
                        </option>
                    </NativeSelect>
                </div>
                <Button
                    type="submit"
                    :disabled="addForm.processing"
                    class="sm:mt-5"
                >
                    <Plus class="size-4" />
                    Adicionar
                </Button>
                <InputError
                    class="sm:col-span-4"
                    :message="
                        addForm.errors.number ??
                        addForm.errors.name ??
                        addForm.errors.position
                    "
                />
            </form>

            <p
                v-if="players.length === 0"
                class="rounded-xl border border-dashed p-6 text-sm text-muted-foreground"
            >
                Elenco vazio. São necessários pelo menos 11 jogadores para
                publicar uma escalação.
            </p>

            <ul
                v-else
                class="divide-y overflow-hidden rounded-xl border bg-card"
            >
                <li v-for="player in players" :key="player.id">
                    <form
                        v-if="editingId === player.id"
                        class="grid gap-3 bg-primary/5 p-3 sm:grid-cols-[5rem_1fr_11rem_auto] sm:items-center"
                        @submit.prevent="saveEdit"
                        @keydown.esc="editingId = null"
                    >
                        <Input
                            v-model.number="editForm.number"
                            type="number"
                            min="1"
                            max="99"
                            required
                            :aria-label="`Camisa de ${player.name}`"
                        />
                        <Input
                            :id="`player-${player.id}-name`"
                            v-model="editForm.name"
                            required
                            maxlength="80"
                            :aria-label="`Nome de ${player.name}`"
                        />
                        <NativeSelect
                            v-model="editForm.position"
                            :aria-label="`Posição de ${player.name}`"
                        >
                            <option
                                v-for="p in positions"
                                :key="p.value"
                                :value="p.value"
                            >
                                {{ p.label }}
                            </option>
                        </NativeSelect>
                        <div class="flex gap-1">
                            <Button
                                type="submit"
                                size="icon"
                                :disabled="editForm.processing"
                                aria-label="Salvar jogador"
                            >
                                <Check class="size-4" />
                            </Button>
                            <Button
                                type="button"
                                size="icon"
                                variant="ghost"
                                aria-label="Cancelar edição"
                                @click="editingId = null"
                            >
                                <X class="size-4" />
                            </Button>
                        </div>
                        <InputError
                            class="sm:col-span-4"
                            :message="
                                editForm.errors.number ??
                                editForm.errors.name ??
                                editForm.errors.position
                            "
                        />
                    </form>

                    <div v-else class="flex items-center gap-3 px-3 py-2">
                        <span
                            class="grid size-9 shrink-0 place-items-center rounded-md font-display text-lg font-bold tabular-nums"
                            :style="{
                                background: team.primary_color,
                                color: team.secondary_color,
                            }"
                        >
                            {{ player.number }}
                        </span>
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium">{{
                                player.name
                            }}</span>
                            <span class="block text-xs text-muted-foreground">{{
                                positionLabel[player.position] ??
                                player.position
                            }}</span>
                        </span>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-8"
                            :aria-label="`Editar ${player.name}`"
                            @click="startEdit(player)"
                        >
                            <Pencil class="size-4" />
                        </Button>
                        <ConfirmDelete
                            :title="`Remover ${player.name}?`"
                            description="O jogador sai do elenco e das escalações publicadas. Lances já narrados mantêm o texto."
                            confirm-label="Remover jogador"
                            :href="destroyPlayer(player.id)"
                        >
                            <Button
                                variant="ghost"
                                size="icon"
                                class="size-8 text-muted-foreground hover:text-destructive"
                                :aria-label="`Remover ${player.name}`"
                            >
                                <Trash2 class="size-4" />
                            </Button>
                        </ConfirmDelete>
                    </div>
                </li>
            </ul>
        </section>
    </div>
</template>
