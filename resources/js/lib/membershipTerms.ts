export function entryPassTerms(
    entries: number | null,
    months: number | null,
): string {
    const count = entries ?? 0;
    const word =
        count === 1
            ? 'wejście'
            : count % 10 >= 2 &&
                count % 10 <= 4 &&
                (count % 100 < 12 || count % 100 > 14)
              ? 'wejścia'
              : 'wejść';
    return `${count} ${word} · ${months === null ? 'bez ograniczenia czasowego' : `ważność: ${months} mies.`}`;
}
