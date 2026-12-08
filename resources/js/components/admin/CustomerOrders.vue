<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import ActionButton from '@/components/shared/ActionButton.vue';
import { businessDate, orderDate, orderTitles } from '@/lib/orderPresentation';
import type { AdminCustomerOrder } from '@/types/customers';
defineProps<{ orders: AdminCustomerOrder[] }>();
</script>

<template>
    <ul class="space-y-6">
        <li v-for="order in orders" :key="order.reference">
            <article
                class="min-w-0 overflow-hidden rounded-2xl border border-border bg-card shadow-sm"
            >
                <header
                    class="flex flex-col justify-between gap-4 border-b border-border bg-secondary/60 p-5 sm:p-6 xl:flex-row xl:items-start"
                >
                    <div class="min-w-0 space-y-2">
                        <h2 class="text-lg font-bold break-words">
                            {{ order.planName }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            Data zakupu: {{ orderDate(order.orderedAt) }}
                        </p>
                        <p
                            class="inline-flex rounded-md border border-border bg-card px-2.5 py-1.5 text-xs font-semibold"
                        >
                            {{ orderTitles[order.state] }}
                        </p>
                    </div>
                    <div
                        class="flex shrink-0 flex-wrap items-center gap-3 xl:justify-end"
                    >
                        <p class="mr-2 text-lg font-bold tabular-nums">
                            {{ order.priceLabel }}
                        </p>
                        <ActionButton as-child variant="outline"
                            ><Link :href="order.showUrl"
                                >Szczegóły zakupu</Link
                            ></ActionButton
                        >
                        <ActionButton as-child variant="ghost"
                            ><Link :href="order.handlingUrl"
                                >Obsługa karnetu</Link
                            ></ActionButton
                        >
                    </div>
                </header>
                <div class="grid gap-5 p-5 text-sm sm:p-6 lg:grid-cols-3">
                    <section class="min-w-0">
                        <h3 class="text-xs font-semibold text-muted-foreground">
                            Posiadacz karnetu
                        </h3>
                        <p class="mt-2 font-semibold break-words">
                            {{ order.holderName }}
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{
                                order.holderHasAccount
                                    ? 'Konto użytkownika'
                                    : 'Bez konta'
                            }}
                        </p>
                        <dl class="mt-3 flex flex-wrap gap-x-2 gap-y-1">
                            <dt class="text-muted-foreground">
                                Telefon posiadacza
                            </dt>
                            <dd class="break-words">
                                {{
                                    order.holderPhone.replace(
                                        /^(\+48)(\d{3})(\d{3})(\d{3})$/,
                                        '$1 $2 $3 $4',
                                    )
                                }}
                            </dd>
                        </dl>
                    </section>
                    <section class="min-w-0 lg:border-l lg:pl-5">
                        <h3 class="text-xs font-semibold text-muted-foreground">
                            Kupujący
                        </h3>
                        <p class="mt-2 font-semibold break-words">
                            {{ order.purchaserName }}
                        </p>
                        <p class="mt-1 text-xs text-muted-foreground">
                            {{
                                order.purchaserHasAccount
                                    ? 'Konto użytkownika'
                                    : 'Bez konta'
                            }}
                        </p>
                        <dl class="mt-3 flex flex-wrap gap-x-2 gap-y-1">
                            <dt class="text-muted-foreground">
                                Telefon kupującego
                            </dt>
                            <dd class="break-words">
                                {{
                                    order.purchaserPhone.replace(
                                        /^(\+48)(\d{3})(\d{3})(\d{3})$/,
                                        '$1 $2 $3 $4',
                                    )
                                }}
                            </dd>
                        </dl>
                    </section>
                    <section class="min-w-0 rounded-lg bg-secondary/30 p-4">
                        <h3 class="text-xs font-semibold text-muted-foreground">
                            Ważność i wejścia
                        </h3>
                        <dl
                            v-if="
                                order.startsOn ||
                                order.expiresOn ||
                                order.entriesRemaining !== null
                            "
                            class="mt-3 space-y-2"
                        >
                            <div v-if="order.startsOn">
                                <dt class="text-xs text-muted-foreground">
                                    Ważny od
                                </dt>
                                <dd class="mt-0.5 font-medium">
                                    {{ businessDate(order.startsOn) }}
                                </dd>
                            </div>
                            <div v-if="order.expiresOn">
                                <dt class="text-xs text-muted-foreground">
                                    Ważny do (włącznie)
                                </dt>
                                <dd class="mt-0.5 font-medium">
                                    {{ businessDate(order.expiresOn) }}
                                </dd>
                            </div>
                            <div
                                v-if="order.entriesRemaining !== null"
                                class="flex flex-wrap items-baseline justify-between gap-2"
                            >
                                <dt class="text-muted-foreground">
                                    Pozostałe wejścia
                                </dt>
                                <dd class="font-semibold tabular-nums">
                                    {{ order.entriesRemaining }}
                                </dd>
                            </div>
                        </dl>
                        <p v-else class="mt-3 text-sm text-muted-foreground">
                            Termin ważności nie został jeszcze ustalony.
                        </p>
                    </section>
                </div>
            </article>
        </li>
    </ul>
</template>
