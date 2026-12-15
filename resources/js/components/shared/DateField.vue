<script setup lang="ts">
import { CalendarDays } from '@lucide/vue';
import { computed, onMounted, ref, watchEffect } from 'vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatLocalDate, parseLocalDate } from '@/lib/datePresentation';

const props = defineProps<{
    id: string;
    label: string;
    withTime?: boolean;
    required?: boolean;
    disabled?: boolean;
    min?: string;
    max?: string;
    hint?: string;
    error?: string;
}>();
const value = defineModel<string>({ required: true });
const field = ref<InstanceType<typeof Input> | null>(null);
const picker = ref<HTMLInputElement | null>(null);
const canOpenPicker = ref(false);
const format = computed(() =>
    props.withTime ? 'DD.MM.RRRR GG:MM' : 'DD.MM.RRRR',
);
const parsed = computed(() => parseLocalDate(value.value, props.withTime));
const description = computed(() =>
    [`${props.id}-hint`, props.error && `${props.id}-error`]
        .filter(Boolean)
        .join(' '),
);

function inputElement(): HTMLInputElement | undefined {
    return field.value?.$el as HTMLInputElement | undefined;
}

onMounted(() => {
    canOpenPicker.value = typeof picker.value?.showPicker === 'function';
});

watchEffect(() => {
    let message = '';
    if (!value.value.trim()) {
        if (props.required) message = 'Wpisz datę.';
    } else if (!parsed.value) {
        message = `Wpisz poprawną datę w formacie ${format.value}.`;
    } else if (props.min && parsed.value < props.min) {
        message = `Podaj datę od ${formatLocalDate(props.min)}.`;
    } else if (props.max && parsed.value > props.max) {
        message = `Podaj datę do ${formatLocalDate(props.max)}.`;
    }

    inputElement()?.setCustomValidity(message);
});

function usePickedDate(event: Event) {
    value.value = formatLocalDate((event.target as HTMLInputElement).value);
}

defineExpose({
    reportValidity: () => inputElement()?.reportValidity() ?? false,
});
</script>

<template>
    <div class="grid min-w-0 gap-2">
        <Label :for="id">{{ label }}</Label>
        <div class="relative">
            <Input
                :id="id"
                ref="field"
                :model-value="value"
                :placeholder="format"
                :required="required"
                :disabled="disabled"
                :aria-invalid="error ? true : undefined"
                :aria-describedby="description"
                class="min-h-11 bg-card"
                :class="{ 'pr-12': canOpenPicker }"
                @update:model-value="value = String($event)"
            />
            <input
                ref="picker"
                :type="withTime ? 'datetime-local' : 'date'"
                :value="parsed"
                :min="min"
                :max="max"
                :disabled="disabled"
                aria-hidden="true"
                tabindex="-1"
                class="pointer-events-none absolute right-0 bottom-0 size-px opacity-0"
                @input="usePickedDate"
            />
            <button
                v-if="canOpenPicker"
                type="button"
                :disabled="disabled"
                :aria-label="`Otwórz kalendarz — ${label}`"
                class="absolute inset-y-0 right-0 grid w-11 place-items-center rounded-md text-muted-foreground focus-visible:outline-2 focus-visible:outline-ring enabled:hover:text-foreground disabled:opacity-50"
                @click="picker?.showPicker()"
            >
                <CalendarDays class="size-4" aria-hidden="true" />
            </button>
        </div>
        <p :id="`${id}-hint`" class="text-sm text-muted-foreground">
            Format {{ format }}.<template v-if="hint"> {{ hint }}</template>
        </p>
        <InputError :id="`${id}-error`" :message="error" />
    </div>
</template>
