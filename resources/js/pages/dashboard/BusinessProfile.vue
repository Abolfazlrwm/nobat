<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import ReceptionQr from '@/components/ReceptionQr.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import { BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { Check, Copy, ExternalLink, QrCode } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';

const props = defineProps<{
    business: {
        id: number;
        name: string;
        slug: string;
        phone: string;
        address: string | null;
        description: string | null;
        category_label: string;
        is_active: boolean;
        payment_required: boolean;
        payment_deadline_minutes: number;
    };
    readiness: { contact: boolean; service: boolean; team: boolean; hours: boolean; sample: string | null; opening: string | null };

}>();

const { t, num, dateTime } = useLocale();
const steps = computed(() => {
    const params = { business_id: props.business.id };
    return [
        { key: 'contact', done: props.readiness.contact, href: '#business-name' },
        { key: 'service', done: props.readiness.service, href: route('services.index', params) },
        { key: 'team', done: props.readiness.team, href: route('staff.index', params) },
        { key: 'hours', done: props.readiness.hours, href: route('working-hours.index', params) },
    ];
});
const completed = computed(() => steps.value.filter((step) => step.done).length);

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('panel.dashboard.title'), href: '/dashboard' },
    { title: t('panel.businessProfile.title'), href: '/business-profile' },
]);

/** The same limits as Business::detailRules() on the server. */
const NAME_MAX = 120;
const ADDRESS_MAX = 255;
const DESCRIPTION_MAX = 1000;

// A manager always edits their own business: the server ignores business_id
// unless a super admin opened another business's page.
const fields = () => ({
    business_id: props.business.id,
    name: props.business.name,
    phone: props.business.phone,
    address: props.business.address ?? '',
    description: props.business.description ?? '',
});

const form = useForm(fields());

function save(): void {
    form.patch(route('business-profile.update'), {
        preserveScroll: true,
        // The server stores the phone in its canonical form; show what was saved.
        onSuccess: () => {
            form.defaults(fields());
            form.reset();
        },
    });
}

const descriptionCount = computed(() => `${num(form.description.length)} / ${num(DESCRIPTION_MAX)}`);

const bookingUrl = computed(() => route('businesses.show', { business: props.business.slug }));
const qrOpen = ref(false);
const copied = ref(false);
let copiedTimer: ReturnType<typeof setTimeout> | undefined;

async function copyBookingUrl(): Promise<void> {
    try {
        await navigator.clipboard.writeText(bookingUrl.value);
    } catch {
        return;
    }

    copied.value = true;
    clearTimeout(copiedTimer);
    copiedTimer = setTimeout(() => (copied.value = false), 2000);
}

onBeforeUnmount(() => clearTimeout(copiedTimer));

const statusLabel = computed(() => (props.business.is_active ? t('panel.businessProfile.active') : t('panel.businessProfile.inactive')));

const paymentLabel = computed(() => {
    if (!props.business.payment_required) return t('panel.businessProfile.paymentOptional');

    return t('panel.businessProfile.paymentRequired', { minutes: num(props.business.payment_deadline_minutes) });
});
</script>

