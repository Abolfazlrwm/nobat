import { createI18n } from 'vue-i18n';

import fa from './locales/fa.json';

export type AppLocale = 'fa' | 'en' | 'ar';

// Persian is the default and the fallback, so it ships in the main bundle.
// English and Arabic are separate chunks fetched only by visitors who use them.
const loaders: Record<Exclude<AppLocale, 'fa'>, () => Promise<{ default: typeof fa }>> = {
    en: () => import('./locales/en.json'),
    ar: () => import('./locales/ar.json'),
};

// The Blade shell renders lang/dir from the "nobat_locale" cookie, so the
// document element already carries the right locale on first paint.
export const initialLocale: AppLocale = ['fa', 'en', 'ar'].includes(document.documentElement.lang)
    ? (document.documentElement.lang as AppLocale)
    : 'fa';

export const i18n = createI18n({
    legacy: false,
    locale: 'fa',
    fallbackLocale: 'fa',
    messages: { fa } as Record<string, typeof fa>,
});

/** Make sure a locale's catalog is registered before switching to it. */
export async function loadLocaleMessages(locale: AppLocale): Promise<void> {
    if (locale === 'fa' || i18n.global.availableLocales.includes(locale)) {
        return;
    }

    const messages = await loaders[locale]();
    i18n.global.setLocaleMessage(locale, messages.default);
}

/** Load the visitor's catalog, then activate it (used once at boot). */
export async function activateInitialLocale(): Promise<void> {
    await loadLocaleMessages(initialLocale);
    i18n.global.locale.value = initialLocale;
}
