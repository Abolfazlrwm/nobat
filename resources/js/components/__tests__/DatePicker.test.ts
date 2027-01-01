// @vitest-environment happy-dom
import DatePicker from '@/components/DatePicker.vue';
import { parseLocal, toDateString, toGregorian, toJalaali } from '@/lib/persian';
import type { VueWrapper } from '@vue/test-utils';
import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

// The component pulls the locale from vue-i18n; stub it so the grid renders
// deterministically. Persian (RTL, Jalali) unless a test switches it.
const language = vi.hoisted(() => ({
    isFa: { value: true },
    isEn: { value: false },
    isAr: { value: false },
}));

vi.mock('@/composables/useLocale', () => ({
    useLocale: () => ({
        t: (key: string) => key,
        isFa: language.isFa,
        isEn: language.isEn,
        isAr: language.isAr,
        num: (value: string | number) => String(value),
    }),
}));

/** Gregorian ISO date for a Jalali (year, month, day) triple. */
function iso(jy: number, jm: number, jd: number): string {
    const g = toGregorian(jy, jm, jd);

    return toDateString(new Date(g.gy, g.gm - 1, g.gd));
}

const DAY = iso(1400, 10, 15); // Dey 1400 — a fixed 30-day month

// Keyboard tests need real focus, so every mount attaches to the document
// and is torn down again after the test.
let wrapper: VueWrapper<any> | null = null;
const mountPicker = (props: Record<string, unknown> = {}) => {
    wrapper = mount(DatePicker, { props: { modelValue: DAY, ...props }, attachTo: document.body });

    return wrapper;
};

afterEach(() => {
    wrapper?.unmount();
    wrapper = null;
});

const dayButtons = (wrapper: VueWrapper<any>) => wrapper.findAll('button[data-iso]').filter((b) => b.attributes('data-iso') !== '');

const tabStops = (wrapper: VueWrapper<any>) => wrapper.findAll('button[data-iso][tabindex="0"]').map((button) => button.attributes('data-iso'));

// data-iso attributes carry Gregorian ISO strings; assert in Jalali space.
const jalaaliOf = (isoDate: string) => toJalaali(parseLocal(isoDate));

const monthLabel = (wrapper: VueWrapper<any>) =>
    wrapper
        .findAll('div')
        .find((d) => /^calendar\.months\.\d+ \d+$/.test(d.text().trim()))
        ?.text() ?? '';

const focusedIso = () => (document.activeElement as HTMLElement | null)?.getAttribute('data-iso') ?? null;

async function press(wrapper: VueWrapper<any>, fromIso: string, key: string, options: Record<string, unknown> = {}) {
    const button = wrapper.find(`button[data-iso="${fromIso}"]`);
    (button.element as HTMLElement).focus();
    button.trigger('keydown', { key, ...options });
    await new Promise((resolve) => setTimeout(resolve, 0)); // let nextTick focus run
}

