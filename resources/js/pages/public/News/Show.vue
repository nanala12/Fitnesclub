<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import PublicSeo from '@/components/public/PublicSeo.vue';
import RichTextContent from '@/components/cms/RichTextContent.vue';
import ContentImage from '@/components/shared/ContentImage.vue';
import { index } from '@/routes/public/news';
import { formatInstant } from '@/lib/datePresentation';
import type { NewsCard } from '@/types/public';
import type { SharedPageProps } from '@/types';
defineProps<{ post: NewsCard & { slug: string; bodyHtml: string } }>();
const page = usePage<SharedPageProps>();
const date = (value: string) =>
    formatInstant(value, undefined, page.props.businessTimezone);
</script>
<template>
    <PublicSeo
        :title="post.title"
        :description="post.excerpt"
        :canonical="post.href"
    />
    <article class="mx-auto max-w-3xl space-y-7">
        <Link
            :href="index()"
            class="inline-flex min-h-11 items-center text-sm font-bold text-primary"
            >← Wróć do kroniki klubu</Link
        ><time
            :datetime="post.publishedAt"
            class="block text-sm text-muted-foreground"
            >Wpis archiwalny · {{ date(post.publishedAt) }}</time
        >
        <h1
            class="text-4xl leading-tight font-extrabold tracking-tight sm:text-5xl"
        >
            {{ post.title }}
        </h1>
        <p
            v-if="post.excerpt"
            class="text-lg leading-relaxed text-muted-foreground"
        >
            {{ post.excerpt }}
        </p>
        <ContentImage
            v-if="post.image"
            :src="post.image.src"
            :alt="post.image.alt"
            aspect-ratio="16/10"
            loading="eager"
        />
        <RichTextContent :html="post.bodyHtml" />
    </article>
</template>
