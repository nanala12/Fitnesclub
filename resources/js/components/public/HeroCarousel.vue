<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import ContentImage from '@/components/shared/ContentImage.vue';
import { offer } from '@/routes/public';
import type { HeroSlide } from '@/types/public';
const props = defineProps<{ slides: HeroSlide[] }>();
const index = ref(0);
const content = ref<HTMLElement | null>(null);
const active = computed(() => props.slides[index.value]);
watch(
    active,
    () => {
        if (content.value) content.value.scrollTop = 0;
    },
    { flush: 'post' },
);
watch(
    () => props.slides,
    () => {
        index.value = 0;
    },
);
function move(offset: number) {
    if (props.slides.length)
        index.value =
            (index.value + offset + props.slides.length) % props.slides.length;
}
</script>
<template>
    <section
        class="relative isolate h-[560px] overflow-hidden bg-sidebar text-sidebar-foreground sm:h-[540px]"
        role="region"
        aria-roledescription="karuzela"
        aria-label="Poznaj ActiveFit"
        @keydown.left.prevent="move(-1)"
        @keydown.right.prevent="move(1)"
    >
        <ContentImage
            v-if="active?.image"
            :src="active.image.src"
            :alt="active.image.alt"
            loading="eager"
            class="absolute! inset-0 -z-20 h-full w-full rounded-none!"
        />
        <div
            class="absolute inset-0 -z-10 bg-gradient-to-r from-[#403934] via-[#403934]/80 to-[#403934]/40"
            aria-hidden="true"
        />
        <div
            class="mx-auto flex h-full max-w-[1170px] flex-col px-4 py-8 sm:px-5 sm:py-10"
        >
            <div
                ref="content"
                tabindex="0"
                role="group"
                aria-label="Treść slajdu"
                class="slide-content min-h-0 flex-1 overflow-y-auto focus-visible:outline-2 focus-visible:-outline-offset-4 focus-visible:outline-white"
            >
                <div class="flex min-h-full flex-col justify-center pr-3 pb-6">
                    <p
                        class="mb-5 text-xs font-bold tracking-[0.18em] text-sidebar-foreground/80 uppercase"
                    >
                        ActiveFit
                    </p>
                    <h1
                        class="max-w-3xl text-4xl leading-[1.08] font-extrabold tracking-tight break-words sm:text-5xl lg:text-6xl"
                    >
                        {{
                            active?.title ||
                            'Miejsce, w którym dobrze się rusza.'
                        }}
                    </h1>
                    <p
                        class="mt-5 max-w-xl text-base leading-relaxed break-words text-sidebar-foreground/90 sm:text-lg"
                    >
                        {{
                            active?.description ||
                            'Poznaj ofertę klubu, sprawdź aktualności i zaplanuj swoją wizytę.'
                        }}
                    </p>
                </div>
            </div>
            <div
                class="flex shrink-0 flex-wrap items-center justify-between gap-x-6 gap-y-4 border-t border-sidebar-foreground/20 pt-5"
            >
                <Link
                    :href="offer()"
                    class="inline-flex min-h-12 w-full shrink-0 items-center justify-center gap-3 rounded-xl bg-card px-4 font-bold text-foreground transition-colors hover:bg-secondary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white sm:w-fit sm:gap-4 sm:px-6"
                >
                    Poznaj naszą ofertę <span aria-hidden="true">↗</span>
                </Link>
                <div
                    v-if="slides.length > 1"
                    class="flex max-h-24 min-w-0 flex-wrap items-center gap-1 overflow-y-auto sm:gap-2"
                >
                    <button
                        type="button"
                        @click="move(-1)"
                        aria-label="Poprzedni slajd"
                        class="flex size-11 items-center justify-center rounded-full border border-white/30 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                    >
                        <ChevronLeft class="size-5" /></button
                    ><button
                        v-for="(slide, position) in slides"
                        :key="slide.id"
                        type="button"
                        :aria-label="`Slajd ${position + 1}`"
                        :aria-current="index === position ? 'true' : undefined"
                        @click="index = position"
                        class="flex size-11 items-center justify-center rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                    >
                        <span
                            :class="[
                                'size-2.5 rounded-full',
                                index === position ? 'bg-white' : 'bg-white/40',
                            ]"
                        /></button
                    ><button
                        type="button"
                        @click="move(1)"
                        aria-label="Następny slajd"
                        class="flex size-11 items-center justify-center rounded-full border border-white/30 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                    >
                        <ChevronRight class="size-5" />
                    </button>
                    <p class="sr-only" role="status">
                        Slajd {{ index + 1 }} z {{ slides.length }}
                    </p>
                </div>
            </div>
        </div>
    </section>
</template>

<style scoped>
.slide-content {
    scrollbar-width: thin;
    scrollbar-color: color-mix(
            in srgb,
            var(--sidebar-foreground) 35%,
            transparent
        )
        transparent;
}
</style>