describe('DatePicker keyboard grid (Persian, Jalali)', () => {
    it('renders one button per day of the Jalali month with the selection marked', () => {
        const wrapper = mountPicker();

        expect(dayButtons(wrapper)).toHaveLength(30); // Dey always has 30 days
        const selected = dayButtons(wrapper).find((b) => b.classes().includes('bg-primary'));
        expect(selected?.attributes('data-iso')).toBe(DAY);
    });

    it('gives exactly one day in the Tab order (roving tabindex on the cursor)', () => {
        const wrapper = mountPicker();

        const tabbable = dayButtons(wrapper).filter((b) => b.attributes('tabindex') === '0');
        expect(tabbable).toHaveLength(1);
        expect(tabbable[0].attributes('data-iso')).toBe(DAY); // cursor anchors on the selection
    });

    it('keeps one visible Tab stop after paging with the month buttons', async () => {
        const wrapper = mountPicker();

        await wrapper.get('button[aria-label="calendar.nextMonth"]').trigger('click');
        expect(tabStops(wrapper)).toEqual([iso(1400, 11, 1)]);
        await wrapper.get('button[aria-label="calendar.prevMonth"]').trigger('click');
        expect(tabStops(wrapper)).toEqual([DAY]);
        expect(wrapper.emitted('update:modelValue')).toBeUndefined();
    });

    it('re-anchors the Tab stop as the selectable range changes, including an empty month', async () => {
        const wrapper = mountPicker();

        await wrapper.setProps({ minDate: iso(1400, 10, 20) });
        expect(tabStops(wrapper)).toEqual([iso(1400, 10, 20)]);
        await wrapper.setProps({ minDate: iso(1400, 11, 1) });
        expect(tabStops(wrapper)).toEqual([]);
        await wrapper.setProps({ minDate: null, maxDate: DAY });
        expect(tabStops(wrapper)).toEqual([DAY]);
    });

    it('does not put a disabled same-month suggestion into the Tab order', async () => {
        const wrapper = mountPicker({ minDate: DAY });
        await wrapper.setProps({ modelValue: iso(1400, 10, 1) });

        expect(wrapper.get('button[data-iso][tabindex="0"]').attributes('data-iso')).toBe(DAY);
    });

    it('moves the Tab stop to a suggested date in the same month without moving focus', async () => {
        const wrapper = mountPicker();
        const before = document.activeElement;
        const suggested = iso(1400, 10, 22);
        await wrapper.setProps({ modelValue: suggested });

        expect(wrapper.find('button[data-iso][tabindex="0"]').attributes('data-iso')).toBe(suggested);
        expect(document.activeElement).toBe(before);
    });

    it('moves the cursor with arrows — left is the next day in RTL', async () => {
        const wrapper = mountPicker();

        await press(wrapper, DAY, 'ArrowLeft');
        expect(focusedIso()).toBe(iso(1400, 10, 16));

        await press(wrapper, iso(1400, 10, 16), 'ArrowRight');
        expect(focusedIso()).toBe(iso(1400, 10, 15));

        await press(wrapper, DAY, 'ArrowDown');
        expect(focusedIso()).toBe(iso(1400, 10, 22));
    });

    it('rolls over month boundaries when the cursor leaves the grid edge', async () => {
        const edge = iso(1400, 10, 30);
        const wrapper = mountPicker({ modelValue: edge });

        await press(wrapper, edge, 'ArrowLeft');
        expect(focusedIso()).toBe(iso(1400, 11, 1));
        expect(monthLabel(wrapper)).toBe('calendar.months.10 1400');
    });

    it('jumps to the week row edges with Home and End', async () => {
        const wrapper = mountPicker();

        await press(wrapper, DAY, 'Home');
        const homeJ = jalaaliOf(focusedIso()!);
        expect(homeJ).toMatchObject({ jy: 1400, jm: 10 });
        expect(homeJ.jd).toBeLessThan(15); // the 15th is never a row start in this month

        await press(wrapper, focusedIso()!, 'End');
        const endJ = jalaaliOf(focusedIso()!);
        expect(endJ).toMatchObject({ jy: 1400, jm: 10 }); // rows never spill across months
        expect(endJ.jd).toBe(homeJ.jd + 6);
    });

    it('flips months with PageUp/PageDown and clamps onto short months', async () => {
        const bahman30 = iso(1400, 11, 30);
        const wrapper = mountPicker({ modelValue: bahman30 });

        await press(wrapper, bahman30, 'PageDown');
        // Esfand 1400 has 29 days — the cursor clamps to the 29th
        expect(focusedIso()).toBe(iso(1400, 12, 29));
        expect(monthLabel(wrapper)).toBe('calendar.months.11 1400');

        await press(wrapper, iso(1400, 12, 29), 'PageUp');
        // The day value is kept (standard picker behavior) — 29 of Esfand
        // becomes 29 of Bahman, not the clamped-away 30th.
        expect(focusedIso()).toBe(iso(1400, 11, 29));
        expect(monthLabel(wrapper)).toBe('calendar.months.10 1400');
    });

    it('never moves the cursor onto a day outside the min/max range', async () => {
        const max = iso(1400, 10, 20);
        const wrapper = mountPicker({ maxDate: max });

        for (let i = 0; i < 5; i++) {
            await press(wrapper, focusedIso() ?? DAY, 'ArrowLeft');
        }
        expect(focusedIso()).toBe(max); // cursor stops at the edge

        await press(wrapper, max, 'ArrowLeft'); // one more attempt — still blocked
        expect(focusedIso()).toBe(max);
    });

    it('emits the selected ISO date when a day is clicked', async () => {
        const wrapper = mountPicker();
        const target = iso(1400, 10, 21);

        await wrapper.find(`button[data-iso="${target}"]`).trigger('click');

        expect(wrapper.emitted('update:modelValue')?.[0]).toEqual([target]);
    });

    it('announces the full Jalali date on each day button (aria-label)', () => {
        const wrapper = mountPicker();

        // Same formula as the component: the weekday the month starts on,
        // then the day offset — no hardcoded weekday assumptions.
        const g = toGregorian(1400, 10, 1);
        const monthStart = (new Date(g.gy, g.gm - 1, g.gd).getDay() + 1) % 7;
        const expectedWeekday = (monthStart + 15 - 1) % 7;

        const selected = wrapper.find(`button[data-iso="${DAY}"]`);
        expect(selected.attributes('aria-label')).toBe(`calendar.weekdaysLong.${expectedWeekday} 15 calendar.months.9 1400`);
    });

    it('marks today with aria-current="date"', () => {
        const todayJ = toJalaali(new Date());
        const todayIso = iso(todayJ.jy, todayJ.jm, todayJ.jd);
        const wrapper = mountPicker({ modelValue: todayIso });

        const todayBtn = wrapper.find(`button[data-iso="${todayIso}"]`);
        expect(todayBtn.attributes('aria-current')).toBe('date');
        expect(todayBtn.attributes('aria-label')).not.toBe('');

        const other = dayButtons(wrapper).find((b) => b.attributes('data-iso') !== todayIso)!;
        expect(other.attributes('aria-current')).toBeUndefined();
    });

    it('exposes the full weekday name on the column headers (title)', () => {
        const wrapper = mountPicker();

        const titled = wrapper.findAll('span[title^="calendar.weekdaysLong."]');
        expect(titled).toHaveLength(7);
        expect(titled[5].attributes('title')).toBe('calendar.weekdaysLong.5'); // پنجشنبه
    });
});

