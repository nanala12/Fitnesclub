<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import HeroCarousel from '@/components/public/HeroCarousel.vue';
import OfferTiles from '@/components/public/OfferTiles.vue';
import NewsCards from '@/components/public/NewsCards.vue';
import PublicSeo from '@/components/public/PublicSeo.vue';
import PlanCards from '@/components/public/PlanCards.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';
import { pricing, contact, offer } from '@/routes/public';
import { index as newsIndex } from '@/routes/public/news';
import type { HeroSlide, OfferTile, NewsCard } from '@/types/public';
import type { PublicMembershipPlan } from '@/types/plans';
defineProps<{
    canRegister: boolean;
    slides: HeroSlide[];
    tiles: OfferTile[];
    news: NewsCard[];
    featuredPlans: PublicMembershipPlan[];
}>();
</script>
<template>
    <PublicSeo
        title="ActiveFit — ruch w Twoim rytmie"
        description="Poznaj ofertę ActiveFit, sprawdź aktualności, grafik i informacje o klubie."
        :canonical="home.url()"
    />
    <HeroCarousel :slides="slides" />
    <div class="space-y-14 pt-14 sm:space-y-20 sm:pt-20">
        <section
            id="oferta"
            aria-labelledby="offer-title"
            class="mx-auto max-w-[1170px] space-y-7 px-4 sm:px-5"
        >
            <div
                class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between lg:gap-8"
            >
                <div>
                    <p
                        class="mb-3 text-xs font-bold tracking-widest text-primary uppercase"
                    >
                        Odkryj ActiveFit
                    </p>
                    <h2
                        id="offer-title"
                        class="text-3xl font-extrabold tracking-tight sm:text-4xl"
                    >
                        Znajdź aktywność dla siebie.
                    </h2>
                </div>
                <p
                    class="max-w-sm text-base leading-relaxed text-muted-foreground"
                >
                    Sprawdź, jakie formy aktywności oferuje nasz klub.
                </p>
            </div>
            <OfferTiles :tiles="tiles" />
            <div v-if="tiles.length" class="flex justify-end pt-2">
                <Button as-child variant="outline">
                    <Link :href="offer()">Przejdź do oferty →</Link>
                </Button>
            </div>
        </section>
        <section
            aria-labelledby="pricing-title"
            class="bg-secondary py-6 sm:py-10"
        >
            <div class="mx-auto max-w-[1170px] px-4 sm:px-5">
                <div
                    class="mb-7 flex flex-wrap items-center justify-between gap-5"
                >
                    <div>
                        <p
                            class="mb-3 text-xs font-bold tracking-widest text-primary uppercase"
                        >
                            Karnety
                        </p>
                        <h2
                            id="pricing-title"
                            class="text-3xl font-extrabold tracking-tight"
                        >
                            Twój trening. Twój wybór.
                        </h2>
                    </div>
                    <Button as-child variant="outline"
                        ><Link :href="pricing()">Sprawdź cennik →</Link></Button
                    >
                </div>
                <PlanCards v-if="featuredPlans.length" :plans="featuredPlans" />
                <EmptyState
                    v-else
                    title="Cennik będzie dostępny wkrótce"
                    description="Aktualne plany pojawią się tutaj po udostępnieniu oferty."
                />
            </div>
        </section>
        <section aria-labelledby="news-title" class="space-y-7">
            <div
                class="mx-auto flex max-w-[1170px] flex-wrap items-center justify-between gap-4 px-4 sm:px-5"
            >
                <h2
                    id="news-title"
                    class="text-3xl font-extrabold tracking-tight"
                >
                    Co u nas słychać?
                </h2>
                <Link
                    :href="newsIndex()"
                    class="inline-flex min-h-11 items-center font-bold text-primary"
                    >Wszystkie aktualności →</Link
                >
            </div>
            <NewsCards :posts="news" full-width />
        </section>
        <section
            aria-labelledby="contact-title"
            class="border-y border-border bg-card py-7 sm:py-10"
        >
            <div
                class="mx-auto flex max-w-[1170px] flex-wrap items-center justify-between gap-6 px-4 sm:px-5"
            >
                <div>
                    <h2
                        id="contact-title"
                        class="text-3xl font-extrabold tracking-tight"
                    >
                        Masz pytania? Porozmawiajmy.
                    </h2>
                    <p class="mt-3 text-muted-foreground">
                        Sprawdź informacje o klubie i zaplanuj swoją wizytę.
                    </p>
                </div>
                <Button as-child
                    ><Link :href="contact()"
                        >Skontaktuj się z nami →</Link
                    ></Button
                >
            </div>
        </section>
    </div>
</template>
