import { publicBookingUrl, savedColor, wrapStoryText } from '@/lib/businessStory';
import { describe, expect, it } from 'vitest';

const origin = 'https://example.test';
const width = (text: string) => Array.from(text).length;

describe('public story card', () => {
    it('uses only the current business public URL, without private parameters', () => {
        const link = `${origin}/b/clinic?business_id=123&tour=manager#preview`;
        expect(publicBookingUrl(link, origin, 'clinic')).toBe(`${origin}/b/clinic`);
        expect(publicBookingUrl('/b/clinic', origin, 'clinic')).toBe(`${origin}/b/clinic`);
    });

    it.each(['/b/salon', '/bookings/PRIVATE', '/business-profile', 'https://other.test/b/clinic'])('refuses %s as a destination', (link) => {
        expect(() => publicBookingUrl(link, origin, 'clinic')).toThrow();
    });

    it('accepts only supported brand colors', () => {
        expect(savedColor('indigo')).toBe('indigo');
        expect(savedColor('constructor')).toBe('teal');
        expect(savedColor()).toBe('teal');
    });

    it('keeps short words together and respects Persian half spaces', () => {
        expect(wrapStoryText('  رزرو   آنلاین  ', 12, width)).toEqual(['رزرو آنلاین']);
        expect(wrapStoryText('وقت‌های آزاد', 8, width)).toEqual(['وقت‌های', 'آزاد']);
        expect(wrapStoryText('   ', 8, width)).toEqual([]);
    });

    it('does not lose characters when wrapping a long name without spaces', () => {
        const name = 'نمونه'.repeat(24);
        const lines = wrapStoryText(name, 21, width);
        expect(lines.join('')).toBe(name);
        expect(lines.every((line) => width(line) <= 21)).toBe(true);
    });
});
