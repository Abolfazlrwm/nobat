<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import { jalaliMonthLength, parseLocal, toDateString, toGregorian, toJalaali } from '@/lib/persian';
import { cn } from '@/lib/utils';
import { ChevronLeft, ChevronRight } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';

const props = withDefaults(
    defineProps<{
        modelValue?: string | null;
        minDate?: string | null;
        maxDate?: string | null;
    }>(),
    {
        modelValue: null,
        minDate: null,
        maxDate: null,
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
}>();

const { t, isEn, num } = useLocale();

const today = new Date();
const todayJ = toJalaali(today);

const viewYear = ref(todayJ.jy);
const viewMonth = ref(todayJ.jm);
const cursorIso = ref<string | null>(null);

// When the selected value moves outside the visible month, follow it.
watch(
    () => props.modelValue,
    (value) => {
        if (!value) return;

        const { jy, jm } = toJalaali(parseLocal(value));
        viewYear.value = jy;
        viewMonth.value = jm;
        // A suggestion can change the date without going through a grid key.
        // Update the Tab stop without stealing focus from the shortcut.
        cursorIso.value = value;
    },
    { immediate: true },
);

const monthLength = computed(() => jalaliMonthLength(viewYear.value, viewMonth.value));

/** Index (0-6) of the weekday the month starts on, 0 = Saturday. */
const firstWeekdayIndex = computed(() => {
    const g = toGregorian(viewYear.value, viewMonth.value, 1);
    const jsDay = new Date(g.gy, g.gm - 1, g.gd).getDay();

    return (jsDay + 1) % 7;
});

const monthLabel = computed(() => `${t(`calendar.months.${viewMonth.value - 1}`)} ${num(viewYear.value)}`);

/** Start-of-month chevron: points "back" in each reading direction. */
const prevIcon = computed(() => (isEn.value ? ChevronLeft : ChevronRight));
const nextIcon = computed(() => (isEn.value ? ChevronRight : ChevronLeft));

interface DayCell {
    day: number;
    iso: string;
    /** 0 = Saturday … 6 = Friday, matching the weekdays catalog. */
    weekdayIndex: number;
    disabled: boolean;
    isToday: boolean;
    isSelected: boolean;
}

const days = computed<DayCell[]>(() => {
    const cells: DayCell[] = [];

    for (let i = 0; i < firstWeekdayIndex.value; i++) {
        cells.push({ day: 0, iso: '', weekdayIndex: 0, disabled: true, isToday: false, isSelected: false });
    }

    for (let day = 1; day <= monthLength.value; day++) {
        const g = toGregorian(viewYear.value, viewMonth.value, day);
        const iso = toDateString(new Date(g.gy, g.gm - 1, g.gd));
        const isToday = todayJ.jy === viewYear.value && todayJ.jm === viewMonth.value && todayJ.jd === day;

        cells.push({
            day,
            iso,
            weekdayIndex: (firstWeekdayIndex.value + day - 1) % 7,
            disabled: isOutOfSelectionRange(iso),
            isToday,
            isSelected: props.modelValue === iso,
        });
    }

    return cells;
});

const weekdayHeaders = computed(() => [0, 1, 2, 3, 4, 5, 6].map((i) => t(`calendar.weekdays.${i}`)));

/**
 * What a screen reader announces for a day: full weekday + Jalali date,
 * e.g. "پنجشنبه ۱۵ دی ۱۴۰۰" — a bare "15" would be meaningless.
 */
function cellAriaLabel(cell: DayCell): string {
    if (cell.day === 0) return '';

    return [t(`calendar.weekdaysLong.${cell.weekdayIndex}`), num(cell.day), t(`calendar.months.${viewMonth.value - 1}`), num(viewYear.value)].join(
        ' ',
    );
}

function isOutOfSelectionRange(iso: string): boolean {
    if (props.minDate && iso < props.minDate) return true;
    if (props.maxDate && iso > props.maxDate) return true;

    return false;
}

function go(delta: number): void {
    let month = viewMonth.value + delta;
    let year = viewYear.value;

    if (month > 12) {
        month = 1;
        year++;
    } else if (month < 1) {
        month = 12;
        year--;
    }

    viewMonth.value = month;
    viewYear.value = year;
}

function select(cell: DayCell): void {
    if (cell.disabled || cell.day === 0) return;

    emit('update:modelValue', cell.iso);
}

// ---- keyboard grid navigation -------------------------------------------
// Roving cursor over the day grid: arrows move by day/week (direction-aware
// for RTL), Home/End jump to the row edges, PageUp/PageDown flips months and
// Shift+PageUp/PageDown flips years. The cursor never lands on a disabled
// day — it stops at the min/max edge instead.
const gridRef = ref<HTMLElement | null>(null);

function isoOf(jy: number, jm: number, jd: number): string {
    const g = toGregorian(jy, jm, jd);

    return toDateString(new Date(g.gy, g.gm - 1, g.gd));
}

/** Cursor day for the current view: selection → today → first enabled. */
function defaultCursorIso(): string {
    if (props.modelValue && !isOutOfSelectionRange(props.modelValue)) return props.modelValue;

    const todayIso = isoOf(todayJ.jy, todayJ.jm, todayJ.jd);
    if (!isOutOfSelectionRange(todayIso)) return todayIso;

    for (let day = 1; day <= monthLength.value; day++) {
        const iso = isoOf(viewYear.value, viewMonth.value, day);
        if (!isOutOfSelectionRange(iso)) return iso;
    }

    return isoOf(viewYear.value, viewMonth.value, 1);
}

// Keep the cursor inside the viewed month (the view already follows the
// selection, so this also re-anchors the cursor onto it).
watch(
    [viewYear, viewMonth],
    () => {
        const inView = cursorIso.value ? toJalaali(parseLocal(cursorIso.value)) : null;
        if (!inView || inView.jy !== viewYear.value || inView.jm !== viewMonth.value) {
            cursorIso.value = defaultCursorIso();
        }
    },
    { immediate: true },
);

const cursorIndex = computed(() => days.value.findIndex((cell) => cell.iso === cursorIso.value));

/** Jalali-safe day arithmetic that rolls over month and year boundaries. */
function addJalaliDays(jy: number, jm: number, jd: number, delta: number): [number, number, number] {
    let day = jd + delta;
    let month = jm;
    let year = jy;

    while (day > jalaliMonthLength(year, month)) {
        day -= jalaliMonthLength(year, month);
        month++;
        if (month > 12) {
            month = 1;
            year++;
        }
    }

    while (day < 1) {
        month--;
        if (month < 1) {
            month = 12;
            year--;
        }
        day += jalaliMonthLength(year, month);
    }

    return [year, month, day];
}

function focusCursor(): void {
    void nextTick(() => {
        gridRef.value?.querySelector<HTMLElement>(`[data-iso="${cursorIso.value}"]`)?.focus();
    });
}

function onGridKeydown(event: KeyboardEvent): void {
    const { jy: cy, jm: cm, jd: cd } = toJalaali(parseLocal(cursorIso.value ?? defaultCursorIso()));
    let ty = cy;
    let tm = cm;
    let td = cd;
    // In an RTL grid the visual "next day" sits to the left.
    const rtlStep = isEn.value ? 1 : -1;
    const monthStart = firstWeekdayIndex.value;

    switch (event.key) {
        case 'ArrowRight':
            [ty, tm, td] = addJalaliDays(cy, cm, cd, rtlStep);
            break;
        case 'ArrowLeft':
            [ty, tm, td] = addJalaliDays(cy, cm, cd, -rtlStep);
            break;
        case 'ArrowUp':
            [ty, tm, td] = addJalaliDays(cy, cm, cd, -7);
            break;
        case 'ArrowDown':
            [ty, tm, td] = addJalaliDays(cy, cm, cd, 7);
            break;
        case 'Home': {
            const rowStart = Math.max(1, cd - ((monthStart + cd - 1) % 7));
            td = rowStart;
            break;
        }
        case 'End': {
            const rowStart = Math.max(1, cd - ((monthStart + cd - 1) % 7));
            td = Math.min(monthLength.value, rowStart + 6);
            break;
        }
        case 'PageUp':
        case 'PageDown': {
            const forward = event.key === 'PageDown';
            if (event.shiftKey) {
                ty = cy + (forward ? 1 : -1);
            } else {
                let month = cm + (forward ? 1 : -1);
                let year = cy;
                if (month > 12) {
                    month = 1;
                    year++;
                } else if (month < 1) {
                    month = 12;
                    year--;
                }
                tm = month;
                ty = year;
            }
            break;
        }
        default:
            return;
    }

    event.preventDefault();
    // Clamp onto short months (e.g. a 30th moving into a 29-day month).
    td = Math.min(td, jalaliMonthLength(ty, tm));

    const target = isoOf(ty, tm, td);
    if (isOutOfSelectionRange(target)) return; // stop at the min/max edge

    cursorIso.value = target;
    viewMonth.value = tm;
    viewYear.value = ty;
    focusCursor();
}
</script>

<template>
    <div :dir="isEn ? 'ltr' : 'rtl'" class="w-72 rounded-xl border bg-card p-3 text-card-foreground shadow-xs">
        <div class="mb-2 flex items-center justify-between">
            <Button variant="ghost" size="icon" type="button" :aria-label="t('calendar.prevMonth')" @click="go(-1)">
                <component :is="prevIcon" class="size-4" />
            </Button>
            <div class="text-sm font-medium">{{ monthLabel }}</div>
            <Button variant="ghost" size="icon" type="button" :aria-label="t('calendar.nextMonth')" @click="go(1)">
                <component :is="nextIcon" class="size-4" />
            </Button>
        </div>

        <div class="grid grid-cols-7 gap-1 text-center text-xs text-muted-foreground">
            <span v-for="(name, index) in weekdayHeaders" :key="index" class="py-1" :title="t('calendar.weekdaysLong.' + index)">{{ name }}</span>
        </div>

        <div ref="gridRef" class="grid grid-cols-7 gap-1" @keydown="onGridKeydown">
            <button
                v-for="(cell, index) in days"
                :key="index"
                type="button"
                :data-iso="cell.iso"
                :disabled="cell.disabled || cell.day === 0"
                :tabindex="cell.day !== 0 && index === cursorIndex ? 0 : -1"
                :aria-label="cellAriaLabel(cell)"
                :aria-pressed="cell.day ? cell.isSelected : undefined"
                :aria-current="cell.isToday ? 'date' : undefined"
                :class="
                    cn(
                        'flex h-9 items-center justify-center rounded-md text-sm transition-colors',
                        cell.day === 0 && 'invisible',
                        !cell.disabled && 'hover:bg-accent',
                        cell.isSelected && 'bg-primary font-medium text-primary-foreground hover:bg-primary',
                        cell.isToday && !cell.isSelected && 'font-semibold text-primary',
                        cell.disabled && 'cursor-not-allowed text-muted-foreground/40',
                    )
                "
                @click="select(cell)"
            >
                {{ cell.day ? num(cell.day) : '' }}
            </button>
        </div>
    </div>
</template>
