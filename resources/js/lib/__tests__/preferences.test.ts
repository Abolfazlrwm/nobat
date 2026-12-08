// @vitest-environment happy-dom
import { readPreference, writePreference } from '@/lib/preferences';
import { beforeEach, describe, expect, it } from 'vitest';

function clearCookie(key: string): void {
    document.cookie = `${key}=; path=/; max-age=0`;
}

describe('appearance preferences', () => {
    beforeEach(() => {
        localStorage.clear();
        clearCookie('appearance');
    });

    it('writes to both the cookie and localStorage', () => {
        writePreference('appearance', 'dark');

        expect(localStorage.getItem('appearance')).toBe('dark');
        expect(document.cookie).toContain('appearance=dark');
    });

    it('prefers the cookie the server rendered with over a stale local copy', () => {
        localStorage.setItem('appearance', 'light');
        document.cookie = 'appearance=dark; path=/';

        expect(readPreference('appearance')).toBe('dark');
    });

    it('falls back to localStorage for preferences saved before cookies', () => {
        localStorage.setItem('appearance', 'system');

        expect(readPreference('appearance')).toBe('system');
    });

    it('returns null when nothing was saved', () => {
        expect(readPreference('appearance')).toBeNull();
    });
});
