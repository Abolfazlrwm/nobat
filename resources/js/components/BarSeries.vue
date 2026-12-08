<script setup lang="ts">
import { useLocale } from '@/composables/useLocale';
import { computed, onMounted, ref } from 'vue';

const props = withDefaults(
    defineProps<{
        points: { label: string; value: number }[];
        valueFormatter?: (value: number) => string;
        compact?: boolean;
    }>(),
    {
        valueFormatter: undefined,
        compact: false,
    },
);

const { num } = useLocale();

const max = computed(() => Math.max(1, ...props.points.map((p) => p.value)));

// Dense series (30/90 days) would print every axis label on top of each
// other; label roughly ten evenly spaced bars and keep the rest on hover.
const labelEvery = computed(() => (props.compact ? Math.max(1, Math.ceil(props.points.length / 10)) : 1));

function formatted(value: number): string {
    return props.valueFormatter ? props.valueFormatter(value) : num(value);
}

// Bars rise from the baseline on first paint; reduced motion skips it.
const grown = ref(false);
onMounted(() => requestAnimationFrame(() => (grown.value = true)));

function barHeight(value: number): string {
    return grown.value ? `${(value / max.value) * 100}%` : '0%';
}
</script>

<template>
    <ul class="flex h-44 gap-1">
        <li v-for="(point, index) in points" :key="index" class="group flex min-w-0 flex-1 flex-col items-center gap-1.5">
            <span class="sr-only">{{ point.label }}: {{ formatted(point.value) }}</span>
            <!-- a definite-height track, so the bar's percentage height resolves -->
            <div aria-hidden="true" class="flex w-full flex-1 flex-col items-center justify-end pt-5">
                <div
                    class="relative w-full max-w-9 rounded-t-md bg-primary/70 transition-[height,background-color] duration-700 ease-out group-hover:bg-primary motion-reduce:transition-none"
                    :style="{ height: barHeight(point.value), minHeight: point.value ? '4px' : '2px' }"
                >
                    <span
                        v-if="point.value"
                        class="pointer-events-none absolute bottom-full left-1/2 mb-1 -translate-x-1/2 text-[10px] whitespace-nowrap text-muted-foreground tabular-nums"
                        :class="compact ? 'rounded bg-popover px-1 opacity-0 shadow-sm transition-opacity group-hover:opacity-100' : ''"
                    >
                        {{ formatted(point.value) }}
                    </span>
                </div>
            </div>
            <span aria-hidden="true" class="text-[10px] whitespace-nowrap text-muted-foreground" :class="index % labelEvery === 0 ? '' : 'invisible'">
                {{ point.label }}
            </span>
        </li>
    </ul>
</template>
