<script setup lang="ts">
import {
    CalendarDays,
    ClipboardList,
    ContactRound,
    FileClock,
    FileText,
    History,
    Images,
    LayoutGrid,
    Mail,
    Newspaper,
    PanelsTopLeft,
    Settings,
    ShoppingBag,
    Tags,
    Ticket,
    UserRound,
    Users,
} from '@lucide/vue';
import ContactSettingsController from '@/actions/App/Http/Controllers/Admin/Cms/ContactSettingsController';
import ClassScheduleController from '@/actions/App/Http/Controllers/Admin/Cms/ClassScheduleController';
import RegulationController from '@/actions/App/Http/Controllers/Admin/Cms/RegulationController';
import GalleryController from '@/actions/App/Http/Controllers/Admin/Cms/GalleryController';
import NewsPostController from '@/actions/App/Http/Controllers/Admin/Cms/NewsPostController';
import HomepageContentController from '@/actions/App/Http/Controllers/Admin/Cms/HomepageContentController';
import MembershipPlanController from '@/actions/App/Http/Controllers/Admin/MembershipPlanController';
import PriceListController from '@/actions/App/Http/Controllers/Admin/PriceListController';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { dashboard as adminDashboard } from '@/routes/admin';
import { index as customers } from '@/routes/admin/customers';
import { index as employees } from '@/routes/admin/employees';
import { index as sales } from '@/routes/admin/sales';
import { index as audit } from '@/routes/admin/audit';
import { index as deliveries } from '@/routes/admin/deliveries';
import { edit } from '@/routes/profile';
import { index as reception } from '@/routes/staff/memberships';
import { index as orders } from '@/routes/orders';
import { index as memberships } from '@/routes/memberships';
import type { PanelLayoutProps } from '@/types';
withDefaults(defineProps<PanelLayoutProps>(), {
    navigation: () => [
        { title: 'Pulpit', href: adminDashboard(), icon: LayoutGrid },
    ],
    navigationGroups: () => [
        {
            title: 'Sprzedaż',
            icon: ShoppingBag,
            defaultOpen: true,
            items: [
                { title: 'Klienci klubu', href: customers(), icon: Users },
                {
                    title: 'Historia sprzedaży',
                    href: sales(),
                    icon: ClipboardList,
                },
                { title: 'Obsługa karnetów', href: reception(), icon: Ticket },
                {
                    title: 'Karnety i ceny',
                    href: MembershipPlanController.index(),
                    icon: Tags,
                },
                {
                    title: 'Cennik usług',
                    href: PriceListController.index(),
                    icon: LayoutGrid,
                },
            ],
        },
        {
            title: 'Strona klubu',
            icon: PanelsTopLeft,
            items: [
                {
                    title: 'Kafelki oferty',
                    href: HomepageContentController.index('kafelki'),
                    icon: PanelsTopLeft,
                },
                {
                    title: 'Karuzela',
                    href: HomepageContentController.index('karuzela'),
                    icon: Images,
                },
                {
                    title: 'Aktualności',
                    href: NewsPostController.index(),
                    icon: Newspaper,
                },
                {
                    title: 'Galeria',
                    href: GalleryController.index(),
                    icon: Images,
                },
                {
                    title: 'Grafik zajęć',
                    href: ClassScheduleController.index(),
                    icon: CalendarDays,
                },
                {
                    title: 'Regulamin',
                    href: RegulationController.index(),
                    icon: FileText,
                },
                {
                    title: 'Kontakt i godziny',
                    href: ContactSettingsController.index(),
                    icon: ContactRound,
                },
            ],
        },
        {
            title: 'Administracja',
            icon: Settings,
            items: [
                { title: 'Pracownicy', href: employees(), icon: Users },
                { title: 'Historia zmian', href: audit(), icon: History },
                { title: 'Wysyłki PDF', href: deliveries(), icon: Mail },
            ],
        },
        {
            title: 'Moje konto',
            icon: UserRound,
            items: [
                { title: 'Mój profil', href: edit(), icon: UserRound },
                { title: 'Moje karnety', href: memberships(), icon: Ticket },
                { title: 'Moje zamówienia', href: orders(), icon: FileClock },
            ],
        },
    ],
});
</script>
<template>
    <PanelLayout
        title="Panel administratora"
        :breadcrumbs="breadcrumbs"
        :navigation="navigation"
        :navigation-groups="navigationGroups"
        ><slot
    /></PanelLayout>
</template>
