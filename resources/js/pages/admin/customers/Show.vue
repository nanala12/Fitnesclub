<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import CustomerController from '@/actions/App/Http/Controllers/Admin/CustomerController';
import CustomerOrders from '@/components/admin/CustomerOrders.vue';
import ActionButton from '@/components/shared/ActionButton.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import Pagination from '@/components/shared/Pagination.vue';
import { orderDate } from '@/lib/orderPresentation';
import type {
    AdminCustomer,
    AdminCustomerOrder,
    CustomerPagination,
} from '@/types/customers';
defineProps<{
    customer: AdminCustomer;
    orders: CustomerPagination<AdminCustomerOrder>;
}>();
</script>

<template>
    <Head title="Klient klubu" />
    <div class="space-y-6">
        <Link
            :href="CustomerController.index()"
            class="inline-flex min-h-11 items-center text-sm text-muted-foreground hover:text-foreground"
            >← Klienci klubu</Link
        >
        <section
            class="overflow-hidden rounded-2xl border border-border bg-card"
            aria-labelledby="customer-heading"
        >
            <header
                class="flex flex-wrap items-start justify-between gap-5 p-5 sm:p-6"
            >
                <div class="min-w-0">
                    <p
                        class="mb-2 text-xs font-semibold tracking-widest text-muted-foreground uppercase"
                    >
                        Konto klienta
                    </p>
                    <h1
                        id="customer-heading"
                        class="text-3xl font-bold break-words"
                    >
                        {{ customer.name }}
                    </h1>
                    <div class="mt-3 flex flex-wrap items-center gap-3 text-xs">
                        <span
                            class="rounded-md bg-secondary px-2.5 py-1 font-semibold"
                            >{{
                                customer.suspended
                                    ? 'Konto zawieszone'
                                    : 'Konto aktywne'
                            }}</span
                        >
                        <span class="text-muted-foreground">{{
                            customer.verified
                                ? 'E-mail potwierdzony'
                                : 'E-mail niepotwierdzony'
                        }}</span>
                    </div>
                </div>
                <ActionButton as-child
                    ><Link :href="customer.saleUrl"
                        >Sprzedaj karnet</Link
                    ></ActionButton
                >
            </header>
            <div class="grid border-t xl:grid-cols-[minmax(0,1fr)_22rem]">
                <dl
                    class="grid min-w-0 gap-5 p-5 text-sm sm:grid-cols-2 sm:p-6 lg:grid-cols-3 xl:grid-cols-2"
                >
                    <div class="min-w-0">
                        <dt class="text-xs text-muted-foreground">E-mail</dt>
                        <dd class="mt-1 font-medium break-all">
                            {{ customer.email }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">Telefon</dt>
                        <dd class="mt-1 font-medium break-words">
                            {{
                                customer.phone?.replace(
                                    /^(\+48)(\d{3})(\d{3})(\d{3})$/,
                                    '$1 $2 $3 $4',
                                ) || 'Nie podano'
                            }}
                        </dd>
                    </div>
                    <div v-if="customer.createdAt">
                        <dt class="text-xs text-muted-foreground">
                            Data rejestracji
                        </dt>
                        <dd class="mt-1 font-medium">
                            {{ orderDate(customer.createdAt) }}
                        </dd>
                    </div>
                </dl>
                <dl
                    class="grid grid-cols-2 gap-5 border-t bg-secondary/30 p-5 sm:p-6 xl:border-t-0 xl:border-l"
                >
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Karnety klienta
                        </dt>
                        <dd class="mt-2 text-3xl font-bold tabular-nums">
                            {{ customer.membershipsCount }}
                        </dd>
                    </div>
                    <div>
                        <dt class="text-xs text-muted-foreground">
                            Zamówienia jako kupujący
                        </dt>
                        <dd class="mt-2 text-3xl font-bold tabular-nums">
                            {{ customer.ordersCount }}
                        </dd>
                    </div>
                </dl>
            </div>
        </section>
        <section aria-labelledby="history-heading" class="space-y-5">
            <header>
                <div class="flex flex-wrap items-center gap-3">
                    <h2
                        id="history-heading"
                        class="text-xl font-bold sm:text-2xl"
                    >
                        Karnety i historia zamówień
                    </h2>
                    <span
                        class="rounded-full bg-secondary px-3 py-1 text-sm font-semibold tabular-nums"
                        >{{ orders.total }}</span
                    >
                </div>
                <p
                    class="mt-2 max-w-3xl text-sm leading-relaxed text-muted-foreground"
                >
                    Zakupy, w których klient jest kupującym lub posiadaczem
                    karnetu. Zakupy gościnne o podobnych danych pozostają
                    oddzielne.
                </p>
            </header>
            <CustomerOrders v-if="orders.data.length" :orders="orders.data" />
            <EmptyState
                v-else
                title="Brak powiązanych zamówień"
                description="Nowe zakupy przypisane do tego konta pojawią się tutaj."
            />
            <Pagination :links="orders.links" />
        </section>
    </div>
</template>
