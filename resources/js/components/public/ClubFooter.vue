<script setup lang="ts">
import { Mail, MapPin, Phone } from '@lucide/vue';
import { Link } from '@inertiajs/vue3';
import BrandLogo from '@/components/shared/BrandLogo.vue';
import { contact, regulations } from '@/routes/public';
import type { ClubInfo, OpeningHour } from '@/types/public';
withDefaults(
    defineProps<{
        club?: ClubInfo | null;
        openingHours?: OpeningHour[];
        compact?: boolean;
    }>(),
    { club: null, openingHours: () => [], compact: false },
);

const acceptedCards = [
    {
        name: 'Benefit Systems',
        src: '/images/partners/benefit.png',
        width: 167,
        height: 41,
    },
    {
        name: 'Medicover Sport',
        src: '/images/partners/medicover-sport.png',
        width: 147,
        height: 91,
    },
    {
        name: 'FitProfit',
        src: '/images/partners/fitprofit.png',
        width: 115,
        height: 41,
    },
    {
        name: 'PZU Sport',
        src: '/images/partners/pzu.svg',
        width: 227,
        height: 227,
        label: 'PZU Sport',
    },
];
</script>
<template>
    <footer class="bg-sidebar px-4 py-6 text-sidebar-foreground">
        <div
            class="mx-auto grid gap-6"
            :class="
                compact
                    ? 'max-w-6xl'
                    : 'max-w-[1536px] lg:grid-cols-[240px_minmax(0,1fr)_280px] xl:grid-cols-[240px_minmax(0,1fr)_368px]'
            "
        >
            <section
                v-if="!compact"
                aria-labelledby="footer-funding-heading"
                class="order-2 min-w-0 space-y-3 lg:order-1"
            >
                <h2
                    id="footer-funding-heading"
                    class="text-xs font-bold tracking-widest uppercase"
                >
                    Dofinansowanie
                </h2>
                <figure class="space-y-2">
                    <div class="w-full max-w-[266px] rounded-lg bg-white p-2">
                        <img
                            src="/images/partners/funding-lgd.jpg"
                            alt="Unia Europejska, Stowarzyszenie Wspólnie dla Przyszłości i Program Rozwoju Obszarów Wiejskich 2014–2020 — plansza dofinansowania"
                            width="250"
                            height="115"
                            loading="lazy"
                            decoding="async"
                            class="h-auto w-full"
                        />
                    </div>
                    <figcaption class="sr-only">
                        <p>
                            Europejski Fundusz Rolny na rzecz Rozwoju Obszarów
                            Wiejskich: „Europa inwestująca w obszary wiejskie”.
                        </p>
                        <p>
                            Operacja współfinansowana ze środków Unii
                            Europejskiej w ramach poddziałania 19.2 Programu
                            Rozwoju Obszarów Wiejskich na lata 2014–2020.
                        </p>
                    </figcaption>
                </figure>
                <p class="text-xs text-sidebar-foreground/75">PROW 2014–2020</p>
            </section>
            <div
                class="order-1 grid min-w-0 gap-6 lg:order-2"
                :class="
                    compact
                        ? 'sm:grid-cols-2'
                        : 'sm:grid-cols-2 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_180px]'
                "
            >
                <div class="min-w-0 space-y-4">
                    <BrandLogo inverse />
                    <p v-if="club?.name" class="font-semibold break-words">
                        {{ club.name }}
                    </p>
                    <div v-if="!compact" class="flex flex-wrap gap-5 text-sm">
                        <Link
                            :href="contact()"
                            class="inline-flex min-h-11 items-center hover:underline"
                            >Kontakt</Link
                        ><Link
                            :href="regulations()"
                            class="inline-flex min-h-11 items-center hover:underline"
                            >Regulamin</Link
                        >
                    </div>
                </div>
                <div v-if="!compact" class="space-y-3">
                    <h2 class="text-xs font-bold tracking-widest uppercase">
                        Godziny otwarcia
                    </h2>
                    <ul v-if="openingHours.length" class="space-y-1 text-sm">
                        <li v-for="day in openingHours" :key="day.weekday">
                            {{ day.label }}:
                            {{
                                day.closed
                                    ? 'Nieczynne'
                                    : day.opensAt && day.closesAt
                                      ? `${day.opensAt}–${day.closesAt}`
                                      : 'Brak informacji o godzinach'
                            }}
                        </li>
                    </ul>
                    <p v-else class="text-sm text-sidebar-foreground/80">
                        Godziny otwarcia zostaną wkrótce uzupełnione.
                    </p>
                </div>
                <div v-if="!compact || club" class="min-w-0 space-y-2 text-sm">
                    <h2
                        v-if="!compact"
                        class="text-xs font-bold tracking-widest uppercase"
                    >
                        Kontakt
                    </h2>
                    <dl
                        class="space-y-3"
                        :class="compact ? 'mx-auto max-w-sm text-left' : ''"
                    >
                        <div v-if="club?.address">
                            <dt
                                class="flex items-center gap-2 text-xs font-semibold text-sidebar-foreground/70"
                            >
                                <MapPin
                                    class="size-3.5"
                                    aria-hidden="true"
                                />Adres
                            </dt>
                            <dd class="mt-1 pl-5.5">
                                <address
                                    class="leading-relaxed break-words not-italic"
                                >
                                    {{ club.address }}<br />{{
                                        club.postalCode
                                    }}
                                    {{ club.city }}
                                </address>
                            </dd>
                        </div>
                        <div v-if="club?.phone">
                            <dt
                                class="flex items-center gap-2 text-xs font-semibold text-sidebar-foreground/70"
                            >
                                <Phone
                                    class="size-3.5"
                                    aria-hidden="true"
                                />Telefon
                            </dt>
                            <dd class="pl-5.5">
                                <a
                                    v-if="club.phoneHref"
                                    :href="club.phoneHref"
                                    class="inline-flex min-h-11 items-center break-all hover:underline"
                                    >{{ club.phone }}</a
                                >
                                <span
                                    v-else
                                    class="inline-flex min-h-11 items-center break-all"
                                    >{{ club.phone }}</span
                                >
                            </dd>
                        </div>
                        <div v-if="club?.email">
                            <dt
                                class="flex items-center gap-2 text-xs font-semibold text-sidebar-foreground/70"
                            >
                                <Mail
                                    class="size-3.5"
                                    aria-hidden="true"
                                />Adres e-mail
                            </dt>
                            <dd class="min-w-0 pl-5.5">
                                <a
                                    :href="`mailto:${club.email}`"
                                    class="inline-flex min-h-11 items-center break-all hover:underline"
                                    >{{ club.email }}</a
                                >
                            </dd>
                        </div>
                    </dl>
                    <p
                        v-if="!club?.email && !club?.phone && !club?.address"
                        class="text-sidebar-foreground/80"
                    >
                        Dane kontaktowe zostaną wkrótce uzupełnione.
                    </p>
                </div>
            </div>
            <section
                v-if="!compact"
                aria-labelledby="footer-cards-heading"
                class="order-3 min-w-0 space-y-3 lg:max-w-[280px]"
            >
                <h2
                    id="footer-cards-heading"
                    class="text-xs font-bold tracking-widest uppercase"
                >
                    Akceptujemy karty
                </h2>
                <ul class="grid grid-cols-2 gap-2">
                    <li
                        v-for="card in acceptedCards"
                        :key="card.name"
                        class="flex min-h-14 flex-col items-center justify-center gap-0.5 rounded-lg bg-white p-2"
                    >
                        <img
                            :src="card.src"
                            :alt="card.label ? '' : card.name"
                            :width="card.width"
                            :height="card.height"
                            loading="lazy"
                            decoding="async"
                            class="w-full object-contain"
                            :class="card.label ? 'h-7' : 'h-10'"
                        />
                        <span
                            v-if="card.label"
                            class="text-xs font-semibold text-slate-800"
                            >{{ card.label }}</span
                        >
                    </li>
                </ul>
            </section>
        </div>
    </footer>
</template>
