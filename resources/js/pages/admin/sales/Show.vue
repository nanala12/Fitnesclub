<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    CalendarDays,
    FileText,
    History,
    Ticket,
} from '@lucide/vue';
import ActionButton from '@/components/shared/ActionButton.vue';
import {
    businessDate,
    orderDate,
    orderTitles,
    paymentMethods,
    salesChannels,
} from '@/lib/orderPresentation';
import { index } from '@/routes/admin/sales';
import type { CheckoutOrder } from '@/types/checkout';
import type { PaymentMethod } from '@/types/admin-sales';
type Person = {
    name: string;
    phone: string;
    email: string;
    historyUrl: string | null;
};
defineProps<{
    order: CheckoutOrder;
    holder: Person;
    purchaser: Person;
    createdBy: string | null;
    payments: {
        id: number;
        status: string;
        method: PaymentMethod;
        amountLabel: string;
        confirmedAt: string | null;
        confirmedBy: string | null;
    }[];
    auditUrl: string;
    deliveriesUrl: string;
    receptionUrl: string;
    renewalHistoryUrl: string | null;
}>();
const statuses: Record<string, string> = {
    initiated: 'Przygotowywanie',
    pending: 'Oczekuje',
    unknown: 'Wymaga sprawdzenia',
    confirmed: 'Potwierdzona',
    failed: 'Nieudana',
    cancelled: 'Anulowana',
};
</script>
<template>
    <Head title="Szczegóły sprzedaży" />
    <div class="mx-auto w-full max-w-7xl space-y-6">
        <Link
            :href="index()"
            class="inline-flex min-h-11 items-center gap-2 text-sm text-muted-foreground hover:text-foreground"
        >
            <ArrowLeft class="size-4" aria-hidden="true" /> Sprzedaż i karnety
        </Link>

        <section
            class="overflow-hidden rounded-2xl border bg-card"
            aria-labelledby="sale-heading"
        >
            <div
                class="flex flex-col gap-5 p-5 sm:p-7 lg:flex-row lg:items-start lg:justify-between"
            >
                <div class="min-w-0 space-y-3">
                    <p
                        class="text-xs font-semibold tracking-widest text-muted-foreground uppercase"
                    >
                        Szczegóły sprzedaży
                    </p>
                    <h1
                        id="sale-heading"
                        class="text-2xl font-bold break-words sm:text-3xl"
                    >
                        {{ order.planName }}
                    </h1>
                    <p
                        class="inline-flex rounded-lg bg-secondary px-3 py-2 text-sm font-semibold"
                    >
                        {{ orderTitles[order.state] }}
                    </p>
                </div>
                <div class="shrink-0 lg:text-right">
                    <p class="text-xs font-semibold text-muted-foreground">
                        Kwota zakupu
                    </p>
                    <p class="mt-1 text-3xl font-bold tabular-nums">
                        {{ order.priceLabel }}
                    </p>
                    <p class="mt-2 text-sm text-muted-foreground">
                        {{ salesChannels[order.salesChannel] }} ·
                        {{ paymentMethods[order.paymentMethod] }}
                    </p>
                </div>
            </div>
            <dl
                class="grid gap-5 border-t px-5 py-5 text-sm sm:grid-cols-2 sm:px-7 xl:grid-cols-3"
            >
                <div>
                    <dt class="text-muted-foreground">Data zakupu</dt>
                    <dd class="mt-1 font-medium">
                        {{ orderDate(order.orderedAt) }}
                    </dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Sprzedaż zapisał(a)</dt>
                    <dd class="mt-1 font-medium">
                        {{ createdBy ?? 'Zakup online' }}
                    </dd>
                </div>
                <div class="min-w-0">
                    <dt class="text-muted-foreground">Numer zamówienia</dt>
                    <dd class="mt-1 font-mono text-xs leading-5 break-all">
                        {{ order.reference }}
                    </dd>
                </div>
            </dl>
            <div
                v-if="
                    order.startsOn ||
                    order.expiresOn ||
                    order.entriesRemaining !== null
                "
                class="border-t bg-secondary/40 px-5 py-5 sm:px-7"
            >
                <h2 class="flex items-center gap-2 text-sm font-semibold">
                    <CalendarDays class="size-4" aria-hidden="true" /> Ważność
                    karnetu
                </h2>
                <dl class="mt-4 grid max-w-3xl gap-4 text-sm sm:grid-cols-3">
                    <div v-if="order.startsOn">
                        <dt class="text-muted-foreground">Ważny od</dt>
                        <dd class="mt-1 font-semibold">
                            {{ businessDate(order.startsOn) }}
                        </dd>
                    </div>
                    <div v-if="order.expiresOn">
                        <dt class="text-muted-foreground">
                            Ważny do (włącznie)
                        </dt>
                        <dd class="mt-1 font-semibold">
                            {{ businessDate(order.expiresOn) }}
                        </dd>
                    </div>
                    <div v-if="order.entriesRemaining !== null">
                        <dt class="text-muted-foreground">Pozostałe wejścia</dt>
                        <dd class="mt-1 font-semibold">
                            {{ order.entriesRemaining }}
                        </dd>
                    </div>
                </dl>
            </div>
        </section>

        <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <div class="min-w-0 space-y-6">
                <div class="grid gap-4 md:grid-cols-2">
                    <section
                        v-for="(person, label) in {
                            Posiadacz: holder,
                            Kupujący: purchaser,
                        }"
                        :key="label"
                        class="min-w-0 rounded-2xl border bg-card p-5 sm:p-6"
                    >
                        <h2 class="text-lg font-bold">{{ label }}</h2>
                        <dl class="mt-4 space-y-4 text-sm">
                            <div>
                                <dt
                                    class="text-xs font-semibold text-muted-foreground"
                                >
                                    Imię i nazwisko
                                </dt>
                                <dd
                                    class="mt-1 text-base font-semibold break-words"
                                >
                                    {{ person.name }}
                                </dd>
                            </div>
                            <div>
                                <dt
                                    class="text-xs font-semibold text-muted-foreground"
                                >
                                    Telefon
                                </dt>
                                <dd class="mt-1 break-words">
                                    {{
                                        person.phone.replace(
                                            /^(\+48)(\d{3})(\d{3})(\d{3})$/,
                                            '$1 $2 $3 $4',
                                        )
                                    }}
                                </dd>
                            </div>
                            <div>
                                <dt
                                    class="text-xs font-semibold text-muted-foreground"
                                >
                                    Adres e-mail
                                </dt>
                                <dd class="mt-1 break-all">
                                    {{ person.email }}
                                </dd>
                            </div>
                        </dl>
                        <div class="mt-5 border-t pt-4">
                            <ActionButton
                                v-if="person.historyUrl"
                                as-child
                                variant="outline"
                                ><Link :href="person.historyUrl"
                                    >Historia konta</Link
                                ></ActionButton
                            >
                            <p v-else class="text-sm text-muted-foreground">
                                Brak powiązania tej osoby z kontem. Dane
                                pozostają częścią tego zakupu.
                            </p>
                        </div>
                    </section>
                </div>

                <section
                    class="overflow-hidden rounded-2xl border bg-card"
                    aria-labelledby="payments-heading"
                >
                    <div
                        class="flex items-center justify-between gap-3 border-b px-5 py-4 sm:px-6"
                    >
                        <h2 id="payments-heading" class="text-lg font-bold">
                            Próby płatności
                        </h2>
                        <span
                            class="rounded-full bg-secondary px-2.5 py-1 text-xs font-semibold"
                            >{{ payments.length }}</span
                        >
                    </div>
                    <p
                        v-if="!payments.length"
                        class="p-5 text-sm text-muted-foreground"
                    >
                        Brak zapisanych płatności.
                    </p>
                    <ol v-else class="divide-y">
                        <li
                            v-for="payment in payments"
                            :key="payment.id"
                            class="p-5 sm:px-6"
                        >
                            <div
                                class="flex flex-wrap items-start justify-between gap-3"
                            >
                                <div>
                                    <p class="text-sm font-semibold">
                                        Płatność #{{ payment.id }} ·
                                        {{ statuses[payment.status] }}
                                    </p>
                                    <p
                                        class="mt-1 text-sm text-muted-foreground"
                                    >
                                        {{ paymentMethods[payment.method] }}
                                    </p>
                                </div>
                                <p class="font-semibold tabular-nums">
                                    {{ payment.amountLabel }}
                                </p>
                            </div>
                            <p
                                v-if="payment.confirmedAt"
                                class="mt-3 text-xs leading-relaxed text-muted-foreground"
                            >
                                Potwierdzono:
                                {{ orderDate(payment.confirmedAt) }} ·
                                {{
                                    payment.confirmedBy ??
                                    `Zweryfikowano przez ${paymentMethods[payment.method]}`
                                }}
                            </p>
                        </li>
                    </ol>
                </section>
            </div>

            <section
                class="min-w-0 rounded-2xl border bg-card p-5 sm:p-6"
                aria-labelledby="actions-heading"
            >
                <h2 id="actions-heading" class="text-lg font-bold">
                    Obsługa zakupu
                </h2>
                <p class="mt-2 text-sm leading-relaxed text-muted-foreground">
                    Zarządzaj karnetem i sprawdź historię tego zakupu.
                </p>
                <div class="mt-5 space-y-3">
                    <ActionButton
                        as-child
                        class="h-auto w-full justify-start py-3 text-left whitespace-normal"
                        ><Link :href="receptionUrl"
                            ><Ticket
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            Obsługa karnetu i wejścia</Link
                        ></ActionButton
                    >
                    <ActionButton
                        as-child
                        variant="outline"
                        class="h-auto w-full justify-start py-3 text-left whitespace-normal"
                        ><Link :href="auditUrl"
                            ><History
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            Historia operacji tego zakupu</Link
                        ></ActionButton
                    >
                    <ActionButton
                        as-child
                        variant="outline"
                        class="h-auto w-full justify-start py-3 text-left whitespace-normal"
                        ><Link :href="deliveriesUrl"
                            ><FileText
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            Wysyłki PDF tego zakupu</Link
                        ></ActionButton
                    >
                    <ActionButton
                        v-if="renewalHistoryUrl"
                        as-child
                        variant="outline"
                        class="h-auto w-full justify-start py-3 text-left whitespace-normal"
                        ><Link :href="renewalHistoryUrl"
                            ><History
                                class="size-4 shrink-0"
                                aria-hidden="true"
                            />
                            Historia karnetu i przedłużeń</Link
                        ></ActionButton
                    >
                </div>
            </section>
        </div>
    </div>
</template>
