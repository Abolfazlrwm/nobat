<script setup lang="ts">
import InputError from '@/components/InputError.vue';
import ReceptionQr from '@/components/ReceptionQr.vue';
import BookingHeader, { brandColors } from '@/components/booking/BookingHeader.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import type { BookingIdentity, BreadcrumbItem, GalleryPhoto } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { Check, Copy, ExternalLink, QrCode } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';

const props = defineProps<{
    business: BookingIdentity & {
        photos: GalleryPhoto[];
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
}>();

const { t, num } = useLocale();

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
    brand_color: props.business.brand_color,
    logo_id: props.business.photos.find((photo) => photo.is_logo)?.id ?? null,
    cover_id: props.business.photos.find((photo) => photo.is_cover)?.id ?? props.business.photos[0]?.id ?? null,
    name: props.business.name,
    phone: props.business.phone,
    address: props.business.address ?? '',
    description: props.business.description ?? '',
});

const form = useForm(fields());
const imageRoles = ['logo_id', 'cover_id'] as const;
const preview = computed(() => ({
    name: form.name,
    phone: form.phone,
    address: form.address,
    description: form.description,
    brand_color: form.brand_color,
    hours: props.business.hours,
    timezone: props.business.timezone,
}));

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

                    <fieldset class="min-w-0 space-y-3 border-t pt-4">
                        <legend class="font-semibold">{{ t('branding.palette') }}</legend>
                        <div class="flex flex-wrap gap-2">
                            <label
                                v-for="(color, key) in brandColors"
                                :key="key"
                                class="flex min-h-11 cursor-pointer items-center gap-2 rounded-lg border px-3 text-sm"
                                :class="{ 'border-primary bg-primary/5': form.brand_color === key }"
                            >
                                <input v-model="form.brand_color" type="radio" name="brand" :value="key" />
                                <span class="size-4 rounded-full" :style="{ backgroundColor: color }"></span>
                                {{ t(`branding.${key}`) }}
                            </label>
                        </div>
                        <InputError :message="form.errors.brand_color" />
                    </fieldset>
                    <a
                        class="inline-flex min-h-11 items-center text-sm font-medium text-primary underline"
                        :href="route('gallery.index', { business_id: business.id })"
                    >
                        {{ t('branding.gallery') }}
                    </a>
                    <template v-if="business.photos.length">
                        <fieldset v-for="role in imageRoles" :key="role" class="min-w-0 space-y-2">
                            <legend class="font-semibold">{{ t(`branding.${role}`) }}</legend>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-if="role === 'logo_id'"
                                    type="button"
                                    class="rounded-lg border px-3 text-sm aria-pressed:border-primary aria-pressed:bg-primary/10"
                                    :aria-pressed="form.logo_id === null"
                                    @click="form.logo_id = null"
                                >
                                    {{ t('branding.initial') }}
                                </button>
                                <button
                                    v-for="(photo, index) in business.photos"
                                    :key="photo.id"
                                    type="button"
                                    class="relative size-16 overflow-hidden rounded-lg border aria-pressed:ring-2 aria-pressed:ring-primary"
                                    :aria-label="t('branding.image', { n: num(index + 1) })"
                                    :aria-pressed="form[role] === photo.id"
                                    @click="form[role] = photo.id"
                                >
                                    <img :src="photo.url" alt="" class="size-full object-cover" />
                                    <Check
                                        v-if="form[role] === photo.id"
                                        class="absolute end-1 bottom-1 size-5 rounded-full bg-primary text-primary-foreground"
                                    />
                                </button>
                            </div>
                            <InputError :message="form.errors[role]" />
                        </fieldset>
                    </template>
                    <div class="space-y-2">
                        <h2 class="font-semibold">{{ t('branding.preview') }}</h2>
                        <BookingHeader
                            preview
                            :business="preview"
                            :cover="business.photos.find((photo) => photo.id === form.cover_id)"
                            :logo="business.photos.find((photo) => photo.id === form.logo_id)"
                        />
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
