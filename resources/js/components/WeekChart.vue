<script setup lang="ts">
import { Card, CardContent } from '@/components/ui/card';
import { useLocale } from '@/composables/useLocale';
import { toDateString } from '@/lib/persian';
import { ChartPoint } from '@/types';
import { computed, onMounted, ref } from 'vue';

const props = defineProps<{
    points: ChartPoint[];
}>();

const { t, num, weekdayShort } = useLocale();

const max = computed(() => Math.max(1, ...props.points.map((p) => p.count)));
const today = toDateString(new Date());

// Bars rise from the baseline once on first paint (skipped under reduced
// motion by the transition utilities below).
const grown = ref(false);
onMounted(() => requestAnimationFrame(() => (grown.value = true)));

function barHeight(count: number): string {
    return grown.value ? `${(count / max.value) * 100}%` : '0%';
}
</script>

<template>
    <Card>
        <CardContent class="pt-6">
            <h3 class="mb-4 text-sm font-medium text-muted-foreground">{{ t('panel.weekChart.title') }}</h3>
            <ul class="flex h-44 gap-2">
                <li v-for="point in points" :key="point.date" class="flex min-w-0 flex-1 flex-col items-center gap-2">
                    <span class="sr-only">{{ weekdayShort(point.date) }}: {{ num(point.count) }}</span>
                    <!-- a definite-height track, so the bar's percentage height resolves -->
                    <div aria-hidden="true" class="flex w-full flex-1 flex-col items-center justify-end pt-5">
                        <div
                            class="relative w-full max-w-9 rounded-t-md transition-[height] duration-700 ease-out motion-reduce:transition-none"
                            :class="point.date === today ? 'bg-primary' : 'bg-primary/55'"
                            :style="{ height: barHeight(point.count), minHeight: point.count ? '6px' : '2px' }"
                        >
                            <span
                                v-if="point.count"
                                class="absolute inset-x-0 bottom-full mb-1 text-center text-xs text-muted-foreground tabular-nums"
                            >
                                {{ num(point.count) }}
                            </span>
                        </div>
                    </div>
                    <span
                        aria-hidden="true"
                        class="max-w-full truncate text-[11px]"
                        :class="point.date === today ? 'font-medium text-foreground' : 'text-muted-foreground'"
                    >
                        {{ weekdayShort(point.date) }}
                    </span>
                </li>
            </ul>
        </CardContent>
    </Card>
</template>
