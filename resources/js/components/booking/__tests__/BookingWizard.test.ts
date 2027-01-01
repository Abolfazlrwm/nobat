// @vitest-environment happy-dom
import BookingWizard from '@/components/booking/BookingWizard.vue';
import { router } from '@inertiajs/vue3';
import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

vi.mock('@inertiajs/vue3', () => ({
    router: { post: vi.fn() },
    usePage: () => ({ url: '/b/pars-clinic?tour=customer', props: { demo: false } }),
}));
vi.mock('@/composables/useLocale', () => ({
    useLocale: () => ({ t: (key: string) => key, num: String, price: String, dateTime: String }),
}));

const business = {
    id: 1,
    slug: 'example',
    phone: '',
    name: 'Test',
    staff: [],
    services: [
        { id: 1, name: 'First', duration_minutes: 20, price: 100 },
        { id: 2, name: 'Second', duration_minutes: 30, price: 200 },
    ],
};
const available = { date: '2030-07-05', slots: [{ starts_at: '2030-07-05T09:15:00', label: '09:15', ends_label: '09:35', staff_ids: [] }] };
const quote = { valid: true, code: 'JULY', final_amount: 80, discount_amount: 20 };
const request = vi.fn<typeof fetch>();

function mountWizard() {
    return mount(BookingWizard, {
        props: { business },
        global: { stubs: { DatePicker: { template: `<button id="day" @click="$emit('update:modelValue', '2030-07-05')">Day</button>` } } },
    });
}
let wrapper: ReturnType<typeof mountWizard>;

beforeEach(() => {
    vi.stubGlobal('fetch', request);
    vi.stubGlobal('route', (name: string) => `/${name}`);
    wrapper = mountWizard();
});

afterEach(() => {
    wrapper.unmount();
    request.mockReset();
    vi.clearAllMocks();
    vi.unstubAllGlobals();
});

function button(label: string) {
    const node = wrapper.findAll('button').find((candidate) => candidate.text().includes(label));
    if (!node) throw new Error(`Missing ${label}`);
    return node;
}

async function chooseService(name = 'First') {
    await button(name).trigger('click');
    await button('wizard.next').trigger('click');
    await button('wizard.next').trigger('click');
}

async function openDetails(name = 'First') {
    await chooseService(name);
    request.mockResolvedValueOnce(Response.json(available));
    await button('wizard.firstAvailable').trigger('click');
    await flushPromises();
    await button('wizard.next').trigger('click');
    await wrapper.get('#customer_name').setValue('Guest');
    await wrapper.get('#customer_phone').setValue('۰۹۱۲ ۰۰۰ ۰۰۰۰');
    await flushPromises();
}

async function startQuote() {
    await wrapper.get('#discount_code').setValue('JULY');
    await flushPromises();
    await button('wizard.discountApply').trigger('click');
    await flushPromises();
}

describe('mobile time selection', () => {
    it('revalidates the chosen time before restoring it and keeps the typed details', async () => {
        await openDetails();
        request.mockResolvedValueOnce(Response.json(available));
        await button('wizard.prev').trigger('click');
        await flushPromises();
        expect(button('09:15').attributes('aria-pressed')).toBe('true');
        await button('wizard.next').trigger('click');
        expect(wrapper.get<HTMLInputElement>('#customer_name').element.value).toBe('Guest');
    });

    it('never substitutes another time when the old slot disappears', async () => {
        await openDetails();
        const other = { ...available.slots[0], label: '10:00', starts_at: '2030-07-05T10:00:00' };
        request.mockResolvedValueOnce(Response.json({ ...available, slots: [other] }));
        await button('wizard.prev').trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('wizard.slotChanged');
        expect(button('wizard.next').attributes('disabled')).toBeDefined();
        await button('10:00').trigger('click');
        expect(wrapper.text()).not.toContain('wizard.slotChanged');
        expect(button('wizard.next').attributes('disabled')).toBeUndefined();
    });

    it('groups local times at noon and 18:00 without dropping any slots', async () => {
        const slots = ['11:45', '12:00', '17:45', '18:00'].map((label) => ({
            ...available.slots[0],
            label,
            starts_at: `${available.date}T${label}:00`,
        }));
        await chooseService();
        request.mockResolvedValueOnce(Response.json({ ...available, slots }));
        await wrapper.get('#day').trigger('click');
        await flushPromises();
        const group = (name: string) => {
            const buttons = wrapper.get(`[aria-label="wizard.${name}"]`).findAll('button');
            return buttons.map((el) => el.text());
        };
        expect(group('morning')).toEqual(['11:45']);
        expect(group('afternoon')).toEqual(['12:00', '17:45']);
        expect(group('evening')).toEqual(['18:00']);
    });
});

