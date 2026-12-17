<script setup lang="ts">
import { ArrowUpRight, Footprints, Mail, MapPin, Phone } from '@lucide/vue';
import PublicSeo from '@/components/public/PublicSeo.vue';
import PublicHeading from '@/components/public/PublicHeading.vue';
import ActionButton from '@/components/shared/ActionButton.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { contact } from '@/routes/public';
import type { ClubInfo, OpeningHour } from '@/types/public';
defineProps<{ club: ClubInfo | null; openingHours: OpeningHour[] }>();

// Location and Street View panorama from the club's original contact page.
const mapEmbedUrl =
    'https://www.google.com/maps/embed?pb=!1m14!1m8!1m3!1d9851.371943600589!2d17.7842434!3d51.8820786!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x0%3A0xdd862166fd585a8c!2sActive+Fit.+Nawrocka+M.!5e0!3m2!1sen!2spl!4v1539264698288';
const streetViewUrl =
    'https://www.google.com/maps/@51.8820671,17.7843416,3a,75y,346.91h,98.42t/data=!3m6!1e1!3m4!1sAF1QipPqWw_-Wp3zfZ6A90LITOYacHcDGB-wKPV78rYc!2e10!7i11000!8i5500?hl=pl&coh=205409&entry=ttu&g_ep=EgoyMDI0MDgyMS4wIKXMDSoASAFQAw%3D%3D';
const googleMapsUrl = 'https://maps.google.com/?q=51.8820786,17.7842434';
</script>
<template>
    <PublicSeo
        title="Kontakt"
        description="Dane kontaktowe, lokalizacja i godziny otwarcia ActiveFit."
        :canonical="contact.url()"
    /><PublicHeading
        eyebrow="Jesteśmy dla Ciebie"
        title="Skontaktuj się z nami."
        description="Sprawdź dane klubu i godziny otwarcia przed swoją wizytą."
    />
    <div class="grid gap-6 md:grid-cols-2">
        <section
            class="min-w-0 space-y-5 rounded-2xl border border-border bg-card p-6 sm:p-8"
        >
            <h2 class="text-2xl font-bold">Kontakt z klubem</h2>
            <template v-if="club"
                ><p v-if="club.name" class="font-semibold break-words">
                    {{ club.name }}
                </p>
                <dl class="space-y-5">
                    <div v-if="club.address">
                        <dt
                            class="flex items-center gap-2 text-sm font-semibold text-muted-foreground"
                        >
                            <MapPin
                                class="size-4 text-primary"
                                aria-hidden="true"
                            />Adres
                        </dt>
                        <dd class="mt-1.5 pl-6">
                            <address
                                class="leading-relaxed break-words not-italic"
                            >
                                {{ club.address }}<br />{{ club.postalCode }}
                                {{ club.city }}
                            </address>
                        </dd>
                    </div>
                    <div v-if="club.phone">
                        <dt
                            class="flex items-center gap-2 text-sm font-semibold text-muted-foreground"
                        >
                            <Phone
                                class="size-4 text-primary"
                                aria-hidden="true"
                            />Telefon
                        </dt>
                        <dd class="pl-6">
                            <a
                                v-if="club.phoneHref"
                                :href="club.phoneHref"
                                class="inline-flex min-h-11 items-center font-bold break-all text-primary"
                                >{{ club.phone }}</a
                            >
                            <span
                                v-else
                                class="inline-flex min-h-11 items-center break-all"
                                >{{ club.phone }}</span
                            >
                        </dd>
                    </div>
                    <div v-if="club.email">
                        <dt
                            class="flex items-center gap-2 text-sm font-semibold text-muted-foreground"
                        >
                            <Mail
                                class="size-4 text-primary"
                                aria-hidden="true"
                            />Adres e-mail
                        </dt>
                        <dd class="min-w-0 pl-6">
                            <a
                                :href="`mailto:${club.email}`"
                                class="inline-flex min-h-11 items-center font-bold break-all text-primary"
                                >{{ club.email }}</a
                            >
                        </dd>
                    </div>
                </dl>
                <a
                    v-if="club.mapUrl"
                    :href="club.mapUrl"
                    rel="noopener noreferrer"
                    class="inline-flex min-h-11 items-center font-bold text-primary"
                    >Otwórz mapę ↗</a
                ></template
            ><EmptyState
                v-if="!club || (!club.email && !club.phone && !club.address)"
                title="Dane kontaktowe wkrótce"
                description="Informacje kontaktowe nie zostały jeszcze uzupełnione."
            />
        </section>
        <section
            class="min-w-0 space-y-5 rounded-2xl border border-border bg-card p-6 sm:p-8"
        >
            <h2 class="text-2xl font-bold">Godziny otwarcia</h2>
            <dl v-if="openingHours.length" class="space-y-4">
                <div
                    v-for="day in openingHours"
                    :key="day.weekday"
                    class="flex flex-wrap justify-between gap-3 border-b border-border pb-3"
                >
                    <dt>{{ day.label }}</dt>
                    <dd class="font-semibold">
                        {{
                            day.closed
                                ? 'Nieczynne'
                                : day.opensAt && day.closesAt
                                  ? `${day.opensAt}–${day.closesAt}`
                                  : 'Brak informacji'
                        }}
                    </dd>
                </div>
            </dl>
            <EmptyState
                v-else
                title="Godziny będą dostępne wkrótce"
                description="Nie podano jeszcze godzin otwarcia klubu."
            />
        </section>
    </div>
    <section
        aria-labelledby="club-location-heading"
        class="mt-8 overflow-hidden rounded-2xl border border-border bg-card"
    >
        <div
            class="flex flex-col justify-between gap-5 p-6 sm:p-8 lg:flex-row lg:items-center"
        >
            <div class="min-w-0">
                <h2 id="club-location-heading" class="text-2xl font-bold">
                    Dojazd i wirtualny spacer
                </h2>
                <p
                    class="mt-2 max-w-xl text-sm leading-relaxed text-muted-foreground"
                >
                    Sprawdź dojazd lub rozejrzyj się po klubie przed pierwszą
                    wizytą.
                </p>
            </div>
            <div class="flex flex-wrap gap-3">
                <ActionButton as-child>
                    <a
                        :href="streetViewUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="h-auto text-left whitespace-normal"
                    >
                        <Footprints
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        Wirtualny spacer
                        <ArrowUpRight
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span class="sr-only"
                            >(otwiera się w nowej karcie)</span
                        >
                    </a>
                </ActionButton>
                <ActionButton as-child variant="outline">
                    <a
                        :href="googleMapsUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="h-auto text-left whitespace-normal"
                    >
                        Otwórz Google Maps
                        <ArrowUpRight
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span class="sr-only"
                            >(otwiera się w nowej karcie)</span
                        >
                    </a>
                </ActionButton>
            </div>
        </div>
        <iframe
            :src="mapEmbedUrl"
            title="Mapa Google — lokalizacja klubu ActiveFit, ul. Traugutta 30 w Pleszewie"
            width="100%"
            height="420"
            loading="lazy"
            referrerpolicy="strict-origin-when-cross-origin"
            allowfullscreen
            class="block h-[350px] w-full border-0 border-t border-border bg-secondary sm:h-[420px]"
        ></iframe>
    </section>
</template>
