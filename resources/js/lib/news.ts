const relative = new Intl.RelativeTimeFormat('pt-BR', { numeric: 'auto' });

/** "há 5 minutos", "há 2 horas", "ontem". */
export function timeAgo(iso: string, now = Date.now()): string {
    const minutes = Math.round((new Date(iso).getTime() - now) / 60_000);

    if (Math.abs(minutes) < 60) {
        return relative.format(Math.min(minutes, 0), 'minute');
    }

    const hours = Math.round(minutes / 60);

    if (Math.abs(hours) < 24) {
        return relative.format(hours, 'hour');
    }

    return relative.format(Math.round(hours / 24), 'day');
}
