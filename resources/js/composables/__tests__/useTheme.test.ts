// @vitest-environment happy-dom
import { beforeEach, describe, expect, it } from 'vitest';

import { DEFAULT_THEME, isTheme, migrateStoredTheme, useTheme } from '../useTheme';

function clearCookies(): void {
    for (const part of document.cookie.split(';')) {
        const name = part.split('=')[0]?.trim();
        if (name) document.cookie = `${name}=; max-age=0; path=/`;
    }
}

describe('useTheme', () => {
    beforeEach(() => {
        localStorage.clear();
        clearCookies();
        document.documentElement.dataset.theme = DEFAULT_THEME;
    });

    it('accepts only known themes', () => {
        expect(isTheme('anar')).toBe(true);
        expect(isTheme('neon')).toBe(false);
        expect(isTheme(undefined)).toBe(false);
    });

    it('applies a theme to the document, storage and the server cookie', () => {
        const { theme, setTheme } = useTheme();

        setTheme('lajvard');

        expect(document.documentElement.dataset.theme).toBe('lajvard');
        expect(theme.value).toBe('lajvard');
        expect(localStorage.getItem('nobat_theme')).toBe('lajvard');
        expect(document.cookie).toContain('nobat_theme=lajvard');
    });

    it('ignores unknown values instead of writing them', () => {
        const { setTheme } = useTheme();

        // @ts-expect-error runtime guard against untyped callers
        setTheme('neon');

        expect(document.documentElement.dataset.theme).toBe(DEFAULT_THEME);
        expect(localStorage.getItem('nobat_theme')).toBeNull();
    });

    it('moves a localStorage-only preference into the cookie', () => {
        localStorage.setItem('nobat_theme', 'zafaran');

        migrateStoredTheme();

        expect(document.cookie).toContain('nobat_theme=zafaran');
        expect(document.documentElement.dataset.theme).toBe('zafaran');
    });

    it('restores a saved colour when the server preference is present but empty', () => {
        document.cookie = 'nobat_theme=; path=/';
        localStorage.setItem('nobat_theme', 'zafaran');

        migrateStoredTheme();

        expect(document.cookie).toContain('nobat_theme=zafaran');
        expect(document.documentElement.dataset.theme).toBe('zafaran');
        expect(useTheme().theme.value).toBe('zafaran');
    });

    it('keeps the server colour when the older local value disagrees', () => {
        document.cookie = 'nobat_theme=anar; path=/';
        document.documentElement.dataset.theme = 'anar';
        localStorage.setItem('nobat_theme', 'lajvard');

        migrateStoredTheme();

        expect(document.cookie).toContain('nobat_theme=anar');
        expect(document.documentElement.dataset.theme).toBe('anar');
    });
});
