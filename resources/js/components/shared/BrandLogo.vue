<script setup lang="ts">
withDefaults(defineProps<{ inverse?: boolean }>(), { inverse: false });
</script>

<template>
    <span
        class="inline-flex shrink-0 items-center"
        :class="inverse ? '' : 'rounded-md bg-sidebar px-2 py-1'"
    >
        <img
            src="/images/activefit-logo.png"
            alt="ActiveFit — Fitness Klub"
            width="185"
            height="90"
            class="block h-12 w-auto"
            decoding="async"
        />
    </span>
</template>
