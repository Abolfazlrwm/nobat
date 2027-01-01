<script setup lang="ts">
import DatePicker from '@/components/DatePicker.vue';
import GuidedDemo from '@/components/GuidedDemo.vue';
import SelectedMark from '@/components/booking/SelectedMark.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useLocale } from '@/composables/useLocale';
import { bookingMobile } from '@/lib/bookingMobile';
import { toDateString } from '@/lib/persian';
import { cn } from '@/lib/utils';
import { BusinessWithServices, ServiceItem, SlotItem } from '@/types';
import { router } from '@inertiajs/vue3';
import { Calendar, Check, CheckCircle2, Clock, CalendarSearch, Hourglass, Loader2, Tag, UserRound, X } from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps<{
    business: BusinessWithServices;
    // A "book again" click lands with the previous service and staff
    // preselected — the visitor starts at the slot grid, not at square one.
    // The controller only ever presets among this business's active rows.
    preset?: { service_id?: number | null; staff_id?: number | null };
}>();

const { t, num, price, dateTime } = useLocale();

const stepCount = 4;
const step = ref(0);

// Forward moves slide in from the reading direction, "back" reverses it.
const stepTransition = ref('step-forward');
watch(step, (next, previous) => {
    stepTransition.value = next >= previous ? 'step-forward' : 'step-back';
});

// Screen readers hear where they are after every move, since the panel
// swaps under a focused Next button.
const stepAnnouncement = computed(() =>
    t('wizard.stepAnnounce', { n: num(step.value + 1), total: num(stepCount), name: t(`wizard.steps.${step.value}`) }),
);

const selectedService = ref<ServiceItem | null>(
    props.preset?.service_id ? (props.business.services.find((service) => service.id === props.preset?.service_id) ?? null) : null,
);
const selectedStaffId = ref<number | null>(props.preset?.staff_id ?? null);
const selectedDate = ref<string | null>(null);
const selectedSlot = ref<SlotItem | null>(null);

const form = ref({
    customer_name: '',
    customer_phone: '',
    notes: '',
});

const slots = ref<SlotItem[]>([]);
// Labels are local business times, not UTC timestamps.
const slotGroups = computed(() => {
    const groups = [
        { key: 'morning', times: [] as SlotItem[] },
        { key: 'afternoon', times: [] as SlotItem[] },
        { key: 'evening', times: [] as SlotItem[] },
    ];
    for (const slot of slots.value) {
        const hour = Number(slot.label.split(':')[0]);
        groups[hour < 12 ? 0 : hour < 18 ? 1 : 2].times.push(slot);
    }
    return groups.filter((group) => group.times.length > 0);
});

const previousStart = ref<string | null>(null);
const slotChanged = ref(false);

function clearTime(): void {
    selectedSlot.value = null;
    previousStart.value = null;
    slotChanged.value = false;
    delete formErrors.value.starts_at;
}

watch([() => selectedService.value?.id, selectedStaffId], clearTime);

type LookupMode = 'day' | 'next';
const lookupMode = ref<LookupMode>('day');
const lookupState = ref<'idle' | 'loading' | 'ready' | 'error'>('idle');
let activeLookup: AbortController | null = null;
let waitlistContext = 0;
const submitting = ref(false);
const formErrors = ref<Record<string, string>>({});

// Discount code state (checked live against the business before submitting).
const discountInput = ref('');
const discountChecking = ref(false);
const discountApplied = ref<{ code: string; discount_amount: number; final_amount: number } | null>(null);
const discountError = ref('');
const discountReview = ref(false);
const mobile = computed(() => bookingMobile(form.value.customer_phone));
const invalidMobile = computed(() => Boolean(form.value.customer_phone.trim()) && !mobile.value);
let activeDiscount: AbortController | null = null;

function resetQuote(needsReview = false): void {
    activeDiscount?.abort();
    activeDiscount = null;
    discountChecking.value = false;
    discountApplied.value = null;
    discountError.value = '';
    discountReview.value = needsReview && discountInput.value.trim() !== '';
}

