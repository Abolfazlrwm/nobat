import { readPreferenceCookie, withViewTransition, writePreference } from '@/lib/preferences';
import { ref } from 'vue';

export const THEMES = ['firouzeh', 'zafaran', 'anar', 'lajvard', 'khonsa'] as const;

export type Theme = (typeof THEMES)[number];

export const DEFAULT_THEME: Theme = 'firouzeh';

const STORAGE_KEY = 'nobat_theme';

/** Swatch colours for the picker (light-mode primary of each theme). */
export const THEME_SWATCHES: Record<Theme, string> = {
    firouzeh: '#137673',
    zafaran: '#ad510b',
    anar: '#ae243b',
    lajvard: '#2948ae',
    khonsa: '#171717',
};

export function isTheme(value: unknown): value is Theme {
    return typeof value === 'string' && (THEMES as readonly string[]).includes(value);
}

function currentTheme(): Theme {
    const fromDom = document.documentElement.dataset.theme;

    return isTheme(fromDom) ? fromDom : DEFAULT_THEME;
}

const theme = ref<Theme>(typeof document === 'undefined' ? DEFAULT_THEME : currentTheme());

/**
 * Colour theme of the whole interface. The server renders data-theme from
 * the cookie, so this only has to keep the DOM, storage and cookie in sync.
 */
export function useTheme() {
    function setTheme(next: Theme): void {
        if (!isTheme(next)) {
            return;
        }

        writePreference(STORAGE_KEY, next);

        if (next === theme.value && document.documentElement.dataset.theme === next) {
            return;
        }

        withViewTransition(() => {
            document.documentElement.dataset.theme = next;
        });
        theme.value = next;
    }

    return { theme, setTheme, themes: THEMES };
}

/**
 * Carry a preference saved before cookies were used over to the cookie, so
 * the server can render it on the next visit.
 */
export function migrateStoredTheme(): void {
    // An empty preference is the same as a missing one. Do not match other
    // keys by substring or overwrite the colour already rendered by the server.
    if (readPreferenceCookie(STORAGE_KEY) !== null) return;

    const stored = localStorage.getItem(STORAGE_KEY);
    if (isTheme(stored)) {
        writePreference(STORAGE_KEY, stored);
        document.documentElement.dataset.theme = stored;
        theme.value = stored;
    }
}
