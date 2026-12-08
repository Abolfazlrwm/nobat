<script setup lang="ts">
/**
 * A self-playing miniature of the real booking flow (service → day and
 * time → confirmation), shown on the landing page in place of a static
 * screenshot.
 *
 * Motion rules:
 * - it only plays while on screen and while the tab is visible;
 * - hovering pauses it, and a visible button pauses it for good
 *   (WCAG 2.2.2 — moving content must be pausable);
 * - with prefers-reduced-motion it renders one static, meaningful frame.
 *
 * The mock-up is decorative (aria-hidden); a screen-reader caption
 * describes what it shows.
 */
import AnimatedCheck from '@/components/AnimatedCheck.vue';
import { useLocale } from '@/composables/useLocale';
import { prefersReducedMotion } from '@/lib/preferences';
import { Pause, Play } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';

type Frame = { stage: 0 | 1 | 2; service: number | null; day: number | null; slot: number | null; hold: number };

const FRAMES: Frame[] = [
    { stage: 0, service: null, day: null, slot: null, hold: 1400 },
    { stage: 0, service: 1, day: null, slot: null, hold: 900 },
    { stage: 1, service: 1, day: null, slot: null, hold: 1100 },
    { stage: 1, service: 1, day: 2, slot: null, hold: 900 },
    { stage: 1, service: 1, day: 2, slot: 5, hold: 1100 },
    { stage: 2, service: 1, day: 2, slot: 5, hold: 3200 },
];
// The frame shown when motion is reduced: the slot picker, fully chosen.
const STATIC_FRAME = 4;

const SERVICE_MINUTES = [20, 30, 45];
const FIRST_DAY = 12;
const SLOTS = ['09:00', '09:30', '10:00', '10:30', '11:00', '11:30', '12:00', '12:30'];
const TAKEN_SLOTS = new Set([1, 4, 6]);
const TRACKING_CODE = 'NB-4K7Q';

const { t, num } = useLocale();

const root = ref<HTMLElement | null>(null);
const frameIndex = ref(0);
const reducedMotion = ref(false);
const pausedByUser = ref(false);
const hovered = ref(false);
const onScreen = ref(false);
const tabVisible = ref(true);

const frame = computed(() => FRAMES[frameIndex.value]);
const playing = computed(() => !reducedMotion.value && !pausedByUser.value && !hovered.value && onScreen.value && tabVisible.value);

const services = computed(() =>
    SERVICE_MINUTES.map((minutes, i) => ({
        name: t(`landing.flow.services.${i}`),
        meta: t('landing.flow.minutes', { n: num(minutes) }),
    })),
);
const days = computed(() => [0, 1, 2, 3, 4].map((i) => ({ label: t(`landing.flow.days.${i}`), date: num(FIRST_DAY + i) })));
const stepLabels = computed(() => [0, 1, 2].map((i) => t(`landing.flow.stepLabels.${i}`)));

const summary = computed(() => {
    const { service, day, slot } = FRAMES[FRAMES.length - 1];

    return t('landing.flow.confirmBody', {
        service: services.value[service ?? 0].name,
        day: `${days.value[day ?? 0].label} ${days.value[day ?? 0].date}`,
        time: num(SLOTS[slot ?? 0]),
    });
});

// Forward steps slide in the reading direction; the loop back to the
// start simply cross-fades.
const transitionName = ref('step-forward');
watch(
    () => frame.value.stage,
    (next, previous) => {
        transitionName.value = next < previous ? 'fade' : 'step-forward';
    },
);

let timer: ReturnType<typeof setTimeout> | undefined;

function schedule(): void {
    clearTimeout(timer);

    if (!playing.value) return;

    timer = setTimeout(() => {
        frameIndex.value = (frameIndex.value + 1) % FRAMES.length;
        schedule();
    }, frame.value.hold);
}

watch(playing, schedule);

let observer: IntersectionObserver | undefined;

function onVisibilityChange(): void {
    tabVisible.value = document.visibilityState === 'visible';
}

onMounted(() => {
    reducedMotion.value = prefersReducedMotion();

    if (reducedMotion.value) {
        frameIndex.value = STATIC_FRAME;

        return;
    }

    document.addEventListener('visibilitychange', onVisibilityChange);

    if (typeof IntersectionObserver === 'undefined') {
        onScreen.value = true;

        return;
    }

    observer = new IntersectionObserver(([entry]) => {
        onScreen.value = entry.isIntersecting;
    });
    if (root.value) observer.observe(root.value);
});

onBeforeUnmount(() => {
    clearTimeout(timer);
    observer?.disconnect();
    document.removeEventListener('visibilitychange', onVisibilityChange);
});
</script>