// A quote belongs to one service and one normalized customer number. A
// formatting-only edit (+98, Persian digits, spaces) keeps the same quote.
watch([() => selectedService.value?.id, mobile], () => {
    if (discountApplied.value || activeDiscount) resetQuote(true);
});
watch(discountInput, () => resetQuote());

// Waitlist state for fully booked days.
const showWaitlistForm = ref(false);
const waitlistSubmitting = ref(false);
const waitlistDone = ref(false);
const waitlistError = ref('');
const waitlistForm = ref({ customer_name: '', customer_phone: '' });

const payableAmount = computed(() => (discountApplied.value ? discountApplied.value.final_amount : (selectedService.value?.price ?? 0)));

// Standing appointment: the picked slot repeats weekly for N visits.
const repeatWeeks = ref(1);
const seriesTotal = computed(() => payableAmount.value * repeatWeeks.value);

const canContinue = computed(() => {
    if (step.value === 0) return selectedService.value !== null;
    if (step.value === 1) return true; // "any staff" is always allowed
    if (step.value === 2) return selectedSlot.value !== null;

    return form.value.customer_name.trim().length > 1 && mobile.value !== null && !discountChecking.value && !discountReview.value;
});

const minDate = toDateString(new Date());

function cancelLookup(): void {
    activeLookup?.abort();
    activeLookup = null;
}

function resetWaitlist(): void {
    waitlistContext++;
    showWaitlistForm.value = false;
    waitlistDone.value = false;
    waitlistSubmitting.value = false;
    waitlistError.value = '';
}

watch(step, (value) => {
    cancelLookup();
    if (value !== 3 && activeDiscount) resetQuote(true);
    resetWaitlist();
    if (value === 2) {
        previousStart.value = selectedSlot.value?.starts_at ?? previousStart.value;
        void loadSlots('day');
    }
});

onBeforeUnmount(() => {
    cancelLookup();
    resetQuote();
    waitlistContext++;
});

function chooseSlot(slot: SlotItem): void {
    clearTime();
    selectedSlot.value = slot;
}

function chooseDay(date: string): void {
    if (date !== selectedDate.value) clearTime();
    else if (selectedSlot.value) previousStart.value = selectedSlot.value.starts_at;
    selectedDate.value = date;
    void loadSlots('day');
}

