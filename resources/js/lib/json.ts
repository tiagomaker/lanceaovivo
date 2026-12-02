export class RequestError extends Error {
    constructor(
        message: string,
        readonly status: number,
    ) {
        super(message);
    }
}

export function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * A plain JSON request to the app, outside Inertia's visits: several can run
 * at once, and none reloads the page. Validation errors come back as a
 * RequestError carrying the first message.
 */
export async function jsonRequest<T>(
    url: string,
    method: 'post' | 'delete',
    body: Record<string, unknown>,
    fallback = 'Não deu certo agora. Tente de novo.',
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

    if (!response.ok) {
        const data = await response.json().catch(() => null);
        const first = data?.errors
            ? (Object.values(data.errors)[0] as string[] | undefined)?.[0]
            : null;

        throw new RequestError(first ?? fallback, response.status);
    }

    return response.status === 204 ? null : ((await response.json()) as T);
}
