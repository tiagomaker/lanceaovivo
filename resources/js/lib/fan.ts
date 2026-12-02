import { jsonRequest, RequestError } from '@/lib/json';
import type { FanChoices, FanInteractions } from '@/types';

export type FanResponse = { interactions: FanInteractions; mine: FanChoices };

export class FanError extends Error {}

/**
 * Votes, reactions and goal alerts go through plain fetch, not Inertia
 * visits: they must not reload the page or show Inertia's error modal.
 */
export async function fanRequest<T = FanResponse>(
    url: string,
    method: 'post' | 'delete',
    body: Record<string, unknown>,
): Promise<T | null> {
    try {
        return await jsonRequest<T>(url, method, body);
    } catch (error) {
        if (error instanceof RequestError) {
            throw new FanError(
                error.status === 429
                    ? 'Calma! Espere um pouco antes de votar de novo.'
                    : error.message,
            );
        }

        throw error;
    }
}

export function percent(part: number, total: number): number {
    return total > 0 ? Math.round((part / total) * 100) : 0;
}
