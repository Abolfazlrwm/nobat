import { SharedData } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export type ContactLinkAttrs = { href: string; target?: '_blank'; rel?: 'noopener' };

/**
 * Anchor attributes for the operator's NOBAT_CONTACT_URL, or null when none is set.
 * The server shares only https:, mailto: and tel: links (App\Support\ContactLink);
 * a web page opens in a new tab, an email or phone link hands off to its app.
 */
export function useContactLink() {
    const page = usePage<SharedData>();

    return computed<ContactLinkAttrs | null>(() => {
        const href = page.props.contactUrl;

        if (!href) return null;

        return /^https:/i.test(href) ? { href, target: '_blank', rel: 'noopener' } : { href };
    });
}
