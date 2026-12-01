import type { MaybeRefOrGetter } from 'vue';
import { computed, onScopeDispose, ref, toValue } from 'vue';
import type { GameSummary } from '@/types';

const now = ref(Date.now());
let subscribers = 0;
let timer: ReturnType<typeof setInterval> | null = null;

function subscribe(): () => void {
    subscribers++;

    if (!timer && typeof window !== 'undefined') {
        timer = setInterval(() => (now.value = Date.now()), 1000);
    }

    return () => {
        subscribers--;

        if (subscribers === 0 && timer) {
            clearInterval(timer);
            timer = null;
        }
    };
}

type ClockSource = Pick<
    GameSummary,
    'status' | 'period_started_at' | 'server_time'
>;

/**
 * Running match clock, mirroring Game::currentMinute() on the server.
 * The server's clock is the reference: we keep the offset from the
 * payload's server_time so a skewed device clock doesn't matter.
 */
export function useMatchClock(game: MaybeRefOrGetter<ClockSource>) {
    onScopeDispose(subscribe());

    const offset = computed(() => {
        const serverTime = Date.parse(toValue(game).server_time);

        return Number.isNaN(serverTime) ? 0 : serverTime - Date.now();
    });

    const minute = computed<[number, number | null]>(() => {
        const { status, period_started_at } = toValue(game);
        const running = status === 'first_half' || status === 'second_half';

        if (!running || !period_started_at) {
            if (status === 'half_time') {
                return [45, null];
            }

            return status === 'finished' ? [90, null] : [0, null];
        }

        const elapsed = Math.max(
            0,
            Math.floor(
                (now.value + offset.value - Date.parse(period_started_at)) /
                    1000,
            ),
        );
        const base = status === 'second_half' ? 45 : 0;
        const current = base + Math.floor(elapsed / 60) + 1;
        const limit = base + 45;

        return current > limit ? [limit, current - limit] : [current, null];
    });

    const label = computed(() => {
        const { status } = toValue(game);

        if (status === 'scheduled') {
            return 'Pré-jogo';
        }

        if (status === 'half_time') {
            return 'Intervalo';
        }

        if (status === 'finished') {
            return 'Encerrado';
        }

        const [base, extra] = minute.value;

        return extra ? `${base}+${extra}'` : `${base}'`;
    });

    const seconds = computed(() => {
        const { status, period_started_at } = toValue(game);

        if (
            (status !== 'first_half' && status !== 'second_half') ||
            !period_started_at
        ) {
            return 0;
        }

        return (
            Math.floor(
                (now.value + offset.value - Date.parse(period_started_at)) /
                    1000,
            ) % 60
        );
    });

    return { minute, label, seconds };
}
