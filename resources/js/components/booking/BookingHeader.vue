<script lang="ts">
export const brandColors = { teal: '#0f766e', indigo: '#4338ca', berry: '#9d174d', forest: '#166534' } as const;
</script>

<script setup lang="ts">
import { useLocale } from '@/composables/useLocale';
import type { BookingIdentity, GalleryPhoto } from '@/types';
import { CalendarClock, Clock, MapPin, Phone } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps<{
    business: BookingIdentity & { name: string; description?: string | null; address?: string | null; phone: string };
    logo?: GalleryPhoto;
    cover?: GalleryPhoto;
    preview?: boolean;
}>();

const { t, num } = useLocale();
const accent = computed(() => brandColors[props.business.brand_color as keyof typeof brandColors] ?? brandColors.teal);
const now = ref(new Date());
let timer: ReturnType<typeof setInterval> | undefined;

onMounted(() => {
    timer = setInterval(() => {
        now.value = new Date();
    }, 30000);
});
onBeforeUnmount(() => clearInterval(timer));

// Use the booking timezone, even when the visitor is abroad.
const formatter = computed(
    () =>
        new Intl.DateTimeFormat('en-GB', {
            timeZone: props.business.timezone,
            weekday: 'short',
            hour: '2-digit',
            minute: '2-digit',
            hourCycle: 'h23',
        }),
);
const local = computed(() => {
    const fields = Object.fromEntries(formatter.value.formatToParts(now.value).map((part) => [part.type, part.value]));
    const day = ['Sat', 'Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri'].indexOf(fields.weekday);
    return { day, time: `${fields.hour}:${fields.minute}` };
});
const week = computed(() => Array.from({ length: 7 }, (_, day) => props.business.hours.filter((window) => window.weekday === day)));
const open = computed(() => week.value[local.value.day]?.some((shift) => shift.start <= local.value.time && local.value.time < shift.end));
</script>

<template>
    <div class="overflow-hidden rounded-2xl border bg-card shadow-sm" :data-brand="business.brand_color">
        <img v-if="cover" :src="cover.url" :alt="cover.caption || ''" class="h-36 w-full object-cover sm:h-52" />
        <div v-else class="h-2" :style="{ backgroundColor: accent }"></div>
        <div class="p-4 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="flex min-w-0 items-center gap-3">
                    <div class="grid size-16 shrink-0 place-items-center overflow-hidden rounded-xl border bg-white" :style="{ borderColor: accent }">
                        <img v-if="logo" :src="logo.url" alt="" class="size-full object-contain" />
                        <span v-else class="text-2xl font-bold" :style="{ color: accent }">{{ Array.from(business.name.trim())[0] }}</span>
                    </div>
                    <div class="min-w-0">
                        <component :is="preview ? 'h3' : 'h1'" class="text-xl font-bold wrap-anywhere sm:text-2xl">{{ business.name }}</component>
                        <slot />
                    </div>
                </div>
                <component
                    :is="preview ? 'span' : 'a'"
                    :href="preview ? undefined : '#booking'"
                    class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-lg px-6 font-semibold text-white sm:w-auto"
                    :style="{ backgroundColor: accent }"
                >
                    <CalendarClock class="size-5" aria-hidden="true" />
                    {{ t('landing.ctaBook') }}
                </component>
            </div>
            <p v-if="business.description" class="mt-4 max-w-2xl leading-7 wrap-anywhere text-muted-foreground">{{ business.description }}</p>
            <div class="mt-4 flex flex-wrap gap-x-6 gap-y-3 text-sm">
                <span v-if="business.phone" class="flex items-center gap-2">
                    <Phone class="size-4 shrink-0" aria-hidden="true" />
                    <bdi dir="ltr">{{ num(business.phone) }}</bdi>
                </span>
                <span v-if="business.address" class="flex min-w-0 items-center gap-2 wrap-anywhere">
                    <MapPin class="size-4 shrink-0" aria-hidden="true" />
                    {{ business.address }}
                </span>
            </div>
            <details v-if="business.hours.length" class="mt-4 border-t pt-3 text-sm">
                <summary class="cursor-pointer py-2 font-medium">
                    <Clock class="mx-1 inline size-4" aria-hidden="true" />
                    {{ t(open ? 'branding.open' : 'branding.closed') }} · {{ t('branding.hours') }}
                </summary>
                <p class="mb-2 text-xs text-muted-foreground">{{ t('branding.zone') }}: <bdi>{{ business.timezone }}</bdi></p>
                <dl class="max-w-md divide-y">
                    <div
                        v-for="(windows, day) in week"
                        :key="day"
                        class="flex justify-between gap-2 py-2"
                        :class="{ 'font-bold': day === local.day }"
                    >
                        <dt>{{ t(`calendar.weekdaysLong.${day}`) }}</dt>
                        <dd v-if="windows.length" class="flex flex-wrap justify-end gap-2 tabular-nums">
                            <bdi v-for="shift in windows" :key="shift.start" dir="ltr">{{ num(shift.start) }} – {{ num(shift.end) }}</bdi>
                        </dd>
                        <dd v-else>{{ t('branding.closedDay') }}</dd>
                    </div>
                </dl>
            </details>
        </div>
    </div>
</template>
