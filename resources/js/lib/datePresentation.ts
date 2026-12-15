const dateParts = {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
} as const;

export function formatInstant(
    value: string,
    time?: 'minutes' | 'seconds',
    timeZone = 'Europe/Warsaw',
): string {
    return new Intl.DateTimeFormat('pl-PL', {
        ...dateParts,
        timeZone,
        ...(time && { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }),
        ...(time === 'seconds' && { second: '2-digit' }),
    }).format(new Date(value));
}

export function formatLocalDate(value: string): string {
    if (!value) return '';

    const [date, time] = value.split('T');
    const [year, month, day] = date.split('-');
    return [day, month, year].join('.') + (time ? ' ' + time : '');
}

export function parseLocalDate(value: string, withTime = false): string {
    const pattern = withTime
        ? /^(\d{1,2})\.(\d{1,2})\.(\d{4})\s+([01]\d|2[0-3]):([0-5]\d)$/
        : /^(\d{1,2})\.(\d{1,2})\.(\d{4})$/;
    const match = pattern.exec(value.trim());
    if (!match) return '';

    const [, day, month, year, hour, minute] = match;
    const date = `${year}-${month.padStart(2, '0')}-${day.padStart(2, '0')}`;
    const utc = new Date(`${date}T00:00:00Z`);
    if (
        year === '0000' ||
        Number.isNaN(utc.getTime()) ||
        utc.toISOString().slice(0, 10) !== date
    ) {
        return '';
    }

    return withTime ? `${date}T${hour}:${minute}` : date;
}
