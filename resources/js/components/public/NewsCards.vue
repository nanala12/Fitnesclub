<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import ContentImage from '@/components/shared/ContentImage.vue';
import EmptyState from '@/components/shared/EmptyState.vue';
import type { NewsCard } from '@/types/public';
import type { SharedPageProps } from '@/types';
defineProps<{ posts: NewsCard[]; fullWidth?: boolean }>();
const page = usePage<SharedPageProps>();
function date(value: string) {
    return new Intl.DateTimeFormat('pl-PL', {
        dateStyle: 'long',
        timeZone: page.props.businessTimezone,
    }).format(new Date(value));
}
</script>
<template>
    <div
        v-if="posts.length"
        class="grid gap-6"
        :class="
            fullWidth
                ? 'snap-x snap-mandatory auto-cols-[min(85vw,360px)] grid-flow-col overflow-x-auto px-4 pb-4 sm:px-5 xl:auto-cols-auto xl:grid-flow-row xl:grid-cols-6 xl:overflow-x-visible'
                : 'sm:grid-cols-2 lg:grid-cols-3'
        "
        :tabindex="fullWidth ? 0 : undefined"
        :role="fullWidth ? 'region' : undefined"
        :aria-label="
            fullWidth ? 'Najnowsze aktualności — przewijaj poziomo' : undefined
        "
    >
        <article
            v-for="post in posts"
            :key="post.id"
            class="relative flex min-w-0 snap-start flex-col overflow-hidden rounded-2xl border border-border bg-card"
        >
            <ContentImage
                :src="post.image?.src ?? null"
                :alt="post.image?.alt ?? ''"
                aspect-ratio="16/10"
                class="w-full min-w-0 shrink-0 rounded-none!"
            />
            <div
                class="flex min-w-0 flex-1 flex-col items-start gap-4"
                :class="fullWidth ? 'p-4' : 'p-6'"
            >
                <time
                    :datetime="post.publishedAt"
                    class="text-xs text-muted-foreground"
                    >{{ date(post.publishedAt) }}</time
                >
                <h2
                    class="font-bold break-words"
                    :class="fullWidth ? 'text-base' : 'text-xl'"
                >
                    <Link
                        :href="post.href"
                        class="focus-visible:outline-2 focus-visible:outline-ring"
                        >{{ post.title }}</Link
                    >
                </h2>
                <p
                    class="text-sm leading-relaxed break-words text-muted-foreground"
                >
                    {{ post.excerpt }}
                </p>
                <Link
                    :href="post.href"
                    class="mt-auto inline-flex min-h-11 items-center text-sm font-bold text-primary"
                    >Czytaj więcej
                    <span class="sr-only">: {{ post.title }}</span
                    ><span aria-hidden="true" class="ml-2">→</span></Link
                >
            </div>
        </article>
    </div>
    <EmptyState
        v-else
        title="Brak aktualności"
        description="Nowe informacje z życia klubu pojawią się tutaj po publikacji."
    />
</template>
