<script setup lang="ts">
import { LayoutGrid, UserRound } from '@lucide/vue';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { edit as profile } from '@/routes/profile';
import { index as orders } from '@/routes/orders';
import { index as memberships } from '@/routes/memberships';
import type { PanelLayoutProps } from '@/types';
withDefaults(defineProps<PanelLayoutProps>(), {
    navigation: () => [
        { title: 'Moje karnety', href: memberships(), icon: LayoutGrid },
        { title: 'Moje zamówienia', href: orders(), icon: LayoutGrid },
        { title: 'Profil', href: profile(), icon: UserRound },
    ],
});
</script>

<template>
    <PanelLayout
        title="Moje konto"
        :breadcrumbs="breadcrumbs"
        :navigation="navigation"
        ><slot
    /></PanelLayout>
</template>
