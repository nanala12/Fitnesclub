<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    ArrowUpRight,
    CalendarDays,
    Clock3,
    SlidersHorizontal,
    Ticket,
    Users,
} from '@lucide/vue';
import { computed } from 'vue';
import ActionButton from '@/components/shared/ActionButton.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import DateField from '@/components/shared/DateField.vue';
import { formatLocalDate, parseLocalDate } from '@/lib/datePresentation';
import { businessDate, orderDate, orderTitles } from '@/lib/orderPresentation';
import { dashboard as dashboardRoute } from '@/routes/admin';
import { index as sales } from '@/routes/admin/sales';
import type { CheckoutOrder } from '@/types/checkout';
const props = defineProps<{
    dashboard: {
        today: string;
        from: string;
        to: string;
        customerAccounts: number;
        activeMemberships: number;
        expiringMemberships: number;
        salesCount: number;
        salesLabel: string;
        recentOrders: {
            reference: string;
            planName: string;
            state: CheckoutOrder['state'];
            priceLabel: string;
            orderedAt: string;
            showUrl: string;
        }[];
    };
}>();
const form = useForm({
    from: formatLocalDate(props.dashboard.from),
    to: formatLocalDate(props.dashboard.to),
});
function showPeriod() {
    form.transform(({ from, to }) => ({
        from: parseLocalDate(from),
        to: parseLocalDate(to),
    })).get(dashboardRoute.url(), { preserveScroll: true });
}
const metrics = computed(() => [
    {
        key: 'customers',
        title: 'Konta klientów',
        value: props.dashboard.customerAccounts,
        icon: Users,
        description:
            'Wszystkie zarejestrowane konta klientów, niezależnie od zakupów.',
    },
    {
        key: 'active',
        title: 'Aktywne karnety',
        value: props.dashboard.activeMemberships,
        icon: Ticket,
        description: 'Ważne dzisiaj, z dostępnym limitem wejść lub bez limitu.',
    },
    {
        key: 'expiring',
        title: 'Kończące ważność',
        value: props.dashboard.expiringMemberships,
        icon: Clock3,
        description:
            'Aktywne karnety z końcem ważności dziś lub w ciągu najbliższych 7 dni.',
    },
]);
</script>

