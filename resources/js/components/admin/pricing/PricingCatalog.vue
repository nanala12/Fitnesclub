<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { BadgePercent, Layers, Ticket } from '@lucide/vue';
import { computed } from 'vue';
import MembershipPlanController from '@/actions/App/Http/Controllers/Admin/MembershipPlanController';
import PriceListController from '@/actions/App/Http/Controllers/Admin/PriceListController';

const props = defineProps<{
    section: 'karnety' | 'uslugi' | 'kategorie';
    total: number;
}>();
const sections = {
    karnety: {
        label: 'Karnety',
        href: MembershipPlanController.index(),
        icon: Ticket,
    },
    uslugi: {
        label: 'Usługi',
        href: PriceListController.index({ query: { sekcja: 'uslugi' } }),
        icon: BadgePercent,
    },
    kategorie: {
        label: 'Kategorie',
        href: PriceListController.index(),
        icon: Layers,
    },
};
const current = computed(() => sections[props.section]);
</script>

<template>
    <Head :title="`Cennik klubu — ${current.label}`" />
    <div class="mx-auto max-w-[1440px] space-y-6">
        <h1 class="font-heading text-3xl sm:text-4xl">Cennik klubu</h1>
        <nav
            aria-label="Sekcje cennika"
            class="grid grid-cols-3 gap-1 rounded-xl border border-border bg-muted p-1 sm:w-fit"
        >
            <Link
                v-for="(item, key) in sections"
                :key="key"
                :href="item.href"
                :aria-current="section === key ? 'page' : undefined"
                class="flex min-h-11 items-center justify-center gap-2 rounded-lg px-2 text-sm font-semibold text-muted-foreground transition-colors hover:text-foreground focus-visible:outline-2 focus-visible:outline-ring aria-[current=page]:bg-card aria-[current=page]:text-foreground aria-[current=page]:shadow-sm sm:px-5"
            >
                <component
                    :is="item.icon"
                    aria-hidden="true"
                    class="hidden size-4 shrink-0 sm:block"
                />
                {{ item.label }}
            </Link>
        </nav>
        <section :aria-labelledby="`${section}-title`" class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 :id="`${section}-title`" class="font-heading text-2xl">
                        {{ current.label }}
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Pozycji: {{ total }}<slot name="summary" />
                    </p>
                </div>
                <slot name="action" />
            </div>
            <slot />
        </section>
    </div>
</template>
