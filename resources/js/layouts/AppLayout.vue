<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import CustomerLayout from '@/layouts/CustomerLayout.vue';
import StaffLayout from '@/layouts/StaffLayout.vue';
import type { PanelLayoutProps, SharedPageProps } from '@/types';
defineProps<PanelLayoutProps>();
const page = usePage<SharedPageProps>();
const panel = computed(() => {
    switch (page.props.auth.user?.role) {
        case 'admin':
            return AdminLayout;
        case 'employee':
            return StaffLayout;
        default:
            return CustomerLayout;
    }
});
</script>

<template>
    <component
        :is="panel"
        :breadcrumbs="breadcrumbs"
        :navigation="navigation"
        :navigation-groups="navigationGroups"
        ><slot
    /></component>
</template>
