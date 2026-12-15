import type { AdminPriceItem } from '@/types/pricing';

const plural = new Intl.PluralRules('pl');

function count(value: number, one: string, few: string, many: string): string {
    const form = plural.select(value);
    return `${value} ${form === 'one' ? one : form === 'few' ? few : many}`;
}

export function priceCategorySummary(category: AdminPriceItem): string {
    const plans = category.plansCount ?? 0;
    const services = category.servicesCount ?? 0;
    const total = plans + services;
    if (!total) return 'Brak karnetów i usług';

    const parts = [];
    if (plans) parts.push(count(plans, 'karnet', 'karnety', 'karnetów'));
    if (services) parts.push(count(services, 'usługa', 'usługi', 'usług'));

    const visible = category.is_published
        ? (category.visibleItemsCount ?? 0)
        : 0;
    const hidden = total - visible;
    if (total === 1) {
        const status = plans
            ? visible
                ? 'widoczny'
                : 'ukryty'
            : visible
              ? 'widoczna'
              : 'ukryta';
        return `${parts[0]} ${status}`;
    }
    if (!hidden || !visible) {
        parts.push(hidden ? 'Wszystkie ukryte' : 'Wszystkie widoczne');
    } else {
        const mixed = plans && services;
        parts.push(
            count(
                visible,
                mixed ? 'widoczna pozycja' : plans ? 'widoczny' : 'widoczna',
                'widoczne',
                'widocznych',
            ),
        );
        parts.push(
            count(
                hidden,
                mixed ? 'ukryta pozycja' : plans ? 'ukryty' : 'ukryta',
                'ukryte',
                'ukrytych',
            ),
        );
    }
    return parts.join(' · ');
}