describe('DatePicker in English and Arabic (Gregorian)', () => {
    beforeEach(() => {
        language.isFa.value = false;
        language.isEn.value = true;
    });

    afterEach(() => {
        language.isFa.value = true;
        language.isEn.value = false;
        language.isAr.value = false;
    });

    const gregorianLabel = (wrapper: VueWrapper<any>) =>
        wrapper
            .findAll('div')
            .find((d) => /^[^\d]+ \d{4}$/.test(d.text().trim()))
            ?.text() ?? '';

    it('lays out the Gregorian month of the selected date, the calendar its dates are written in', () => {
        const wrapper = mountPicker({ modelValue: '2027-01-02' });

        expect(dayButtons(wrapper)).toHaveLength(31);
        expect(gregorianLabel(wrapper)).toBe('January 2027');
        expect(wrapper.get('button[data-iso="2027-01-02"]').classes()).toContain('bg-primary');
    });

    it('still starts the week on Saturday, like the business hours', () => {
        // 1 January 2027 is a Friday: six empty cells precede it.
        const wrapper = mountPicker({ modelValue: '2027-01-02' });
        const cells = wrapper.findAll('button[data-iso]');

        expect(cells.slice(0, 6).every((cell) => cell.attributes('data-iso') === '')).toBe(true);
        expect(cells[6].attributes('data-iso')).toBe('2027-01-01');
    });

    it('announces the Gregorian date on each day', () => {
        const wrapper = mountPicker({ modelValue: '2027-01-02' });

        // 2 January 2027 is a Saturday, index 0.
        expect(wrapper.get('button[data-iso="2027-01-02"]').attributes('aria-label')).toBe('calendar.weekdaysLong.0 2 January 2027');
    });

    it('moves right to the next day and pages months, clamping onto February', async () => {
        const wrapper = mountPicker({ modelValue: '2027-01-30' });

        await press(wrapper, '2027-01-30', 'ArrowRight');
        expect(focusedIso()).toBe('2027-01-31');

        await press(wrapper, '2027-01-31', 'PageDown');
        expect(focusedIso()).toBe('2027-02-28');
        expect(gregorianLabel(wrapper)).toBe('February 2027');
    });

    it('rolls over the year with the arrows', async () => {
        const wrapper = mountPicker({ modelValue: '2026-12-31' });

        await press(wrapper, '2026-12-31', 'ArrowRight');
        expect(focusedIso()).toBe('2027-01-01');
        expect(gregorianLabel(wrapper)).toBe('January 2027');
    });

    it('names the months in Arabic for Arabic', () => {
        language.isEn.value = false;
        language.isAr.value = true;
        const wrapper = mountPicker({ modelValue: '2027-01-02' });

        expect(wrapper.text()).toContain('يناير 2027');
    });
});
