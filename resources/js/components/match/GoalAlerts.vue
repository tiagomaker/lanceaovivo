<script setup lang="ts">
import { Bell, BellOff, BellRing } from '@lucide/vue';
import { computed, onMounted, ref } from 'vue';
import { fanRequest, FanError } from '@/lib/fan';
import { destroy, store } from '@/routes/games/push';

const props = defineProps<{ gameId: number; publicKey: string }>();

type State = 'loading' | 'off' | 'on' | 'blocked' | 'unsupported' | 'ios';

const state = ref<State>('loading');
const busy = ref(false);
const message = ref('');
const storageKey = computed(() => `lav:goal-alerts:${props.gameId}`);

const isIos = () => /iphone|ipad|ipod/i.test(navigator.userAgent);
const isStandalone = () =>
    window.matchMedia('(display-mode: standalone)').matches ||
    (navigator as Navigator & { standalone?: boolean }).standalone === true;

function supported(): boolean {
    return (
        'serviceWorker' in navigator &&
        'PushManager' in window &&
        'Notification' in window
    );
}

onMounted(async () => {
    if (!supported()) {
        // iPhone only allows alerts from the site added to the home screen.
        state.value = isIos() && !isStandalone() ? 'ios' : 'unsupported';

        return;
    }

    if (Notification.permission === 'denied') {
        state.value = 'blocked';

        return;
    }

    const registration = await navigator.serviceWorker.getRegistration('/');
    const subscription = await registration?.pushManager.getSubscription();
    state.value =
        subscription && localStorage.getItem(storageKey.value) === '1'
            ? 'on'
            : 'off';
});

function keyBytes(base64url: string): Uint8Array<ArrayBuffer> {
    const base64 = (base64url + '='.repeat((4 - (base64url.length % 4)) % 4))
        .replace(/-/g, '+')
        .replace(/_/g, '/');
    const raw = atob(base64);
    const bytes = new Uint8Array(new ArrayBuffer(raw.length));
    for (let i = 0; i < raw.length; i++) {
        bytes[i] = raw.charCodeAt(i);
    }

    return bytes;
}

async function subscribe(
    registration: ServiceWorkerRegistration,
): Promise<PushSubscription> {
    const options = {
        userVisibleOnly: true,
        applicationServerKey: keyBytes(props.publicKey),
    };
    const existing = await registration.pushManager.getSubscription();

    if (existing) {
        try {
            return await registration.pushManager.subscribe(options);
        } catch {
            // Subscribed with an older server key: start over.
            await existing.unsubscribe();
        }
    }

    return registration.pushManager.subscribe(options);
}

async function enable() {
    busy.value = true;
    message.value = '';

    try {
        const permission = await Notification.requestPermission();
        if (permission !== 'granted') {
            state.value = permission === 'denied' ? 'blocked' : 'off';

            return;
        }

        const registration = await navigator.serviceWorker.register('/sw.js');
        await navigator.serviceWorker.ready;
        const subscription = (await subscribe(registration)).toJSON();
        const encodings =
            (PushManager as unknown as { supportedContentEncodings?: string[] })
                .supportedContentEncodings ?? [];

        await fanRequest(store(props.gameId).url, 'post', {
            endpoint: subscription.endpoint,
            keys: subscription.keys,
            content_encoding: encodings.includes('aes128gcm')
                ? 'aes128gcm'
                : 'aesgcm',
        });

        localStorage.setItem(storageKey.value, '1');
        state.value = 'on';
        message.value = 'Pronto! Você recebe um aviso a cada gol.';
    } catch (e) {
        message.value =
            e instanceof FanError
                ? e.message
                : 'Este navegador não deixou ativar os avisos.';
    } finally {
        busy.value = false;
    }
}

async function disable() {
    busy.value = true;
    message.value = '';

    try {
        const registration = await navigator.serviceWorker.getRegistration('/');
        const subscription = await registration?.pushManager.getSubscription();
        if (subscription) {
            await fanRequest(destroy(props.gameId).url, 'delete', {
                endpoint: subscription.endpoint,
            });
        }

        localStorage.removeItem(storageKey.value);
        state.value = 'off';
        message.value = 'Avisos desta partida desligados.';
    } catch (e) {
        message.value =
            e instanceof FanError ? e.message : 'Não deu certo agora.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div
        v-if="state !== 'loading' && state !== 'unsupported'"
        class="flex flex-col items-center gap-1.5"
    >
        <button
            v-if="state === 'off' || state === 'on'"
            type="button"
            :disabled="busy"
            :aria-pressed="state === 'on'"
            class="inline-flex h-10 items-center gap-2 rounded-full border px-4 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-flood disabled:opacity-60"
            :class="
                state === 'on'
                    ? 'border-flood/60 bg-flood/10 text-flood'
                    : 'border-white/20 text-chalk hover:border-white/40'
            "
            @click="state === 'on' ? disable() : enable()"
        >
            <BellRing v-if="state === 'on'" class="size-4" aria-hidden="true" />
            <Bell v-else class="size-4" aria-hidden="true" />
            {{
                busy
                    ? 'Um instante…'
                    : state === 'on'
                      ? 'Avisando os gols'
                      : 'Avisar gols no celular'
            }}
        </button>

        <p
            v-else-if="state === 'blocked'"
            class="inline-flex items-center gap-1.5 text-xs text-chalk/55"
        >
            <BellOff class="size-3.5" aria-hidden="true" />
            Notificações bloqueadas para este site no navegador.
        </p>

        <p
            v-else-if="state === 'ios'"
            class="max-w-xs text-center text-xs text-chalk/55"
        >
            <Bell class="inline size-3.5" aria-hidden="true" />
            Para receber aviso de gol no iPhone, toque em Compartilhar →
            “Adicionar à Tela de Início” e abra o site por lá.
        </p>

        <p
            class="text-center text-xs text-chalk/60"
            role="status"
            aria-live="polite"
        >
            {{ message }}
        </p>
    </div>
</template>