describe('booking details', () => {
    it('ignores the tour query outside demo mode', () => {
        expect(wrapper.find('#tour').exists()).toBe(false);
    });

    it('uses one canonical number for a quote and the booking, without rewriting the input', async () => {
        await openDetails();
        request.mockResolvedValueOnce(Response.json(quote));
        await startQuote();
        expect(String(request.mock.calls[1][0])).toContain('phone=09120000000');
        expect(wrapper.get<HTMLInputElement>('#customer_phone').element.value).toBe('۰۹۱۲ ۰۰۰ ۰۰۰۰');
        expect(wrapper.text()).toContain('wizard.discountApplied');
        await button('wizard.finalSubmit').trigger('click');
        expect(router.post).toHaveBeenCalledWith(
            '/bookings.store',
            expect.objectContaining({ customer_phone: '09120000000', discount_code: 'JULY' }),
            expect.anything(),
        );
    });

    it('ignores a late body after the code is edited and keeps the newer request in control', async () => {
        await openDetails();
        let finish!: (data: typeof quote) => void;
        const late = new Promise<typeof quote>((resolve) => {
            finish = resolve;
        });
        const response = Response.json(quote);
        vi.spyOn(response, 'json').mockReturnValue(late);
        request.mockResolvedValueOnce(response);
        await startQuote();
        expect(button('wizard.finalSubmit').attributes('disabled')).toBeDefined();
        await wrapper.get('#discount_code').setValue('NEXT');
        await flushPromises();
        request.mockResolvedValueOnce(Response.json({ ...quote, code: 'NEXT', final_amount: 75, discount_amount: 25 }));
        await button('wizard.discountApply').trigger('click');
        await flushPromises();
        finish(quote);
        await flushPromises();
        expect(wrapper.text()).toContain('75');
        await button('wizard.finalSubmit').trigger('click');
        expect(router.post).toHaveBeenCalledWith('/bookings.store', expect.objectContaining({ discount_code: 'NEXT' }), expect.anything());
    });

    it('preserves an equivalent phone, but asks for a new check for another customer', async () => {
        await openDetails();
        request.mockResolvedValueOnce(Response.json(quote));
        await startQuote();
        await wrapper.get('#customer_phone').setValue('+98 912 000 0000');
        await flushPromises();
        expect(wrapper.text()).toContain('wizard.discountApplied');
        await wrapper.get('#customer_phone').setValue('09120000001');
        await flushPromises();
        expect(wrapper.text()).not.toContain('wizard.discountApplied');
        expect(wrapper.text()).toContain('wizard.discountRecheck');
        expect(button('wizard.finalSubmit').attributes('disabled')).toBeDefined();
        await wrapper.get('#discount_code').setValue('');
        await flushPromises();
        expect(button('wizard.finalSubmit').attributes('disabled')).toBeUndefined();
    });

    it('does not carry a previous service price across the back buttons', async () => {
        await openDetails();
        request.mockResolvedValueOnce(Response.json(quote));
        await startQuote();
        request.mockResolvedValueOnce(Response.json(available));
        for (let i = 0; i < 3; i++) await button('wizard.prev').trigger('click');
        await flushPromises();
        await openDetails('Second');
        expect(wrapper.text()).toContain('200');
        expect(wrapper.text()).not.toContain('wizard.discountApplied');
    });

    it('lets a visitor retry after a network failure', async () => {
        await openDetails();
        request.mockResolvedValueOnce(new Response('', { status: 503 }));
        await startQuote();
        expect(wrapper.text()).toContain('wizard.discountNetworkError');
        request.mockResolvedValueOnce(Response.json(quote));
        await button('wizard.discountApply').trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('wizard.discountApplied');
        expect(wrapper.text()).not.toContain('wizard.discountNetworkError');
    });

    it('normalizes a waitlist phone and posts only once while pending', async () => {
        await chooseService();
        request.mockResolvedValueOnce(Response.json({ slots: [] }));
        await wrapper.get('#day').trigger('click');
        await flushPromises();
        await button('wizard.waitlistJoin').trigger('click');
        const inputs = wrapper.findAll('form input');
        await inputs[0].setValue('Guest');
        await inputs[1].setValue('٠٩١٢-٠٠٠-٠٠٠٠');
        await flushPromises();
        let finish!: (value: Response) => void;
        request.mockReturnValueOnce(
            new Promise<Response>((resolve) => {
                finish = resolve;
            }),
        );
        await wrapper.get('form').trigger('submit');
        await wrapper.get('form').trigger('submit');
        expect(request).toHaveBeenCalledTimes(2);
        const submission = JSON.parse(String(request.mock.calls[1][1]?.body));
        expect(submission.customer_phone).toBe('09120000000');
        finish(Response.json({ ok: true }));
        await flushPromises();
        expect(wrapper.text()).toContain('wizard.waitlistSuccess');
    });
});
