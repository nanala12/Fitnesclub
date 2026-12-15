<script setup lang="ts">
defineProps<{ title: string; price?: string }>();
</script>

<template>
    <article
        class="flex min-w-0 flex-col gap-3 rounded-2xl border border-border bg-card p-4 sm:p-5"
    >
        <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
            <h3 class="min-w-0 flex-1 text-lg font-semibold break-words">
                {{ title }}
            </h3>
            <p v-if="price" class="font-heading shrink-0 text-xl tabular-nums">
                {{ price }}
            </p>
        </div>
        <slot />
        <div class="mt-auto flex flex-wrap gap-2 border-t border-border pt-3">
            <slot name="actions" />
        </div>
    </article>
</template>
