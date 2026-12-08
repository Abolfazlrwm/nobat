import { readPreference, withViewTransition, writePreference } from '@/lib/preferences';
import { onMounted, ref } from 'vue';

type Appearance = 'light' | 'dark' | 'system';

export function updateTheme(value: Appearance) {
    if (value === 'system') {
        const systemTheme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
        document.documentElement.classList.toggle('dark', systemTheme === 'dark');
    } else {
        document.documentElement.classList.toggle('dark', value === 'dark');
    }
}

const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');

const handleSystemThemeChange = () => {
    const currentAppearance = localStorage.getItem('appearance') as Appearance | null;
    updateTheme(currentAppearance || 'system');
};

export function initializeTheme() {
    // Initialize from the saved preference or default to system. A preference
    // saved before cookies were used is copied to the cookie, so the server
    // renders it on the next visit without a light flash.
    const savedAppearance = readPreference('appearance') as Appearance | null;
    updateTheme(savedAppearance || 'system');

    if (savedAppearance && !document.cookie.includes('appearance=')) {
        writePreference('appearance', savedAppearance);
    }

    // Set up system theme change listener...
    mediaQuery.addEventListener('change', handleSystemThemeChange);
}

export function useAppearance() {
    const appearance = ref<Appearance>('system');

    onMounted(() => {
        initializeTheme();

        const savedAppearance = localStorage.getItem('appearance') as Appearance | null;

        if (savedAppearance) {
            appearance.value = savedAppearance;
        }
    });

    function updateAppearance(value: Appearance) {
        appearance.value = value;
        writePreference('appearance', value);
        withViewTransition(() => updateTheme(value));
    }

    return {
        appearance,
        updateAppearance,
    };
}