async function loadSlots(mode: LookupMode): Promise<void> {
    cancelLookup();
    resetWaitlist();
    lookupMode.value = mode;
    slots.value = [];
    selectedSlot.value = null;
    if (mode === 'next') {
        clearTime();
        selectedDate.value = null;
    }
    if (!selectedService.value || (mode === 'day' && !selectedDate.value)) {
        lookupState.value = 'idle';
        return;
    }

    const controller = new AbortController();
    activeLookup = controller;
    lookupState.value = 'loading';
    const params = new URLSearchParams({ service_id: String(selectedService.value.id) });
    if (mode === 'next') params.set('next_available', '1');
    else params.set('date', selectedDate.value!);
    if (selectedStaffId.value !== null) params.set('staff_id', String(selectedStaffId.value));

    try {
        const response = await fetch(`${route('businesses.slots', props.business.slug)}?${params}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        });
        if (!response.ok) throw new Error('Availability request failed');
        const data = await response.json();
        if (!Array.isArray(data.slots)) throw new Error('Missing availability data');
        // The visitor may have changed date, left the step, or started a new
        // suggestion while the old response body was being read.
        if (activeLookup !== controller) return;
        slots.value = data.slots;
        if (mode === 'next') {
            selectedDate.value = data.date;
            selectedSlot.value = slots.value[0] ?? null;
        } else if (previousStart.value) {
            selectedSlot.value = slots.value.find((slot) => slot.starts_at === previousStart.value) ?? null;
            slotChanged.value = !selectedSlot.value;
            previousStart.value = null;
        }
        lookupState.value = 'ready';
    } catch {
        if (activeLookup === controller) lookupState.value = 'error';
    } finally {
        if (activeLookup === controller) activeLookup = null;
    }
}

async function checkDiscount(): Promise<void> {
    const code = discountInput.value.trim();
    if (!selectedService.value || code.length < 2 || invalidMobile.value || discountChecking.value || submitting.value) return;
    resetQuote();
    const controller = new AbortController();
    activeDiscount = controller;
    discountChecking.value = true;
    const params = new URLSearchParams({ code, service_id: String(selectedService.value.id) });
    if (mobile.value) params.set('phone', mobile.value);

    try {
        const response = await fetch(`/b/${props.business.slug}/discount?${params}`, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
        });
        if (activeDiscount !== controller) return;
        if (!response.ok) {
            discountError.value = t(response.status === 422 ? 'wizard.discountInvalid' : 'wizard.discountNetworkError');
            return;
        }
        const data = await response.json();
        if (activeDiscount !== controller) return;
        if (data.valid) {
            discountApplied.value = data;
        } else {
            discountError.value = t('wizard.discountInvalid');
        }
    } catch {
        if (activeDiscount === controller) discountError.value = t('wizard.discountNetworkError');
    } finally {
        if (activeDiscount === controller) {
            activeDiscount = null;
            discountChecking.value = false;
        }
    }
}

function clearDiscount(): void {
    discountInput.value = '';
    resetQuote();
}

async function joinWaitlist(): Promise<void> {
    if (!selectedService.value || !selectedDate.value || waitlistSubmitting.value) return;
    const phone = bookingMobile(waitlistForm.value.customer_phone);
    if (waitlistForm.value.customer_name.trim().length < 3 || !phone) {
        waitlistError.value = t('wizard.waitlistError');
        return;
    }

    const context = waitlistContext;
    waitlistSubmitting.value = true;
    waitlistError.value = '';

    try {
        const response = await fetch(route('waitlist.store', props.business.slug), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent((document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/) ?? [])[1] ?? ''),
            },
            body: JSON.stringify({
                service_id: selectedService.value.id,
                desired_date: selectedDate.value,
                customer_name: waitlistForm.value.customer_name.trim(),
                customer_phone: phone,
            }),
        });

        const data = await response.json().catch(() => null);
        if (context !== waitlistContext) return;

        if (response.ok) {
            waitlistDone.value = true;
            showWaitlistForm.value = false;
        } else if (response.status === 409) {
            waitlistError.value = t('wizard.waitlistDuplicate');
        } else if (response.status === 422 && data?.errors) {
            waitlistError.value = Object.values(data.errors)[0] as string;
        } else {
            waitlistError.value = t('wizard.waitlistError');
        }
    } catch {
        if (context === waitlistContext) waitlistError.value = t('wizard.waitlistNetworkError');
    } finally {
        if (context === waitlistContext) waitlistSubmitting.value = false;
    }
}

function next(): void {
    if (!canContinue.value) return;
    if (step.value === stepCount - 1) {
        submit();
        return;
    }

    step.value++;
}

function back(): void {
    if (step.value > 0) step.value--;
}

function submit(): void {
    if (!selectedService.value || !selectedSlot.value || !mobile.value || !canContinue.value || submitting.value) return;

    submitting.value = true;
    formErrors.value = {};

    router.post(
        route('bookings.store', props.business.slug),
        {
            service_id: selectedService.value.id,
            staff_id: selectedStaffId.value,
            starts_at: selectedSlot.value.starts_at,
            discount_code: discountApplied.value?.code ?? null,
            repeat_weeks: repeatWeeks.value > 1 ? repeatWeeks.value : undefined,
            customer_name: form.value.customer_name.trim(),
            customer_phone: mobile.value,
            notes: form.value.notes,
        },
        {
            onError: (errors) => {
                formErrors.value = errors;
                submitting.value = false;

                if (errors.discount_code) {
                    resetQuote();
                    discountError.value = errors.discount_code;
                }

                if (errors.starts_at) {
                    selectedSlot.value = null;
                    previousStart.value = null;
                    step.value = 2;
                }
            },
        },
    );
}
</script>

<template>
    <Card>
        <GuidedDemo :booking-step="step" />
        <CardContent class="booking-content px-4 pt-5 sm:px-6">
            <!-- Step indicator -->
            <ol class="mb-6 flex items-start justify-between gap-2 text-sm">
                <li v-for="index in stepCount" :key="index" class="flex flex-1 flex-col items-center gap-1">
                    <div class="flex w-full items-center gap-2">
                        <span
                            :class="[
                                'flex size-7 shrink-0 items-center justify-center rounded-full border text-xs font-medium transition-colors duration-300',
                                index - 1 < step && 'border-primary bg-primary text-primary-foreground',
                                index - 1 === step && 'border-primary text-primary',
                                index - 1 > step && 'text-muted-foreground',
                            ]"
                        >
                            <Check v-if="index - 1 < step" class="size-4" />
                            <template v-else>{{ num(index) }}</template>
                        </span>
                        <span v-if="index < stepCount" class="h-0.5 flex-1 overflow-hidden rounded bg-border">
                            <span
                                class="block h-full bg-primary transition-[width] duration-500 ease-out motion-reduce:transition-none"
                                :style="{ width: index - 1 < step ? '100%' : '0%' }"
                            />
                        </span>
                    </div>
                    <span :class="[index - 1 === step ? 'font-medium text-foreground' : 'text-muted-foreground']">
                        {{ t(`wizard.steps.${index - 1}`) }}
                    </span>
                </li>
            </ol>
            <p class="sr-only" aria-live="polite">{{ stepAnnouncement }}</p>

            <Transition :name="stepTransition" mode="out-in">
                <!-- Step 1: service -->
                <div v-if="step === 0" key="service" class="grid gap-3 sm:grid-cols-2">
                    <button
                        v-for="service in business.services"
                        :key="service.id"
                        type="button"
                        :class="[
                            'press relative rounded-xl border p-4 text-start transition-colors hover:bg-accent',
                            selectedService?.id === service.id && 'border-primary bg-primary/5 hover:bg-primary/5',
                        ]"
                        :aria-pressed="selectedService?.id === service.id"
                        @click="selectedService = service"
                    >
                        <SelectedMark :on="selectedService?.id === service.id" />
                        <div class="pe-6 font-medium">{{ service.name }}</div>
                        <div class="mt-2 flex items-center gap-3 text-sm text-muted-foreground">
                            <span class="inline-flex items-center gap-1">
                                <Clock class="size-4" />
                                {{ t('wizard.minutes', { n: num(service.duration_minutes) }) }}
                            </span>
                            <span>{{ price(service.price) }}</span>
                        </div>
                    </button>
                </div>

                <!-- Step 2: staff -->
                <div v-else-if="step === 1" key="staff" class="grid gap-3 sm:grid-cols-2">
                    <button
                        type="button"
                        :class="[
                            'press relative flex items-center gap-3 rounded-xl border p-4 text-start transition-colors hover:bg-accent',
                            selectedStaffId === null && 'border-primary bg-primary/5 hover:bg-primary/5',
                        ]"
                        :aria-pressed="selectedStaffId === null"
                        @click="selectedStaffId = null"
                    >
                        <SelectedMark :on="selectedStaffId === null" />
                        <span class="flex size-10 items-center justify-center rounded-full bg-muted">
                            <UserRound class="size-5 text-muted-foreground" />
                        </span>
                        <span>
                            <span class="block font-medium">{{ t('wizard.anyStaff') }}</span>
                            <span class="block text-sm text-muted-foreground">{{ t('wizard.anyStaffHint') }}</span>
                        </span>
                    </button>

                    <button
                        v-for="member in business.staff"
                        :key="member.id"
                        type="button"
                        :class="[
                            'press relative flex items-center gap-3 rounded-xl border p-4 text-start transition-colors hover:bg-accent',
                            selectedStaffId === member.id && 'border-primary bg-primary/5 hover:bg-primary/5',
                        ]"
                        :aria-pressed="selectedStaffId === member.id"
                        @click="selectedStaffId = member.id"
                    >
                        <SelectedMark :on="selectedStaffId === member.id" />
                        <span class="flex size-10 items-center justify-center rounded-full bg-primary/10 text-sm font-semibold text-primary">
                            {{ Array.from(member.name)[0] }}
                        </span>
                        <span>
                            <span class="block font-medium">{{ member.name }}</span>
                            <span v-if="member.specialty" class="block text-sm text-muted-foreground">{{ member.specialty }}</span>
                        </span>
                    </button>
                </div>

                <!-- Step 3: date + slots -->
                <section v-else-if="step === 2" key="time" :aria-label="t('wizard.steps.2')" class="flex flex-col gap-6 lg:flex-row">
                    <div class="mx-auto w-full max-w-sm lg:w-72">
                        <Button
                            type="button"
                            variant="outline"
                            class="mb-3 min-h-11 w-full gap-2 px-2"
                            @click="loadSlots('next')"
                            :disabled="lookupState === 'loading' && lookupMode === 'next'"
                        >
                            <CalendarSearch class="size-4 text-primary" aria-hidden="true" />
                            {{ t('wizard.firstAvailable') }}
                        </Button>
                        <DatePicker :model-value="selectedDate" :min-date="minDate" @update:model-value="chooseDay" />
                        <p v-if="lookupState === 'idle'" class="mt-2 text-center text-xs text-muted-foreground">{{ t('wizard.pickDayFirst') }}</p>
                    </div>

                    <div class="min-w-0 flex-1">
                        <p v-if="slotChanged || formErrors.starts_at" role="alert" class="mb-3 text-sm font-medium text-destructive">
                            {{ formErrors.starts_at || t('wizard.slotChanged') }}
                        </p>
                        <div
                            v-if="lookupState === 'idle'"
                            class="flex h-full min-h-48 items-center justify-center rounded-xl border border-dashed text-sm text-muted-foreground"
                        >
                            <span class="inline-flex items-center gap-2"><Calendar class="size-4" /> {{ t('wizard.pickDateHint') }}</span>
                        </div>

                        <!-- skeleton in the shape of the slot grid, so nothing jumps when it lands -->
                        <div v-else-if="lookupState === 'loading'" class="grid grid-cols-3 gap-2 sm:grid-cols-4" role="status">
                            <p class="col-span-full text-sm text-muted-foreground">{{ t('wizard.loadingSlots') }}</p>
                            <span v-for="n in 8" :key="n" class="h-11 animate-pulse rounded-lg bg-muted motion-reduce:animate-none" />
                        </div>

                        <div
                            v-else-if="lookupState === 'error'"
                            class="flex min-h-48 flex-col items-center justify-center gap-3 rounded-xl border border-dashed p-4 text-center"
                        >
                            <p role="alert" class="text-sm">{{ t('wizard.availabilityError') }}</p>
                            <Button type="button" size="sm" variant="outline" @click="loadSlots(lookupMode)">{{
                                t('wizard.retryAvailability')
                            }}</Button>
                        </div>
                        <div
                            v-else-if="lookupMode === 'next' && slots.length === 0"
                            class="grid min-h-48 place-content-center gap-2 rounded-xl border border-dashed p-5 text-center"
                            role="status"
                        >
                            <p class="font-medium">{{ t('wizard.noAvailability') }}</p>
                            <p class="text-sm text-muted-foreground">{{ t('wizard.noAvailabilityHint') }}</p>
                        </div>
                        <template v-else>
                            <p
                                v-if="lookupMode === 'next' && selectedSlot"
                                role="status"
                                class="mb-3 rounded-lg border-s-2 border-primary bg-primary/5 px-3 py-2 text-sm text-foreground"
                            >
                                {{ t('wizard.suggestedTime', { time: dateTime(selectedSlot.starts_at) }) }}
                            </p>
                            <div
                                v-if="slots.length === 0"
                                class="flex h-full min-h-48 flex-col items-center justify-center gap-3 rounded-xl border border-dashed p-4 text-center"
                            >
                                <template v-if="!waitlistDone">
                                    <Hourglass class="size-6 text-muted-foreground" />
                                    <p class="text-sm font-medium">{{ t('wizard.waitlistTitle') }}</p>
                                    <p class="max-w-sm text-sm text-muted-foreground">{{ t('wizard.waitlistHint') }}</p>

                                    <Button v-if="!showWaitlistForm" variant="outline" size="sm" class="gap-2" @click="showWaitlistForm = true">
                                        <Hourglass class="size-4" />
                                        {{ t('wizard.waitlistJoin') }}
                                    </Button>

                                    <form v-else class="w-full max-w-xs space-y-2 text-start" @submit.prevent="joinWaitlist">
                                        <Input
                                            v-model="waitlistForm.customer_name"
                                            :placeholder="t('wizard.fullName')"
                                            :aria-label="t('wizard.fullName')"
                                            autocomplete="name"
                                            :disabled="waitlistSubmitting"
                                        />
                                        <Input
                                            v-model="waitlistForm.customer_phone"
                                            :aria-label="t('wizard.phone')"
                                            type="tel"
                                            autocomplete="tel"
                                            placeholder="09xxxxxxxxx"
                                            dir="ltr"
                                            :disabled="waitlistSubmitting"
                                        />
                                        <p v-if="waitlistError" role="alert" class="text-sm text-destructive">{{ waitlistError }}</p>
                                        <Button type="submit" size="sm" class="w-full gap-2" :disabled="waitlistSubmitting">
                                            <Loader2 v-if="waitlistSubmitting" class="size-4 animate-spin" />
                                            {{ waitlistSubmitting ? t('wizard.waitlistSubmitting') : t('wizard.waitlistJoin') }}
                                        </Button>
                                    </form>
                                </template>

                                <template v-else>
                                    <CheckCircle2 class="size-6 text-emerald-500" />
                                    <p class="text-sm font-medium">{{ t('wizard.waitlistSuccess') }}</p>
                                </template>
                            </div>

                            <div v-else class="space-y-5">
                                <div v-for="group in slotGroups" :key="group.key" role="group" :aria-label="t(`wizard.${group.key}`)">
                                    <h3 class="mb-2 flex items-center gap-2 text-sm font-semibold">
                                        {{ t(`wizard.${group.key}`) }}
                                        <span class="text-xs font-normal text-muted-foreground">{{ num(group.times.length) }}</span>
                                    </h3>
                                    <div class="grid grid-cols-3 gap-2 sm:grid-cols-4 lg:grid-cols-3">
                                        <button
                                            v-for="slot in group.times"
                                            :key="slot.starts_at"
                                            type="button"
                                            class="press min-h-11 rounded-lg border text-sm font-medium tabular-nums transition-colors"
                                            :class="
                                                selectedSlot?.starts_at === slot.starts_at
                                                    ? 'border-primary bg-primary text-primary-foreground'
                                                    : 'bg-background hover:border-primary hover:bg-accent'
                                            "
                                            :aria-pressed="selectedSlot?.starts_at === slot.starts_at"
                                            @click="chooseSlot(slot)"
                                        >
                                            {{ num(slot.label) }}
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- standing appointment: the picked slot repeats weekly -->
                            <div v-if="selectedSlot" class="mt-4 flex flex-wrap items-center gap-2">
                                <span class="text-xs text-muted-foreground">{{ t('wizard.repeatLabel') }}</span>
                                <button
                                    v-for="option in [1, 2, 4, 8]"
                                    :key="option"
                                    type="button"
                                    class="press min-h-10 rounded-full border px-3 text-xs font-medium transition-colors"
                                    :aria-pressed="repeatWeeks === option"
                                    :class="
                                        repeatWeeks === option
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'border-border bg-background text-muted-foreground hover:text-foreground'
                                    "
                                    @click="repeatWeeks = option"
                                >
                                    {{ option === 1 ? t('wizard.repeatNone') : t('wizard.repeatWeeks', { n: num(option) }) }}
                                </button>
                            </div>
                        </template>
                    </div>
                </section>

                <!-- Step 4: customer info -->
                <div v-else key="details" class="mx-auto max-w-md space-y-4">
                    <div class="rounded-xl bg-muted/60 p-4 text-sm">
                        <div class="flex justify-between py-1">
                            <span class="text-muted-foreground">{{ t('booking.service') }}</span>
                            <span>{{ selectedService?.name }}</span>
                        </div>
                        <div class="flex justify-between py-1">
                            <span class="text-muted-foreground">{{ t('booking.staff') }}</span>
                            <span>{{ business.staff.find((s) => s.id === selectedStaffId)?.name ?? t('wizard.anyStaff') }}</span>
                        </div>
                        <div class="flex justify-between py-1">
                            <span class="text-muted-foreground">{{ t('booking.time') }}</span>
                            <span class="font-medium">{{ selectedSlot ? dateTime(selectedSlot.starts_at) : '' }}</span>
                        </div>
                        <div class="flex justify-between py-1">
                            <span class="text-muted-foreground">{{ t('booking.amount') }}</span>
                            <span :class="discountApplied && 'line-through opacity-70'">{{ price(selectedService?.price ?? 0) }}</span>
                        </div>
                        <div v-if="discountApplied" class="flex justify-between py-1 text-emerald-600 dark:text-emerald-400">
                            <span>{{ t('wizard.discountLine', { code: discountApplied.code }) }}</span>
                            <span>− {{ price(discountApplied.discount_amount) }}</span>
                        </div>
                        <div v-if="repeatWeeks > 1" class="flex justify-between py-1 text-primary">
                            <span>{{ t('wizard.repeatWeeks', { n: num(repeatWeeks) }) }}</span>
                            <span>{{ price(seriesTotal) }}</span>
                        </div>
                        <div v-if="discountApplied" class="flex justify-between border-t pt-2 font-medium">
                            <span>{{ t('wizard.discountFinal') }}</span>
                            <span>{{ price(seriesTotal) }}</span>
                        </div>
                        <div v-if="!discountApplied && repeatWeeks > 1" class="flex justify-between border-t pt-2 font-medium">
                            <span>{{ t('wizard.seriesFinal') }}</span>
                            <span>{{ price(seriesTotal) }}</span>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <Label for="discount_code">{{ t('wizard.discountLabel') }}</Label>
                        <div class="flex gap-2">
                            <div class="relative flex-1">
                                <Tag class="pointer-events-none absolute inset-s-3 top-2.5 size-4 text-muted-foreground" />
                                <Input
                                    id="discount_code"
                                    v-model="discountInput"
                                    class="ps-9"
                                    :placeholder="t('wizard.discountPlaceholder')"
                                    dir="ltr"
                                    :disabled="!!discountApplied || submitting"
                                />
                            </div>
                            <Button
                                v-if="!discountApplied"
                                type="button"
                                variant="outline"
                                :disabled="discountChecking || discountInput.trim().length < 2 || invalidMobile || submitting"
                                @click="checkDiscount"
                            >
                                <Loader2 v-if="discountChecking" class="size-4 animate-spin" />
                                {{ discountChecking ? t('wizard.discountChecking') : t('wizard.discountApply') }}
                            </Button>
                            <Button
                                v-else
                                type="button"
                                variant="outline"
                                size="icon"
                                :aria-label="t('wizard.discountRemove')"
                                :disabled="submitting"
                                @click="clearDiscount"
                            >
                                <X class="size-4" />
                            </Button>
                        </div>
                        <p v-if="discountApplied" role="status" class="text-sm font-medium text-emerald-600 dark:text-emerald-400">
                            {{ t('wizard.discountApplied', { amount: price(discountApplied.discount_amount) }) }}
                        </p>
                        <p v-else-if="discountReview" role="status" class="text-sm text-muted-foreground">{{ t('wizard.discountRecheck') }}</p>
                        <p v-else-if="discountError" role="alert" class="text-sm text-destructive">{{ discountError }}</p>
                    </div>

                    <div class="space-y-2">
                        <Label for="customer_name">{{ t('wizard.fullName') }}</Label>
                        <Input id="customer_name" v-model="form.customer_name" :placeholder="t('wizard.namePlaceholder')" />
                        <p v-if="formErrors.customer_name" class="text-sm text-destructive">{{ formErrors.customer_name }}</p>
                    </div>

                    <div class="space-y-2">
                        <Label for="customer_phone">{{ t('wizard.phone') }}</Label>
                        <Input
                            id="customer_phone"
                            v-model="form.customer_phone"
                            type="tel"
                            autocomplete="tel"
                            placeholder="09xxxxxxxxx"
                            dir="ltr"
                            :disabled="submitting"
                            :aria-invalid="invalidMobile || !!formErrors.customer_phone"
                            :aria-describedby="invalidMobile || formErrors.customer_phone ? 'phone-error' : undefined"
                            @update:model-value="delete formErrors.customer_phone"
                        />
                        <p v-if="invalidMobile || formErrors.customer_phone" id="phone-error" class="text-sm text-destructive">
                            {{ invalidMobile ? t('wizard.phoneInvalid') : formErrors.customer_phone }}
                        </p>
                    </div>

                    <div class="space-y-2">
                        <Label for="notes">{{ t('wizard.notes') }}</Label>
                        <Textarea id="notes" v-model="form.notes" rows="3" />
                        <p v-if="formErrors.notes" class="text-sm text-destructive">{{ formErrors.notes }}</p>
                    </div>

                </div>
            </Transition>

            <div class="booking-actions mt-6 border-t bg-card pt-3">
                <div v-if="selectedService" class="mb-3 flex items-center justify-between gap-3 text-sm">
                    <div class="min-w-0">
                        <p class="truncate font-semibold"><bdi>{{ selectedService.name }}</bdi></p>
                        <p v-if="selectedSlot" class="mt-1 text-xs text-muted-foreground tabular-nums">
                            <bdi>{{ dateTime(selectedSlot.starts_at) }}</bdi>
                        </p>
                    </div>
                    <div class="shrink-0 text-end">
                        <p v-if="repeatWeeks > 1" class="text-xs text-muted-foreground">{{ t('wizard.seriesFinal') }}</p>
                        <bdi class="font-semibold text-primary">{{ price(seriesTotal) }}</bdi>
                    </div>
                </div>
                <div class="flex gap-3">
                    <Button variant="outline" class="press h-12 px-6" :disabled="step === 0 || submitting" @click="back">
                        {{ t('wizard.prev') }}
                    </Button>
                    <Button class="press h-12 flex-1" :disabled="!canContinue || submitting" @click="next">
                        <Loader2 v-if="submitting" class="me-2 size-4 animate-spin" />
                        {{ step === 3 ? t('wizard.finalSubmit') : t('wizard.next') }}
                    </Button>
                </div>
            </div>
        </CardContent>
    </Card>
</template>

<style scoped>
/* Keep the controls inside the card. Short viewports need room for the keyboard. */
@media (width < 40rem) and (height >= 32rem) {
    .booking-actions {
        position: sticky;
        bottom: 0;
        z-index: 10;
        margin-inline: -1rem;
        margin-bottom: -1.5rem;
        padding: 0.75rem 1rem max(0.75rem, env(safe-area-inset-bottom));
        border-radius: 0 0 0.5rem 0.5rem;
    }

    .booking-content :deep(:is(button, input, textarea)) {
        scroll-margin-block: 5rem 9rem;
    }
}
</style>
