// Keep canonical server values intact; Polish fields display the national part.
export function phoneNumberForInput(value: string | number | undefined) {
    if (typeof value !== 'string') return value;
    const normalized = value.replace(/[\s().-]/g, '');
    const polish = /^(?:\+48|0048)([1-9][0-9]{8})$/.exec(normalized);
    return polish ? polish[1] : value;
}