<template>
    <Head :title="t('panel.businessProfile.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex-1 space-y-6 p-4 md:p-6">
            <div>
                <h1 class="text-xl font-bold">{{ t('panel.businessProfile.title') }}</h1>
                <p class="text-sm text-muted-foreground">{{ t('panel.businessProfile.subtitle') }}</p>
            </div>

            <details :open="completed < steps.length || !readiness.opening" class="rounded-xl border bg-background p-4">
                <summary class="cursor-pointer font-semibold">
                    {{ t('checklist.progress', { done: num(completed), total: num(steps.length) }) }}
                </summary>
                <ol class="my-3 grid gap-2 sm:grid-cols-2">
                    <li v-for="step in steps" :key="step.key">
                        <a :href="step.href" class="flex min-h-12 items-center justify-between gap-3 rounded-lg border p-3 text-sm hover:bg-muted">
                            <span class="font-medium">{{ t(`checklist.${step.key}`) }}</span>
                            <span class="text-primary underline">{{ t(step.done ? 'checklist.done' : 'checklist.fix') }}</span>
                        </a>
                    </li>
                </ol>
                <p v-if="!business.is_active" class="text-sm">{{ t('panel.businessProfile.inactiveNote') }}</p>
                <p v-else-if="readiness.opening" class="text-sm">
                    {{ t('checklist.opening', { name: readiness.sample, time: dateTime(readiness.opening) }) }}
                </p>
                <p v-else class="text-sm">{{ t('checklist.empty') }}</p>
                <a v-if="business.is_active" :href="bookingUrl" target="_blank" rel="noopener" class="inline-block py-3 text-sm text-primary underline">
                    {{ t('checklist.inspect') }}
                </a>
            </details>

            <div class="grid items-start gap-6 lg:grid-cols-[2fr_1fr]">
                <form class="space-y-5 rounded-xl border bg-background p-4 md:p-6" @submit.prevent="save">
                    <div class="grid gap-2">
                        <Label for="business-name">{{ t('panel.businessProfile.name') }}</Label>
                        <Input id="business-name" v-model="form.name" required :maxlength="NAME_MAX" autocomplete="organization" />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="business-phone">{{ t('panel.businessProfile.phone') }}</Label>
                        <Input
                            id="business-phone"
                            v-model="form.phone"
                            type="tel"
                            inputmode="tel"
                            dir="ltr"
                            required
                            autocomplete="tel"
                            class="text-start rtl:text-end"
                            aria-describedby="business-phone-hint"
                        />
                        <p id="business-phone-hint" class="text-xs text-muted-foreground">{{ t('panel.businessProfile.phoneHint') }}</p>
                        <InputError :message="form.errors.phone" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="business-address">{{ t('panel.businessProfile.address') }}</Label>
                        <Input id="business-address" v-model="form.address" :maxlength="ADDRESS_MAX" autocomplete="street-address" />
                        <InputError :message="form.errors.address" />
                    </div>

                    <div class="grid gap-2">
                        <div class="flex items-center justify-between gap-3">
                            <Label for="business-description">{{ t('panel.businessProfile.description') }}</Label>
                            <span class="text-xs text-muted-foreground tabular-nums">{{ descriptionCount }}</span>
                        </div>
                        <Textarea id="business-description" v-model="form.description" rows="4" :maxlength="DESCRIPTION_MAX" />
                        <InputError :message="form.errors.description" />
                    </div>

                    <div class="flex items-center gap-3">
                        <Button type="submit" :disabled="form.processing || !form.isDirty">{{ t('panel.businessProfile.save') }}</Button>
                        <p role="status" class="text-sm text-muted-foreground">
                            {{ form.recentlySuccessful ? t('panel.businessProfile.saved') : '' }}
                        </p>
                    </div>
                </form>

                <aside class="space-y-5 rounded-xl border bg-background p-4 md:p-6">
                    <div>
                        <h2 class="text-sm font-semibold">{{ t('panel.businessProfile.bookingLink') }}</h2>
                        <p dir="ltr" class="mt-2 truncate rounded-md bg-muted px-3 py-2 text-start font-mono text-xs rtl:text-end">
                            {{ bookingUrl }}
                        </p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <Button type="button" size="sm" variant="outline" @click="copyBookingUrl">
                                <Check v-if="copied" class="size-4 text-emerald-600" />
                                <Copy v-else class="size-4" />
                                {{ copied ? t('panel.businessProfile.copied') : t('panel.businessProfile.copyLink') }}
                            </Button>
                            <Button type="button" size="sm" variant="outline" @click="qrOpen = true">
                                <QrCode class="size-4" />
                                {{ t('panel.qr.open') }}
                            </Button>
                            <Button v-if="business.is_active" size="sm" variant="outline" as-child>
                                <a :href="bookingUrl" target="_blank" rel="noopener">
                                    <ExternalLink class="size-4" />
                                    {{ t('panel.businessProfile.openPage') }}
                                </a>
                            </Button>
                        </div>
                        <p v-if="!business.is_active" class="mt-3 text-xs leading-6 text-muted-foreground">
                            {{ t('panel.businessProfile.inactiveNote') }}
                        </p>
                    </div>

                    <div class="border-t pt-5">
                        <h2 class="text-sm font-semibold">{{ t('panel.businessProfile.managedTitle') }}</h2>
                        <p class="mt-1 text-xs leading-6 text-muted-foreground">{{ t('panel.businessProfile.managedDesc') }}</p>
                        <dl class="mt-3 space-y-3 text-sm">
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-muted-foreground">{{ t('panel.businessProfile.status') }}</dt>
                                <dd>
                                    <Badge :variant="business.is_active ? 'secondary' : 'outline'">{{ statusLabel }}</Badge>
                                </dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-muted-foreground">{{ t('panel.businessProfile.category') }}</dt>
                                <dd>{{ business.category_label || t('panel.businessProfile.noCategory') }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-3">
                                <dt class="text-muted-foreground">{{ t('panel.businessProfile.payment') }}</dt>
                                <dd class="text-end">{{ paymentLabel }}</dd>
                            </div>
                        </dl>
                    </div>
                </aside>
            </div>
        </div>

        <ReceptionQr v-model:open="qrOpen" :business-name="business.name" :slug="business.slug" />
    </AppLayout>
</template>
