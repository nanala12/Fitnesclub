<script setup lang="ts">
import PublicHeading from '@/components/public/PublicHeading.vue';
import PublicSeo from '@/components/public/PublicSeo.vue';
import NewsCards from '@/components/public/NewsCards.vue';
import Pagination from '@/components/shared/Pagination.vue';
import { index } from '@/routes/public/news';
import type { NewsCard, PublicPagination } from '@/types/public';
defineProps<{ posts: PublicPagination<NewsCard> }>();
</script>
<template>
    <PublicSeo
        title="Kronika klubu"
        description="Wspomnienia i relacje z minionych wydarzeń w ActiveFit."
        :canonical="index.url()"
    /><PublicHeading
        eyebrow="Tak było w ActiveFit"
        title="Kronika klubu"
        description="Wróć z nami do wydarzeń, które zapisały się w historii naszego klubu."
    /><NewsCards :posts="posts.data" />
    <div class="mt-8"><Pagination :links="posts.links" /></div>
</template>
