<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import NavigationLinks from '@/components/shared/NavigationLinks.vue';
import { useCurrentUrl } from '@/composables/useCurrentUrl';
import { toUrl } from '@/lib/utils';
import type { NavGroup, NavItem } from '@/types';

const props = defineProps<{ groups: NavGroup[] }>();
const emit = defineEmits<{ select: [] }>();
const { currentUrl } = useCurrentUrl();
function isActive(item: NavItem): boolean {
    return [item.href, ...(item.activeHrefs ?? [])].some((href) => {
        const path = new URL(toUrl(href), 'http://localhost').pathname;
        return (
            currentUrl.value === path || currentUrl.value.startsWith(`${path}/`)
        );
    });
}
const groups = computed(() =>
    props.groups.map((group) => ({
        ...group,
        active: group.items.some(isActive),
        items: group.items.map((item) => ({
            ...item,
            isActive: isActive(item),
        })),
    })),
);
const hasActiveGroup = computed(() =>
    groups.value.some((group) => group.active),
);
</script>

<template>
    <div class="space-y-2">
        <details
            v-for="group in groups"
            :key="group.title"
            :open="group.active || (!hasActiveGroup && group.defaultOpen)"
            class="group"
        >
            <summary
                class="flex min-h-11 cursor-pointer list-none items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold text-sidebar-foreground transition-colors hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white [&::-webkit-details-marker]:hidden"
            >
                <component
                    :is="group.icon"
                    v-if="group.icon"
                    class="size-5 shrink-0"
                    aria-hidden="true"
                />
                <span class="min-w-0 flex-1">{{ group.title }}</span>
                <ChevronDown
                    class="size-4 shrink-0 text-sidebar-foreground/65 transition-transform group-open:rotate-180 motion-reduce:transition-none"
                    aria-hidden="true"
                />
            </summary>
            <div class="mt-1 mb-2 ml-5 border-l border-white/15 pl-2">
                <NavigationLinks
                    :items="group.items"
                    inverse
                    @select="emit('select')"
                />
            </div>
        </details>
    </div>
</template>