<template>
    <Head title="Panel administratora" />
    <div class="mx-auto max-w-[1440px] space-y-7 sm:space-y-8">
        <header class="flex flex-wrap items-end justify-between gap-5 pt-1">
            <div>
                <p
                    class="mb-2 text-xs font-semibold tracking-[0.18em] text-muted-foreground uppercase"
                >
                    Przegląd klubu
                </p>
                <h1 class="text-3xl font-bold tracking-tight sm:text-4xl">
                    Panel administratora
                </h1>
            </div>
            <p
                class="inline-flex items-center gap-2.5 rounded-full border border-border bg-card px-4 py-2.5 text-sm text-muted-foreground"
            >
                <CalendarDays class="size-4 shrink-0" aria-hidden="true" />
                Stan na {{ businessDate(dashboard.today) }}
            </p>
        </header>

        <div class="grid gap-4 sm:gap-5 md:grid-cols-3">
            <section
                v-for="metric in metrics"
                :key="metric.key"
                :aria-labelledby="`metric-${metric.key}`"
                class="min-w-0 rounded-3xl border border-border bg-card p-5 sm:p-6"
            >
                <div class="flex items-center justify-between gap-3">
                    <h2
                        :id="`metric-${metric.key}`"
                        class="text-sm font-semibold text-muted-foreground"
                    >
                        {{ metric.title }}
                    </h2>
                    <span
                        class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-secondary text-primary"
                    >
                        <component
                            :is="metric.icon"
                            class="size-5"
                            aria-hidden="true"
                        />
                    </span>
                </div>
                <p
                    :data-metric="metric.key"
                    class="mt-5 text-5xl leading-none font-semibold tracking-tight [overflow-wrap:anywhere] tabular-nums sm:text-[3.25rem]"
                >
                    {{ metric.value }}
                </p>
                <p class="mt-4 text-sm leading-relaxed text-muted-foreground">
                    {{ metric.description }}
                </p>
            </section>
        </div>

        <section
            aria-labelledby="sales-period-heading"
            class="grid gap-5 xl:grid-cols-[0.95fr_1.05fr]"
        >
            <div
                class="relative isolate flex min-w-0 flex-col justify-between overflow-hidden rounded-3xl bg-primary p-6 text-primary-foreground sm:p-8"
            >
                <div
                    aria-hidden="true"
                    class="pointer-events-none absolute -top-24 -right-20 -z-10 size-72 rounded-full border border-primary-foreground/10"
                />
                <div
                    aria-hidden="true"
                    class="pointer-events-none absolute -top-12 -right-8 -z-10 size-48 rounded-full border border-primary-foreground/10"
                />
                <div>
                    <p class="text-sm font-medium text-primary-foreground/80">
                        Suma opłat
                    </p>
                    <p
                        data-metric="sales-total"
                        class="mt-4 text-[clamp(2rem,3.5vw,3.5rem)] leading-tight font-semibold tracking-tight [overflow-wrap:anywhere] tabular-nums"
                    >
                        {{ dashboard.salesLabel }}
                    </p>
                </div>
                <div
                    class="mt-7 flex flex-wrap items-end justify-between gap-5 border-t border-primary-foreground/20 pt-5"
                >
                    <div>
                        <p class="text-xs text-primary-foreground/80">
                            Potwierdzone zakupy
                        </p>
                        <p
                            data-metric="sales-count"
                            class="mt-1 text-3xl font-semibold tracking-tight tabular-nums"
                        >
                            {{ dashboard.salesCount }}
                        </p>
                    </div>
                    <p
                        class="max-w-56 text-sm leading-relaxed text-primary-foreground/80"
                    >
                        Sprzedaż online i recepcyjna w wybranym okresie.
                    </p>
                </div>
            </div>

            <div
                class="min-w-0 rounded-3xl border border-border bg-card p-6 sm:p-8"
            >
                <div class="mb-5 flex items-center gap-3">
                    <span
                        class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-secondary text-primary"
                    >
                        <SlidersHorizontal class="size-5" aria-hidden="true" />
                    </span>
                    <h2
                        id="sales-period-heading"
                        class="text-lg font-semibold tracking-tight sm:text-xl"
                    >
                        Sprzedaż w wybranym okresie
                    </h2>
                </div>
                <p class="text-sm leading-relaxed text-muted-foreground">
                    Według daty potwierdzonej opłaty, w czasie lokalnym klubu.
                </p>
                <form class="mt-5 space-y-5" @submit.prevent="showPeriod">
                    <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                        <DateField
                            id="sales-from"
                            v-model="form.from"
                            label="Od"
                            required
                            :error="form.errors.from"
                        />
                        <DateField
                            id="sales-to"
                            v-model="form.to"
                            label="Do (włącznie)"
                            required
                            :error="form.errors.to"
                        />
                    </div>
                    <ActionButton
                        type="submit"
                        class="w-full sm:w-auto"
                        :loading="form.processing"
                    >
                        Pokaż okres
                        <ArrowUpRight class="size-4" aria-hidden="true" />
                    </ActionButton>
                </form>
            </div>
        </section>

        <section
            aria-labelledby="recent-orders-heading"
            class="overflow-hidden rounded-3xl border border-border bg-card"
        >
            <div
                class="flex flex-col items-start justify-between gap-5 border-b border-border p-6 sm:flex-row sm:flex-wrap sm:p-7"
            >
                <div class="min-w-0 sm:min-w-64 sm:flex-1">
                    <h2
                        id="recent-orders-heading"
                        class="text-xl font-semibold tracking-tight sm:text-2xl"
                    >
                        Najnowsze zamówienia
                    </h2>
                    <p
                        class="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground"
                    >
                        Ostatnie 10 zakupów, wszystkie stany. Lista jest
                        niezależna od wybranego okresu opłat.
                    </p>
                </div>
                <ActionButton as-child variant="outline">
                    <Link :href="sales()"
                        >Przegląd sprzedaży
                        <ArrowUpRight class="size-4" aria-hidden="true"
                    /></Link>
                </ActionButton>
            </div>
            <div
                v-if="dashboard.recentOrders.length"
                class="divide-y divide-border"
            >
                <article
                    v-for="order in dashboard.recentOrders"
                    :key="order.reference"
                    class="grid min-w-0 items-center gap-4 p-5 sm:p-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)_minmax(5rem,auto)_auto] xl:gap-5"
                >
                    <div class="flex min-w-0 items-center gap-3.5">
                        <span
                            class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-secondary text-primary"
                        >
                            <Ticket class="size-5" aria-hidden="true" />
                        </span>
                        <div class="min-w-0">
                            <h3 class="font-semibold [overflow-wrap:anywhere]">
                                {{ order.planName }}
                            </h3>
                            <p
                                class="mt-1 text-xs leading-relaxed text-muted-foreground"
                            >
                                {{ orderDate(order.orderedAt) }}
                            </p>
                        </div>
                    </div>
                    <p
                        class="w-fit max-w-full rounded-2xl bg-secondary px-3 py-2 text-xs leading-relaxed font-medium"
                    >
                        {{ orderTitles[order.state] }}
                    </p>
                    <strong
                        class="text-lg font-semibold [overflow-wrap:anywhere] tabular-nums"
                        >{{ order.priceLabel }}</strong
                    >
                    <ActionButton
                        as-child
                        variant="outline"
                        class="w-full sm:w-fit"
                    >
                        <Link :href="order.showUrl"
                            >Szczegóły sprzedaży
                            <ArrowUpRight class="size-4" aria-hidden="true"
                        /></Link>
                    </ActionButton>
                </article>
            </div>
            <EmptyState
                v-else
                title="Brak zamówień"
                description="Nowe zakupy pojawią się tutaj po zapisaniu zamówienia."
                class="rounded-none border-0 py-14 sm:py-16"
            />
        </section>
    </div>
</template>
