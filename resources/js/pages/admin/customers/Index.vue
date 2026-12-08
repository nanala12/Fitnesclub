<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import CustomerController from '@/actions/App/Http/Controllers/Admin/CustomerController';
import CustomerOrders from '@/components/admin/CustomerOrders.vue';
import ActionButton from '@/components/shared/ActionButton.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import FormField from '@/components/shared/FormField.vue';
import Pagination from '@/components/shared/Pagination.vue';
import type {
    AdminCustomer,
    AdminCustomerOrder,
    CustomerPagination,
} from '@/types/customers';
const props = defineProps<{
    tab: 'accounts' | 'guests';
    search: string;
    customers: CustomerPagination<AdminCustomer> | null;
    guestOrders: CustomerPagination<AdminCustomerOrder> | null;
}>();
const form = useForm({ query: props.search, tab: props.tab });
function submitSearch() {
    form.post(CustomerController.search.url());
}
function clear() {
    form.query = '';
    submitSearch();
}
</script>

<template>
    <Head title="Klienci klubu" />
    <header class="mb-6">
        <h1 class="text-3xl font-bold">Klienci klubu</h1>
        <p class="mt-2 text-muted-foreground">
            Przeglądaj konta klientów oraz oddzielne zakupy osób bez konta.
        </p>
    </header>
    <nav aria-label="Lista klientów" class="mb-6 flex flex-wrap gap-3">
        <Link
            :href="CustomerController.index()"
            :aria-current="tab === 'accounts' ? 'page' : undefined"
            class="inline-flex min-h-11 items-center rounded-lg border border-border bg-card px-4 py-2 font-semibold aria-[current=page]:bg-primary aria-[current=page]:text-primary-foreground"
            >Konta klientów</Link
        >
        <Link
            :href="CustomerController.index({ query: { tab: 'guests' } })"
            :aria-current="tab === 'guests' ? 'page' : undefined"
            class="inline-flex min-h-11 items-center rounded-lg border border-border bg-card px-4 py-2 font-semibold aria-[current=page]:bg-primary aria-[current=page]:text-primary-foreground"
            >Zakupy osób bez konta</Link
        >
    </nav>
    <form class="mb-7 max-w-xl space-y-3" @submit.prevent="submitSearch">
        <FormField
            id="customer-query"
            v-model="form.query"
            label="Znajdź klienta"
            hint="Wpisz imię, nazwisko, e-mail lub telefon, np. 555 334 333."
            maxlength="200"
            :error="form.errors.query"
            :disabled="form.processing"
        />
        <div class="flex flex-wrap gap-3">
            <ActionButton type="submit" :loading="form.processing"
                >Szukaj</ActionButton
            ><ActionButton
                v-if="search"
                variant="outline"
                :disabled="form.processing"
                @click="clear"
                >Wyczyść wyszukiwanie</ActionButton
            >
        </div>
    </form>
    <template v-if="customers">
        <p class="mb-4 text-sm text-muted-foreground">
            Kont klientów: {{ customers.total }}
        </p>
        <section
            v-if="customers.data.length"
            aria-label="Konta klientów"
            class="overflow-hidden rounded-2xl border border-border bg-card"
        >
            <div
                aria-hidden="true"
                class="hidden grid-cols-[minmax(0,1.1fr)_minmax(0,1.2fr)_minmax(0,1fr)_4.5rem_6rem_12.5rem] items-center gap-5 border-b bg-secondary/60 px-6 py-4 text-xs font-semibold text-muted-foreground xl:grid"
            >
                <span>Klient</span>
                <span>Dane kontaktowe</span>
                <span>Status konta</span>
                <span class="text-center">Karnety</span>
                <span class="text-center">Zamówienia</span>
                <span class="text-right">Działania</span>
            </div>
            <ul class="divide-y">
                <li v-for="customer in customers.data" :key="customer.id">
                    <article
                        class="grid min-w-0 items-center gap-5 p-5 transition-colors hover:bg-secondary/20 sm:grid-cols-2 sm:px-6 xl:grid-cols-[minmax(0,1.1fr)_minmax(0,1.2fr)_minmax(0,1fr)_4.5rem_6rem_12.5rem]"
                    >
                        <div class="min-w-0">
                            <h2 class="text-base font-bold break-words">
                                {{ customer.name }}
                            </h2>
                        </div>
                        <dl class="min-w-0 space-y-2 text-sm">
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    E-mail
                                </dt>
                                <dd class="mt-0.5 break-all">
                                    {{ customer.email }}
                                </dd>
                            </div>
                            <div>
                                <dt class="text-xs text-muted-foreground">
                                    Telefon
                                </dt>
                                <dd class="mt-0.5 break-words">
                                    {{
                                        customer.phone?.replace(
                                            /^(\+48)(\d{3})(\d{3})(\d{3})$/,
                                            '$1 $2 $3 $4',
                                        ) || 'Nie podano'
                                    }}
                                </dd>
                            </div>
                        </dl>
                        <div class="space-y-2">
                            <p
                                class="inline-flex rounded-md border px-2.5 py-1 text-xs font-semibold"
                                :class="
                                    customer.suspended
                                        ? 'border-border bg-background text-foreground'
                                        : 'border-transparent bg-secondary text-secondary-foreground'
                                "
                            >
                                {{
                                    customer.suspended
                                        ? 'Konto zawieszone'
                                        : 'Konto aktywne'
                                }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{
                                    customer.verified
                                        ? 'E-mail potwierdzony'
                                        : 'E-mail niepotwierdzony'
                                }}
                            </p>
                        </div>
                        <dl
                            class="grid grid-cols-2 gap-5 rounded-lg bg-secondary/30 p-3 text-center xl:col-span-2 xl:grid-cols-[4.5rem_6rem] xl:bg-transparent xl:p-0"
                        >
                            <div>
                                <dt
                                    class="text-xs text-muted-foreground xl:sr-only"
                                >
                                    Karnety klienta
                                </dt>
                                <dd
                                    class="mt-1 text-lg font-semibold tabular-nums xl:mt-0"
                                >
                                    {{ customer.membershipsCount }}
                                </dd>
                            </div>
                            <div>
                                <dt
                                    class="text-xs text-muted-foreground xl:sr-only"
                                >
                                    Zamówienia jako kupujący
                                </dt>
                                <dd
                                    class="mt-1 text-lg font-semibold tabular-nums xl:mt-0"
                                >
                                    {{ customer.ordersCount }}
                                </dd>
                            </div>
                        </dl>
                        <div
                            class="flex flex-wrap gap-2 sm:col-span-2 xl:col-span-1 xl:flex-col"
                        >
                            <ActionButton as-child variant="outline"
                                ><Link :href="customer.showUrl"
                                    >Szczegóły i karnety</Link
                                ></ActionButton
                            >
                            <ActionButton as-child variant="ghost"
                                ><Link :href="customer.saleUrl"
                                    >Sprzedaj karnet</Link
                                ></ActionButton
                            >
                        </div>
                    </article>
                </li>
            </ul>
        </section>
        <EmptyState
            v-else
            :title="
                search
                    ? 'Nie znaleziono klientów'
                    : 'Nie ma jeszcze kont klientów'
            "
            :description="
                search
                    ? 'Zmień dane wyszukiwania lub wyczyść filtr.'
                    : 'Zarejestrowane konta klientów pojawią się tutaj. Zakupy osób bez konta są w osobnej zakładce.'
            "
        />
        <div class="mt-6"><Pagination :links="customers.links" /></div>
    </template>
    <template v-if="guestOrders">
        <p class="mb-4 text-sm text-muted-foreground">
            Zakupów: {{ guestOrders.total }}. Każdy zakup pokazujemy osobno.
            Powtarzające się dane nie łączą go z kontem klienta.
        </p>
        <CustomerOrders
            v-if="guestOrders.data.length"
            :orders="guestOrders.data"
        />
        <EmptyState
            v-else
            title="Nie znaleziono zakupów osób bez konta"
            description="Zmień wyszukiwanie lub sprawdź konta klientów."
        />
        <div class="mt-6"><Pagination :links="guestOrders.links" /></div>
    </template>
</template>
