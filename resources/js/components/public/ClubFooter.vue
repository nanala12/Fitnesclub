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
</script>
<template>
    <footer class="bg-sidebar px-4 py-8 text-sidebar-foreground">
        <div
            :class="[
                'mx-auto max-w-[1130px] gap-8',
                compact
                    ? 'text-center text-sm'
                    : 'grid sm:grid-cols-2 lg:grid-cols-3',
            ]"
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
                <ul v-if="openingHours.length" class="space-y-2 text-sm">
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
            <div :class="['min-w-0 space-y-2 text-sm', compact && 'mt-4']">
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
                            <MapPin class="size-3.5" aria-hidden="true" />Adres
                        </dt>
                        <dd class="mt-1 pl-5.5">
                            <address
                                class="leading-relaxed break-words not-italic"
                            >
                                {{ club.address }}<br />{{ club.postalCode }}
                                {{ club.city }}
                            </address>
                        </dd>
                    </div>
                    <div v-if="club?.phone">
                        <dt
                            class="flex items-center gap-2 text-xs font-semibold text-sidebar-foreground/70"
                        >
                            <Phone class="size-3.5" aria-hidden="true" />Telefon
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
                            <Mail class="size-3.5" aria-hidden="true" />Adres
                            e-mail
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
    </footer>
</template>
