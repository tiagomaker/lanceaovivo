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

/** What a person reads when a request fails without a message of its own. */
export function statusMessage(status: number, fallback: string): string {
    switch (true) {
        case status === 0:
            return 'Sem conexão com o site. Confira a internet e tente de novo.';
        case status === 401:
            return 'Sua sessão terminou. Entre de novo para continuar.';
        case status === 403:
            return 'Você não tem permissão para fazer isso.';
        case status === 413:
            return 'O arquivo enviado é grande demais. Tente um menor.';
        case status === 419:
            return 'A página ficou aberta muito tempo sem uso. Recarregue e tente de novo.';
        case status === 429:
            return 'Muitas tentativas seguidas. Espere um minuto e tente de novo.';
        case status === 503:
            return 'O site está em uma manutenção rápida. Tente de novo em instantes.';
        case status >= 500:
            return 'Algo deu errado do nosso lado e o erro já foi registrado. Tente de novo em instantes.';
        default:
            return fallback;
    }
}

/**
 * A plain JSON request to the app, outside Inertia's visits: several can run
 * at once, and none reloads the page. Every failure comes back as a
 * RequestError with a message for people: the first validation message,
 * or one for the kind of failure. Never the server's technical text.
 */
export async function jsonRequest<T>(
    url: string,
    method: 'post' | 'delete',
    body: Record<string, unknown>,
    fallback = 'Não deu certo agora. Tente de novo.',
): Promise<T | null> {
    let response: Response;
    try {
        response = await fetch(url, {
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
    } catch {
        throw new RequestError(statusMessage(0, fallback), 0);
    }

    if (!response.ok) {
        const data = await response.json().catch(() => null);
        const first = data?.errors
            ? (Object.values(data.errors)[0] as string[] | undefined)?.[0]
            : null;

        throw new RequestError(
            first ?? statusMessage(response.status, fallback),
            response.status,
        );
    }

    if (response.status === 204) {
        return null;
    }

    try {
        return (await response.json()) as T;
    } catch {
        throw new RequestError(fallback, response.status);
    }
}
