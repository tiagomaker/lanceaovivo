import type { FanChoices, FanInteractions } from '@/types';

export type FanResponse = { interactions: FanInteractions; mine: FanChoices };

export class FanError extends Error {}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * Votes, reactions and goal alerts go through plain fetch, not Inertia
 * visits: they must not reload the page or show Inertia's error modal.
 */
export async function fanRequest<T = FanResponse>(
    url: string,
    method: 'post' | 'delete',
    body: Record<string, unknown>,
): Promise<T | null> {
    const response = await fetch(url, {
        method: method.toUpperCase(),
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
        },
        body: JSON.stringify(body),
    });

    if (response.status === 429) {
        throw new FanError('Calma! Espere um pouco antes de votar de novo.');
    }

    if (!response.ok) {
        const data = await response.json().catch(() => null);
        const first = data?.errors
            ? (Object.values(data.errors)[0] as string[] | undefined)?.[0]
            : null;

        throw new FanError(first ?? 'Não deu certo agora. Tente de novo.');
    }

    return response.status === 204 ? null : ((await response.json()) as T);
}

export function percent(part: number, total: number): number {
    return total > 0 ? Math.round((part / total) * 100) : 0;
}
