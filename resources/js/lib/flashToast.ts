import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import { statusMessage } from '@/lib/json';
import type { FlashToast } from '@/types/ui';

export function initializeFlashToast(): void {
    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (!data) {
            return;
        }

        toast[data.type](data.message);
    });
}

/**
 * The server already turns errors into a message or the site's error page
 * (App\Http\Errors\FriendlyErrors). Whatever still arrives as an error is
 * never shown as Laravel's page in a pop-up in production: a background
 * refresh fails quietly and the page waits for the next one, anything else
 * gets a plain message. In development the pop-up stays, with the details.
 */
export function initializeErrorHandling(): void {
    if (import.meta.env.DEV) {
        return;
    }

    router.on('httpException', (event) => {
        event.preventDefault();

        const { status } = event.detail.response;
        if (status >= 500 || status === 429) {
            console.warn(`Request failed with status ${status}.`);
        }
    });

    router.on('networkError', (event) => {
        event.preventDefault();
        toast.error(statusMessage(0, ''));
    });
}