<template>
    <figure ref="root" class="relative mx-auto w-full max-w-md" @mouseenter="hovered = true" @mouseleave="hovered = false">
        <div
            aria-hidden="true"
            class="overflow-hidden rounded-2xl border bg-card text-card-foreground shadow-[0_1px_2px_rgb(0_0_0/0.04),0_12px_32px_-12px_rgb(0_0_0/0.18)]"
        >
            <!-- header: title and the three-step progress -->
            <div class="border-b px-5 pt-4 pb-3">
                <div class="flex items-baseline justify-between gap-3">
                    <p class="text-sm font-semibold">{{ t('landing.previewTitle') }}</p>
                    <p class="text-xs text-muted-foreground">{{ t('landing.flow.month') }}</p>
                </div>
                <ol class="mt-3 grid grid-cols-3 gap-2">
                    <li v-for="(label, i) in stepLabels" :key="label" class="space-y-1.5">
                        <div class="h-1 overflow-hidden rounded-full bg-muted">
                            <div
                                class="h-full rounded-full bg-primary transition-[width] duration-500 ease-out motion-reduce:transition-none"
                                :style="{ width: i <= frame.stage ? '100%' : '0%' }"
                            ></div>
                        </div>
                        <p class="text-[11px]" :class="i === frame.stage ? 'font-medium text-foreground' : 'text-muted-foreground'">
                            {{ num(i + 1) }}. {{ label }}
                        </p>
                    </li>
                </ol>
            </div>

            <div class="relative h-64 overflow-hidden px-5 py-4">
                <Transition :name="transitionName" mode="out-in">
                    <!-- 1. service -->
                    <ul v-if="frame.stage === 0" key="service" class="space-y-2">
                        <li
                            v-for="(service, i) in services"
                            :key="service.name"
                            class="flex items-center gap-3 rounded-xl border px-3.5 py-3 transition-colors duration-300"
                            :class="frame.service === i ? 'border-primary bg-primary/5' : 'border-border'"
                        >
                            <span
                                class="flex size-4 shrink-0 items-center justify-center rounded-full border transition-colors duration-300"
                                :class="frame.service === i ? 'border-primary' : 'border-muted-foreground/40'"
                            >
                                <span
                                    class="size-2 rounded-full bg-primary transition-transform duration-300"
                                    :class="frame.service === i ? 'scale-100' : 'scale-0'"
                                ></span>
                            </span>
                            <span class="flex-1 text-sm font-medium">{{ service.name }}</span>
                            <span class="text-xs text-muted-foreground">{{ service.meta }}</span>
                        </li>
                        <li class="px-1 pt-2 text-xs leading-6 text-muted-foreground">{{ t('landing.previewNote') }}</li>
                    </ul>

                    <!-- 2. day and time -->
                    <div v-else-if="frame.stage === 1" key="time">
                        <p class="text-xs text-muted-foreground">{{ t('landing.flow.pickDay') }}</p>
                        <div class="mt-2 grid grid-cols-5 gap-1.5">
                            <div
                                v-for="(day, i) in days"
                                :key="day.label"
                                class="rounded-lg border py-2 text-center transition-colors duration-300"
                                :class="frame.day === i ? 'border-primary bg-primary text-primary-foreground' : 'border-border'"
                            >
                                <p class="text-[10px] opacity-80">{{ day.label }}</p>
                                <p class="text-sm font-semibold tabular-nums">{{ day.date }}</p>
                            </div>
                        </div>

                        <p class="mt-4 text-xs text-muted-foreground">{{ t('landing.flow.pickTime') }}</p>
                        <div
                            class="mt-2 grid grid-cols-4 gap-1.5 transition-opacity duration-300"
                            :class="frame.day === null ? 'opacity-40' : 'opacity-100'"
                        >
                            <div
                                v-for="(slot, i) in SLOTS"
                                :key="slot"
                                class="rounded-md border py-1.5 text-center text-xs tabular-nums transition-all duration-300"
                                :class="[
                                    TAKEN_SLOTS.has(i) ? 'border-dashed text-muted-foreground/50 line-through' : '',
                                    frame.slot === i ? 'scale-105 border-primary bg-primary text-primary-foreground shadow-sm' : '',
                                ]"
                            >
                                {{ num(slot) }}
                            </div>
                        </div>
                    </div>

                    <!-- 3. confirmed -->
                    <div v-else key="done" class="flex h-full flex-col items-center justify-center text-center">
                        <AnimatedCheck :size="60" />
                        <p class="mt-4 font-semibold">{{ t('landing.flow.confirmTitle') }}</p>
                        <p class="mt-1 text-sm text-muted-foreground">{{ summary }}</p>
                        <p class="mt-4 text-[11px] text-muted-foreground">{{ t('landing.flow.trackingLabel') }}</p>
                        <p dir="ltr" class="mt-1 rounded-md border border-dashed px-3 py-1 font-mono text-sm tracking-widest">{{ TRACKING_CODE }}</p>
                    </div>
                </Transition>
            </div>
        </div>

        <figcaption class="sr-only">{{ t('landing.flow.caption') }}</figcaption>

        <button
            v-if="!reducedMotion"
            type="button"
            class="ms-auto mt-3 flex items-center gap-1.5 rounded-md px-2 py-1 text-xs text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            @click="pausedByUser = !pausedByUser"
        >
            <component :is="pausedByUser ? Play : Pause" class="size-3.5" />
            {{ pausedByUser ? t('landing.flow.play') : t('landing.flow.pause') }}
        </button>
    </figure>
</template>
