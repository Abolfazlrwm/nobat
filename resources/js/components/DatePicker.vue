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

const { t, isFa, isEn, isAr, num } = useLocale();

/**
 * The calendar the grid is laid out in: Jalali in Persian, Gregorian in
 * English and Arabic, the same calendars their dates are written in
 * (useLocale().dateShort). The value is a Gregorian ISO date either way,
 * and the week starts on Saturday in both, like the business hours.
 */
interface CalendarSystem {
    /** Year, month (1-12) and day of a local date. */
    parts(date: Date): { year: number; month: number; day: number };
    /** The local date of a year, month (1-12) and day. */
    date(year: number, month: number, day: number): Date;
    monthLength(year: number, month: number): number;
    monthName(month: number): string;
}

const ENGLISH_MONTH = new Intl.DateTimeFormat('en-GB', { month: 'long' });
const ARABIC_MONTH = new Intl.DateTimeFormat('ar-u-nu-latn', { month: 'long' });

const jalali: CalendarSystem = {
    parts: (date) => {
        const { jy, jm, jd } = toJalaali(date);

        return { year: jy, month: jm, day: jd };
    },
    date: (year, month, day) => {
        const { gy, gm, gd } = toGregorian(year, month, day);

        return new Date(gy, gm - 1, gd);
    },
    monthLength: jalaliMonthLength,
    monthName: (month) => t(`calendar.months.${month - 1}`),
};

const gregorian: CalendarSystem = {
    parts: (date) => ({ year: date.getFullYear(), month: date.getMonth() + 1, day: date.getDate() }),
    date: (year, month, day) => new Date(year, month - 1, day),
    monthLength: (year, month) => new Date(year, month, 0).getDate(),
    monthName: (month) => (isAr.value ? ARABIC_MONTH : ENGLISH_MONTH).format(new Date(2000, month - 1, 1)),
};

const calendar = computed<CalendarSystem>(() => (isFa.value ? jalali : gregorian));

const today = new Date();
const todayParts = computed(() => calendar.value.parts(today));

const viewYear = ref(todayParts.value.year);
const viewMonth = ref(todayParts.value.month);
const cursorIso = ref<string | null>(null);

function showMonthOf(date: Date): void {
    const { year, month } = calendar.value.parts(date);
    viewYear.value = year;
    viewMonth.value = month;
}

// When the selected value moves outside the visible month, follow it.
watch(
    () => props.modelValue,
    (value) => {
        if (!value) return;

        showMonthOf(parseLocal(value));
        // A suggestion can change the date without going through a grid key.
        // Update the Tab stop without stealing focus from the shortcut.
        cursorIso.value = value;
    },
    { immediate: true },
);

// Switching the language switches the calendar; keep the same days in view.
watch(calendar, () => showMonthOf(cursorIso.value ? parseLocal(cursorIso.value) : today));

const monthLength = computed(() => calendar.value.monthLength(viewYear.value, viewMonth.value));

/** Index (0-6) of the weekday the month starts on, 0 = Saturday. */
const firstWeekdayIndex = computed(() => (calendar.value.date(viewYear.value, viewMonth.value, 1).getDay() + 1) % 7);

const monthLabel = computed(() => `${calendar.value.monthName(viewMonth.value)} ${num(viewYear.value)}`);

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
        const iso = isoOf(viewYear.value, viewMonth.value, day);
        const isToday = todayParts.value.year === viewYear.value && todayParts.value.month === viewMonth.value && todayParts.value.day === day;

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
 * What a screen reader announces for a day: full weekday + date in the
 * grid's calendar, e.g. "پنجشنبه ۱۵ دی ۱۴۰۰" — a bare "15" would be meaningless.
 */
