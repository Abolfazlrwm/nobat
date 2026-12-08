import type { Directive } from 'vue';

/**
 * v-reveal: fades an element in the first time it scrolls into view.
 *
 *   <section v-reveal>…</section>
 *   <li v-for="(item, i) in items" v-reveal="i * 60">…</li>   (stagger, ms)
 *
 * Content is never hidden unless the browser can bring it back: without
 * IntersectionObserver, or when the visitor prefers reduced motion, the
 * directive does nothing. Elements already on screen at mount time are
 * left alone too, so the first paint never blinks.
 */
type RevealElement = HTMLElement & { __revealCleanup?: () => void };

let observer: IntersectionObserver | null = null;

function sharedObserver(): IntersectionObserver {
    observer ??= new IntersectionObserver(
        (entries, io) => {
            for (const entry of entries) {
                if (!entry.isIntersecting) continue;

                const el = entry.target as RevealElement;
                el.dataset.reveal = 'done';
                io.unobserve(el);
            }
        },
        { rootMargin: '0px 0px -8% 0px', threshold: 0.05 },
    );

    return observer;
}

function canAnimate(): boolean {
    return typeof IntersectionObserver !== 'undefined' && !window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

export const vReveal: Directive<RevealElement, number | undefined> = {
    mounted(el, binding) {
        if (!canAnimate()) return;

        // Already visible on first paint: nothing to reveal.
        const rect = el.getBoundingClientRect();
        if (rect.top < window.innerHeight && rect.bottom > 0) return;

        if (binding.value) el.style.setProperty('--reveal-delay', `${binding.value}ms`);
        // A data attribute rather than a class: Vue rewrites className when
        // a component re-renders, but leaves attributes it does not own.
        el.dataset.reveal = 'pending';

        const io = sharedObserver();
        io.observe(el);
        el.__revealCleanup = () => io.unobserve(el);
    },

    unmounted(el) {
        el.__revealCleanup?.();
    },
};
