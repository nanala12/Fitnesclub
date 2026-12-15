<script setup lang="ts">
import { Link, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp } from '@lucide/vue';
import { computed, ref } from 'vue';
import PriceListController from '@/actions/App/Http/Controllers/Admin/PriceListController';
import MembershipPlanController from '@/actions/App/Http/Controllers/Admin/MembershipPlanController';
import PricingCard from '@/components/admin/pricing/PricingCard.vue';
import PricingCatalog from '@/components/admin/pricing/PricingCatalog.vue';
import ActionButton from '@/components/shared/ActionButton.vue';
import ConfirmDialog from '@/components/shared/ConfirmDialog.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import FeedbackMessage from '@/components/shared/FeedbackMessage.vue';
import Pagination from '@/components/shared/Pagination.vue';
import { Button } from '@/components/ui/button';
import { priceCategorySummary } from '@/lib/priceCategorySummary';
import type { AdminPriceItem, PricePagination } from '@/types/pricing';

const props = defineProps<{
    section: 'kategorie' | 'uslugi';
    categories: PricePagination;
    services: PricePagination;
}>();
const listing = computed(() =>
    props.section === 'kategorie' ? props.categories : props.services,
);
const listingUrl = computed(() =>
    PriceListController.index({
        query:
            props.section === 'kategorie'
                ? { category_page: listing.value.current_page }
                : { sekcja: 'uslugi', page: listing.value.current_page },
    }),
);
const form = useForm({
    revision: 0,
    direction: '',
    item: '',
    is_published: false,
    page: 1,
    category_page: 1,
});
const toggled = ref<string | null>(null);
const selected = ref<{
    type: 'kategorie' | 'uslugi';
    item: AdminPriceItem;
} | null>(null);
const confirmOpen = ref(false);
const feedback = computed(() =>
    Object.values(form.errors).filter(Boolean).join(' '),
);
function remove() {
    if (!selected.value) return;
    form.revision = selected.value.item.revision;
    form.delete(
        PriceListController.destroy.url({
            type: selected.value.type,
            item: selected.value.item.id,
        }),
        {
            preserveScroll: true,
            onSuccess: () => {
                confirmOpen.value = false;
            },
        },
    );
}
function select(type: 'kategorie' | 'uslugi', item: AdminPriceItem) {
    selected.value = { type, item };
    form.clearErrors();
    confirmOpen.value = true;
}
function hasItems(item: AdminPriceItem): boolean {
    return (item.plansCount ?? 0) + (item.servicesCount ?? 0) > 0;
}
const moving = ref<number | null>(null);
function move(category: AdminPriceItem, direction: 'up' | 'down') {
    form.clearErrors();
    form.revision = category.revision;
    form.direction = direction;
    moving.value = category.id;
    form.patch(PriceListController.move.url(category.id), {
        preserveScroll: true,
        onFinish: () => {
            moving.value = null;
        },
    });
}
function visibility(type: 'kategorie' | 'uslugi', item: AdminPriceItem) {
    form.clearErrors();
    form.revision = item.revision;
    form.is_published = !item.is_published;
    form.page = props.services.current_page;
    form.category_page = props.categories.current_page;
    toggled.value = `${type}-${item.id}`;
    form.patch(PriceListController.visibility.url({ type, item: item.id }), {
        preserveScroll: true,
        onFinish: () => {
            toggled.value = null;
        },
    });
}
</script>
<template>
    <PricingCatalog :section="section" :total="listing.total">
        <template #action>
            <ActionButton as-child>
                <Link :href="PriceListController.create(section)">
                    {{
                        section === 'kategorie'
                            ? 'Dodaj kategorię'
                            : 'Dodaj usługę'
                    }}
                </Link>
            </ActionButton>
        </template>
        <FeedbackMessage v-if="feedback" variant="error" :title="feedback"
            ><Link :href="listingUrl" class="underline"
                >Wczytaj aktualne dane</Link
            ></FeedbackMessage
        >
        <template v-if="section === 'kategorie'">
            <EmptyState
                v-if="categories.total === 0"
                title="Nie ma jeszcze kategorii"
                description="Dodaj kategorię, aby przypisywać do niej karnety i usługi."
            />
            <div
                v-else
                class="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3"
                :aria-busy="form.processing"
            >
                <PricingCard
                    v-for="(category, index) in categories.data"
                    :key="category.id"
                    :title="category.name"
                >
                    <div class="flex flex-wrap gap-2 text-xs font-semibold">
                        <span class="rounded-full bg-muted px-3 py-1">{{
                            category.is_published
                                ? category.visibleItemsCount
                                    ? 'Widoczna'
                                    : 'Brak widocznych pozycji'
                                : 'Ukryta'
                        }}</span>
                    </div>
                    <p class="text-sm text-muted-foreground">
                        {{ priceCategorySummary(category) }}
                    </p>
                    <p
                        v-if="
                            category.is_published &&
                            category.visibleItemsCount === 0
                        "
                        class="text-sm text-muted-foreground"
                    >
                        Kategoria pojawi się na stronie, gdy będzie zawierała
                        widoczny karnet lub usługę.
                    </p>
                    <p
                        v-if="hasItems(category)"
                        class="text-sm text-muted-foreground"
                    >
                        Aby usunąć kategorię, przenieś lub usuń przypisane
                        pozycje. Ukryte karnety i usługi również należą do
                        kategorii.
                        <Link
                            v-if="category.plansCount"
                            :href="MembershipPlanController.index()"
                            class="underline"
                            >Przejdź do karnetów</Link
                        >
                        <Link
                            v-if="category.servicesCount"
                            :href="
                                PriceListController.index({
                                    query: { sekcja: 'uslugi' },
                                })
                            "
                            class="ml-2 underline"
                            >Przejdź do usług</Link
                        >
                    </p>
                    <template #actions>
                        <ActionButton
                            variant="outline"
                            :aria-label="`Przesuń wyżej: ${category.name}`"
                            :disabled="
                                form.processing ||
                                (categories.from === 1 && index === 0)
                            "
                            :loading="
                                moving === category.id &&
                                form.direction === 'up'
                            "
                            @click="move(category, 'up')"
                            ><ArrowUp aria-hidden="true" />Wyżej</ActionButton
                        >
                        <ActionButton
                            variant="outline"
                            :aria-label="`Przesuń niżej: ${category.name}`"
                            :disabled="
                                form.processing ||
                                (categories.from ?? 1) + index ===
                                    categories.total
                            "
                            :loading="
                                moving === category.id &&
                                form.direction === 'down'
                            "
                            @click="move(category, 'down')"
                            ><ArrowDown aria-hidden="true" />Niżej</ActionButton
                        >
                        <Button as-child variant="outline"
                            ><Link
                                :href="
                                    PriceListController.edit({
                                        type: 'kategorie',
                                        item: category.id,
                                    })
                                "
                                >Edytuj</Link
                            ></Button
                        ><ActionButton
                            variant="outline"
                            :disabled="form.processing"
                            :loading="
                                form.processing &&
                                toggled === `kategorie-${category.id}`
                            "
                            :aria-label="`${category.is_published ? 'Ukryj' : 'Pokaż w cenniku'} kategorię ${category.name}`"
                            @click="visibility('kategorie', category)"
                            >{{
                                category.is_published
                                    ? 'Ukryj'
                                    : 'Pokaż w cenniku'
                            }}</ActionButton
                        ><ActionButton
                            v-if="category.key !== 'gym'"
                            variant="outline"
                            :disabled="form.processing || hasItems(category)"
                            @click="select('kategorie', category)"
                            >Usuń</ActionButton
                        >
                    </template>
                </PricingCard>
            </div>
            <Pagination :links="categories.links" />
        </template>
        <template v-else>
            <EmptyState
                v-if="services.total === 0"
                title="Nie ma jeszcze usług"
                description="Wybierz kategorię i dodaj nazwy oraz rzeczywiste ceny usług klubu. Ceny karnetów są pobierane z planów i nie trzeba ich wpisywać ponownie."
            />
            <div
                v-else
                class="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3"
                :aria-busy="form.processing"
            >
                <PricingCard
                    v-for="service in services.data"
                    :key="service.id"
                    :title="service.name"
                    :price="service.priceLabel"
                >
                    <div class="flex flex-wrap gap-2 text-xs font-semibold">
                        <span class="rounded-full bg-muted px-3 py-1">{{
                            service.is_published
                                ? service.categoryPublished
                                    ? 'Widoczna'
                                    : 'Ukryta przez kategorię'
                                : 'Ukryta'
                        }}</span>
                    </div>
                    <p class="text-sm text-muted-foreground">
                        <span v-if="service.categoryLabel"
                            >{{ service.categoryLabel }} ·
                        </span>
                        Kolejność: {{ service.sort_order }}
                    </p>
                    <p
                        v-if="
                            service.is_published && !service.categoryPublished
                        "
                        class="text-sm text-muted-foreground"
                    >
                        Pokaż także kategorię, aby usługa była widoczna w
                        cenniku.
                    </p>
                    <template #actions>
                        <Button as-child variant="outline"
                            ><Link
                                :href="
                                    PriceListController.edit({
                                        type: 'uslugi',
                                        item: service.id,
                                    })
                                "
                                >Edytuj</Link
                            ></Button
                        ><ActionButton
                            variant="outline"
                            :disabled="form.processing"
                            :loading="
                                form.processing &&
                                toggled === `uslugi-${service.id}`
                            "
                            :aria-label="`${service.is_published ? 'Ukryj' : 'Pokaż w cenniku'} usługę ${service.name}`"
                            @click="visibility('uslugi', service)"
                            >{{
                                service.is_published
                                    ? 'Ukryj'
                                    : 'Pokaż w cenniku'
                            }}</ActionButton
                        ><ActionButton
                            variant="outline"
                            :disabled="form.processing"
                            @click="select('uslugi', service)"
                            >Usuń</ActionButton
                        >
                    </template>
                </PricingCard>
            </div>
            <Pagination :links="services.links" />
        </template>
        <ConfirmDialog
            v-model:open="confirmOpen"
            title="Usunąć pozycję cennika?"
            :description="`Pozycja „${selected?.item.name ?? ''}” zostanie usunięta. Kategoria musi być pusta; możesz też ją ukryć.`"
            confirm-label="Usuń pozycję"
            destructive
            :processing="form.processing"
            :error="feedback"
            @confirm="remove"
        />
    </PricingCatalog>
</template>