function cellAriaLabel(cell: DayCell): string {
    if (cell.day === 0) return '';

    return [t(`calendar.weekdaysLong.${cell.weekdayIndex}`), num(cell.day), calendar.value.monthName(viewMonth.value), num(viewYear.value)].join(' ');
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

function isoOf(year: number, month: number, day: number): string {
    return toDateString(calendar.value.date(year, month, day));
}

// A header click can leave both the selection and today outside this view.
// Keep a valid keyboard position, otherwise choose only among visible days.
watch(
    days,
    (cells) => {
        const enabled = cells.filter((cell) => !cell.disabled);
        if (enabled.some((cell) => cell.iso === cursorIso.value)) return;

        const anchor = enabled.find((cell) => cell.isSelected) ?? enabled.find((cell) => cell.isToday) ?? enabled[0];
        cursorIso.value = anchor?.iso ?? null;
    },
    { immediate: true },
);

const cursorIndex = computed(() => days.value.findIndex((cell) => cell.iso === cursorIso.value));

/** Day arithmetic in the grid's calendar that rolls over month and year boundaries. */
function addDays(startYear: number, startMonth: number, startDay: number, delta: number): [number, number, number] {
    const { monthLength: lengthOf } = calendar.value;
    let day = startDay + delta;
    let month = startMonth;
    let year = startYear;

    while (day > lengthOf(year, month)) {
        day -= lengthOf(year, month);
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
        day += lengthOf(year, month);
    }

    return [year, month, day];
}

function focusCursor(): void {
    void nextTick(() => {
        gridRef.value?.querySelector<HTMLElement>(`[data-iso="${cursorIso.value}"]`)?.focus();
    });
}

function onGridKeydown(event: KeyboardEvent): void {
    if (!cursorIso.value) return;

    const { year: cy, month: cm, day: cd } = calendar.value.parts(parseLocal(cursorIso.value));
    let ty = cy;
    let tm = cm;
    let td = cd;
    // In an RTL grid the visual "next day" sits to the left.
    const rtlStep = isEn.value ? 1 : -1;
    const monthStart = firstWeekdayIndex.value;

    switch (event.key) {
        case 'ArrowRight':
            [ty, tm, td] = addDays(cy, cm, cd, rtlStep);
            break;
        case 'ArrowLeft':
            [ty, tm, td] = addDays(cy, cm, cd, -rtlStep);
            break;
        case 'ArrowUp':
            [ty, tm, td] = addDays(cy, cm, cd, -7);
            break;
        case 'ArrowDown':
            [ty, tm, td] = addDays(cy, cm, cd, 7);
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
    td = Math.min(td, calendar.value.monthLength(ty, tm));

    const target = isoOf(ty, tm, td);
    if (isOutOfSelectionRange(target)) return; // stop at the min/max edge

    cursorIso.value = target;
    viewMonth.value = tm;
    viewYear.value = ty;
    focusCursor();
}
</script>

<template>
    <div :dir="isEn ? 'ltr' : 'rtl'" class="w-full rounded-xl border bg-card p-2 text-card-foreground shadow-xs">
        <div class="mb-2 flex items-center justify-between">
            <Button variant="ghost" size="icon" type="button" :aria-label="t('calendar.prevMonth')" @click="go(-1)">
                <component :is="prevIcon" class="size-4" />
            </Button>
            <div aria-live="polite" class="font-semibold">{{ monthLabel }}</div>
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
                        'flex h-10 items-center justify-center rounded-lg text-sm tabular-nums transition-colors focus-visible:ring-2 focus-visible:ring-ring',
                        cell.day === 0 && 'invisible',
                        !cell.disabled && 'hover:bg-accent',
                        cell.isSelected && 'bg-primary font-medium text-primary-foreground hover:bg-primary',
                        cell.isToday && !cell.isSelected && 'bg-primary/10 font-bold text-primary',
                        cell.disabled && 'cursor-not-allowed text-muted-foreground/60',
                    )
                "
                @click="select(cell)"
            >
                {{ cell.day ? num(cell.day) : '' }}
            </button>
        </div>
    </div>
</template>
