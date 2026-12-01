import { usePoll } from '@inertiajs/vue3';
import { useConnectionStatus } from '@laravel/echo-vue';
import { watch } from 'vue';

/**
 * Websocket first; if Reverb is unreachable, quietly fall back to
 * reloading the page props every few seconds so the page never freezes.
 */
export function useLiveFallback(only: string[], interval = 15000) {
    const status = useConnectionStatus();
    const { start, stop } = usePoll(interval, { only }, { autoStart: false });

    watch(
        status,
        (value) => {
            if (value === 'connected') {
                stop();
            } else if (value === 'failed' || value === 'disconnected') {
                start();
            }
        },
        { immediate: true },
    );
}
