/**
 * Client-side persistence for appearance preferences. Values are written to
 * localStorage (instant reads in the SPA) and to a plain cookie, which the
 * server reads to render the right theme and mode on the very first paint.
 */
const ONE_YEAR = 60 * 60 * 24 * 365;

export function writePreference(key: string, value: string): void {
    localStorage.setItem(key, value);
    document.cookie = `${key}=${encodeURIComponent(value)}; path=/; max-age=${ONE_YEAR}; SameSite=Lax`;
}

export function readPreference(key: string): string | null {
    return localStorage.getItem(key);
}

export function prefersReducedMotion(): boolean {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

type ViewTransitionDocument = Document & { startViewTransition?: (update: () => void) => unknown };

/**
 * Apply a visual change through the View Transitions API (a short
 * cross-fade), falling back to an instant change when the browser lacks
 * support or the visitor asked for reduced motion.
 */
export function withViewTransition(update: () => void): void {
    const doc = document as ViewTransitionDocument;

    if (typeof doc.startViewTransition !== 'function' || prefersReducedMotion()) {
        update();

        return;
    }

    doc.startViewTransition(update);
}
