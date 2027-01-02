<script setup lang="ts">
import AnimatedCheck from '@/components/AnimatedCheck.vue';
import FlashMessages from '@/components/FlashMessages.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { useLocale } from '@/composables/useLocale';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { BookingConfirmation } from '@/types';
import { Head, Link, useForm } from '@inertiajs/vue3';
import {
    CalendarClock,
    CalendarPlus,
    ChevronDown,
    Clock3,
    CreditCard,
    ExternalLink,
    FileDown,
    Printer,
    RefreshCw,
    Star,
    XCircle,
} from 'lucide-vue-next';
import QRCode from 'qrcode';
import { computed, onMounted, ref } from 'vue';

const props = defineProps<{
    appointment: BookingConfirmation;
    series?: { code: string; starts_at: string; status: string; status_label: string }[];
    // server-built Google Calendar template URL
    gcalUrl?: string;
}>();

const { t, num, price, dateTime, statusLabel } = useLocale();

const series = computed(() => props.series ?? []);
const gcalUrl = computed(() => props.gcalUrl ?? '');

// The QR encodes this page's own URL: reception scans it and lands on the
// tracking page without a single word spoken. Rendered client-side as a
// data URI — CSP img-src already allows data:.
const qrDataUrl = ref('');

onMounted(async () => {
    try {
        qrDataUrl.value = await QRCode.toDataURL(window.location.href, {
            margin: 1,
            width: 256,
            color: { dark: '#0f172a', light: '#ffffff' },
        });
    } catch {
        // A missing QR must never break the tracking page — the printed
        // code stays readable without it.
        qrDataUrl.value = '';
    }
});

function printReceipt(): void {
    window.print();
}

const reviewForm = useForm({
    code: props.appointment.code,
    rating: 0,
    comment: '',
});

const deadline = computed(() =>
    props.appointment.payment_expires_at ? dateTime(props.appointment.payment_expires_at) : t('booking.defaultDeadline'),
);

const displayStatusLabel = computed(() => statusLabel(props.appointment.status, props.appointment.status_label));

// A cancelled, expired or no-show booking must not greet the visitor with
// a green tick and "booked successfully".
const closed = computed(() => ['cancelled', 'expired', 'no_show'].includes(props.appointment.status));

const headline = computed(() => {
    const status = props.appointment.status;

    if (status === 'pending_payment') return t('booking.pendingTitle');
    if (closed.value || status === 'completed') return t(`booking.statusTitle.${status}`);

    return t('booking.confirmedTitle');
});

const cancellable = computed(() => ['pending', 'pending_payment', 'confirmed'].includes(props.appointment.status));

const cancelForm = useForm({
    customer_phone: '',
});

// Self-service reschedule: the same phone proof as cancellation, plus a
// mini slot picker that only offers the same service and staff member —
// a move never quietly swaps who serves you.
const decision = useForm({ decision: '', customer_phone: '', starts_at: '' });

function answerOffer(choice: 'accept' | 'decline'): void {
    if (!props.appointment.proposed_at || decision.processing) return;
    decision.decision = choice;
    decision.starts_at = props.appointment.proposed_at;
    decision.patch(route('bookings.reschedule', props.appointment.code), { preserveScroll: true });
}

const rescheduleOpen = ref(false);
const rescheduleDate = ref('');
const rescheduleSlots = ref<{ starts_at: string; label: string; ends_label: string }[]>([]);
const rescheduleLoading = ref(false);

const rescheduleForm = useForm({
    customer_phone: '',
    starts_at: '',
});

async function loadRescheduleSlots() {
    if (!rescheduleDate.value) {
        return;
    }

    rescheduleLoading.value = true;
    rescheduleForm.starts_at = '';
    rescheduleForm.clearErrors();

    try {
        const response = await fetch(
            route('businesses.slots', {
                business: props.appointment.business.slug,
                service_id: props.appointment.service_id,
                staff_id: props.appointment.staff_id ?? undefined,
                date: rescheduleDate.value,
            }),
            { headers: { Accept: 'application/json' } },
        );
        const data = await response.json();
        rescheduleSlots.value = data.slots ?? [];
    } finally {
        rescheduleLoading.value = false;
    }
}

function submitReschedule() {
    rescheduleForm.patch(route('bookings.reschedule', props.appointment.code), {
        onSuccess: () => {
            rescheduleOpen.value = false;
            rescheduleSlots.value = [];
            rescheduleDate.value = '';
        },
    });
}
</script>

<template>
    <Head :title="t('booking.title')" />

    <PublicLayout>
        <section class="mx-auto max-w-xl px-4 py-12">
            <FlashMessages />
            <Card>
                <CardHeader class="items-center text-center">
                    <Clock3 v-if="appointment.status === 'pending_payment'" class="mx-auto size-12 text-amber-500" />
                    <XCircle v-else-if="closed" class="mx-auto size-12 text-muted-foreground" />
                    <AnimatedCheck v-else class="mx-auto" />

                    <CardTitle class="mt-2 text-xl">{{ headline }}</CardTitle>
                    <CardDescription>{{ t('booking.subtitle') }}</CardDescription>
                </CardHeader>

                <CardContent class="space-y-4">
                    <!-- unpaid booking: payment call-to-action -->
                    <div
                        v-if="appointment.status === 'pending_payment'"
                        class="rounded-xl border border-amber-300 bg-amber-50 p-4 dark:border-amber-500/30 dark:bg-amber-500/10"
                    >
                        <p class="text-sm font-semibold text-amber-800 dark:text-amber-300">
                            {{ t('booking.payDeadline', { deadline }) }}
                        </p>
                        <Button as-child class="mt-3 w-full gap-2">
                            <a :href="route('payments.initiate', appointment.code)">
                                <CreditCard class="size-4" />
                                {{ t('booking.payCta', { amount: price(appointment.payment?.amount ?? appointment.service.price) }) }}
                            </a>
                        </Button>
                    </div>

                    <!-- paid booking: gateway receipt -->
                    <div
                        v-if="appointment.payment?.status === 'paid'"
                        class="flex items-center justify-between rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm dark:border-emerald-500/30 dark:bg-emerald-500/10"
                    >
                        <span class="font-semibold text-emerald-800 dark:text-emerald-300">
                            {{ t('booking.paidReceipt') }}
                            <span dir="ltr" class="font-mono">{{ num(appointment.payment.ref_id ?? '—') }}</span>
                        </span>
                        <a
                            v-if="appointment.payment.invoice_url"
                            :href="appointment.payment.invoice_url"
                            target="_blank"
                            rel="noopener"
                            class="flex items-center gap-1 text-emerald-700 underline-offset-4 hover:underline dark:text-emerald-300"
                        >
                            {{ t('booking.invoice') }}
                            <ExternalLink class="size-3.5" />
                        </a>
                        <a
                            v-if="appointment.payment.invoice_pdf_url"
                            :href="appointment.payment.invoice_pdf_url"
                            target="_blank"
                            rel="noopener"
                            class="flex items-center gap-1 text-emerald-700 underline-offset-4 hover:underline dark:text-emerald-300"
                        >
                            {{ t('booking.invoicePdf') }}
                            <FileDown class="size-3.5" />
                        </a>
                    </div>

                    <div class="print-receipt rounded-xl border border-dashed p-4 text-center">
                        <div class="text-xs text-muted-foreground">{{ t('booking.trackingCode') }}</div>
                        <!-- Shown verbatim: the code is an identifier people copy and
                             type back, so its digits are never localized. -->
                        <div class="mt-1 font-mono text-lg font-bold tracking-wide select-all" dir="ltr">
                            {{ appointment.code }}
                        </div>
                        <img v-if="qrDataUrl" :src="qrDataUrl" :alt="t('booking.trackingCode')" class="mx-auto mt-3 size-32" />
                        <p class="mt-2 text-xs text-muted-foreground">{{ t('booking.qrHint') }}</p>
                        <Button variant="link" size="sm" class="print:hidden" @click="printReceipt">
                            <Printer class="size-3.5" />
                            {{ t('booking.printReceipt') }}
                        </Button>
                    </div>

                    <dl class="space-y-3 text-sm">
                        <div class="flex items-center justify-between">
                            <dt class="text-muted-foreground">{{ t('booking.business') }}</dt>
                            <dd class="font-medium">{{ appointment.business.name }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-muted-foreground">{{ t('booking.service') }}</dt>
                            <dd class="font-medium">{{ appointment.service.name }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-muted-foreground">{{ t('booking.staff') }}</dt>
                            <dd class="font-medium">{{ appointment.staff.name }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-muted-foreground">{{ t('booking.time') }}</dt>
                            <dd class="font-medium">{{ dateTime(appointment.starts_at) }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-muted-foreground">{{ t('booking.amount') }}</dt>
                            <dd class="font-medium" :class="appointment.discount_amount ? 'line-through opacity-70' : ''">
                                {{ price(appointment.service.price) }}
                            </dd>
                        </div>
                        <div v-if="appointment.discount_amount" class="flex items-center justify-between">
                            <dt class="text-muted-foreground">
                                {{ t('booking.discount')
                                }}<span v-if="appointment.discount_code" class="font-mono" dir="ltr"> ({{ appointment.discount_code }})</span>
                            </dt>
                            <dd class="font-medium text-emerald-600 dark:text-emerald-400">− {{ price(appointment.discount_amount) }}</dd>
                        </div>
                        <div v-if="appointment.discount_amount" class="flex items-center justify-between">
                            <dt class="text-muted-foreground">{{ t('booking.payableAmount') }}</dt>
                            <dd class="font-semibold">
                                {{ price(Math.max(0, appointment.service.price - (appointment.discount_amount ?? 0))) }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-muted-foreground">{{ t('booking.status') }}</dt>
                            <dd class="font-medium">{{ displayStatusLabel }}</dd>
                        </div>
                    </dl>

                    <!-- completed booking: rate the experience -->
                    <div v-if="appointment.status === 'completed' && !appointment.has_review" class="rounded-xl border bg-muted/40 p-4">
                        <p class="text-sm font-semibold">{{ t('booking.reviewPrompt') }}</p>
                        <div class="mt-2 flex gap-1">
                            <button
                                v-for="i in 5"
                                :key="i"
                                type="button"
                                :aria-label="t('booking.starsAria', { n: i })"
                                class="rounded-md p-1 transition-transform hover:scale-110"
                                @click="reviewForm.rating = i"
                            >
                                <Star class="size-6" :class="i <= reviewForm.rating ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground/40'" />
                            </button>
                        </div>
                        <Textarea v-model="reviewForm.comment" :rows="2" class="mt-3" :placeholder="t('booking.commentPlaceholder')" />
                        <InputError :message="reviewForm.errors.rating || reviewForm.errors.code" class="mt-2" />
                        <Button
                            class="mt-3 w-full gap-2"
                            :disabled="reviewForm.processing"
                            @click="reviewForm.post(route('reviews.store', appointment.business.slug))"
                        >
                            <Star class="size-4" />
                            {{ t('booking.submitReview') }}
                        </Button>
                    </div>

                    <div
                        v-else-if="appointment.review"
                        class="flex items-center justify-between rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm dark:border-amber-500/30 dark:bg-amber-500/10"
                    >
                        <span class="font-semibold text-amber-800 dark:text-amber-300">{{ t('booking.reviewThanks') }}</span>
                        <span class="flex gap-0.5">
                            <Star
                                v-for="i in 5"
                                :key="i"
                                class="size-4"
                                :class="i <= (appointment.review?.rating ?? 0) ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground/30'"
                            />
                        </span>
                    </div>

                    <section v-if="appointment.proposed_at" class="space-y-3 rounded-xl border bg-primary/5 p-4 print:hidden">
                        <h2 class="font-semibold">{{ t('offer.request') }} · {{ dateTime(appointment.proposed_at) }}</h2>
                        <p class="text-sm leading-6">{{ t('offer.customer') }}</p>
                        <label for="offer-phone" class="text-sm">{{ t('booking.cancelPhonePlaceholder') }}</label>
                        <Input id="offer-phone" v-model="decision.customer_phone" type="tel" autocomplete="off" dir="ltr" />
                        <InputError :message="decision.errors.customer_phone ?? decision.errors.starts_at" />
                        <div class="flex flex-wrap gap-2">
                            <Button class="min-h-11" :disabled="decision.processing" @click="answerOffer('accept')">{{ t('offer.accept') }}</Button>
                            <Button variant="outline" class="min-h-11" :disabled="decision.processing" @click="answerOffer('decline')">
                                {{ t('offer.decline') }}
                            </Button>
                        </div>
                    </section>

                    <!-- upcoming booking: self-service reschedule -->
                    <div v-if="cancellable" class="rounded-xl border border-sky-200 bg-sky-50 p-4 dark:border-sky-500/30 dark:bg-sky-500/10">
                        <button
                            type="button"
                            class="flex w-full items-center justify-between text-start"
                            :aria-expanded="rescheduleOpen"
                            @click="rescheduleOpen = !rescheduleOpen"
                        >
                            <span class="text-sm font-semibold text-sky-800 dark:text-sky-300">{{ t('booking.rescheduleTitle') }}</span>
                            <ChevronDown class="size-4 transition-transform" :class="rescheduleOpen && 'rotate-180'" />
                        </button>

                        <div v-if="rescheduleOpen" class="mt-3 grid gap-2">
                            <p class="text-xs text-muted-foreground">{{ t('booking.rescheduleDesc') }}</p>
                            <Input
                                id="reschedule-phone"
                                v-model="rescheduleForm.customer_phone"
                                type="tel"
                                inputmode="tel"
                                dir="ltr"
                                :placeholder="t('booking.cancelPhonePlaceholder')"
                                autocomplete="off"
                            />
                            <InputError :message="rescheduleForm.errors.customer_phone" />
                            <Input id="reschedule-date" v-model="rescheduleDate" type="date" dir="ltr" @change="loadRescheduleSlots" />
                            <p v-if="rescheduleLoading" class="text-xs text-muted-foreground">
                                {{ t('booking.rescheduleSlotsLoading') }}
                            </p>
                            <template v-else-if="rescheduleSlots.length">
                                <p class="text-xs font-medium text-muted-foreground">{{ t('booking.reschedulePick') }}</p>
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        v-for="slot in rescheduleSlots"
                                        :key="slot.starts_at"
                                        type="button"
                                        dir="ltr"
                                        class="rounded-lg border px-3 py-1.5 font-mono text-sm transition-colors"
                                        :class="
                                            rescheduleForm.starts_at === slot.starts_at
                                                ? 'border-sky-500 bg-sky-500 text-white'
                                                : 'border-border bg-background hover:border-sky-400'
                                        "
                                        @click="rescheduleForm.starts_at = slot.starts_at"
                                    >
                                        {{ slot.label }}
                                    </button>
                                </div>
                                <InputError :message="rescheduleForm.errors.starts_at" />
                                <Button
                                    class="w-full gap-2"
                                    :disabled="rescheduleForm.processing || !rescheduleForm.starts_at"
                                    @click="submitReschedule"
                                >
                                    <CalendarClock class="size-4" />
                                    {{ t('booking.rescheduleButton') }}
                                </Button>
                            </template>
                            <p v-else-if="rescheduleDate" class="text-xs text-muted-foreground">
                                {{ t('booking.rescheduleNoSlots') }}
                            </p>
                        </div>
                    </div>

                    <!-- upcoming booking: self-service cancellation -->
                    <div v-if="cancellable" class="rounded-xl border border-rose-200 bg-rose-50 p-4 dark:border-rose-500/30 dark:bg-rose-500/10">
                        <p class="text-sm font-semibold text-rose-800 dark:text-rose-300">{{ t('booking.cancelTitle') }}</p>
                        <p class="mt-1 text-xs text-muted-foreground">{{ t('booking.cancelDesc') }}</p>
                        <div class="mt-3 grid gap-2">
                            <Input
                                id="cancel-phone"
                                v-model="cancelForm.customer_phone"
                                type="tel"
                                inputmode="tel"
                                dir="ltr"
                                :placeholder="t('booking.cancelPhonePlaceholder')"
                                autocomplete="off"
                            />
                            <InputError :message="cancelForm.errors.customer_phone" />
                            <Button
                                variant="destructive"
                                class="w-full gap-2"
                                :disabled="cancelForm.processing"
                                @click="cancelForm.post(route('bookings.guest_cancel', appointment.code))"
                            >
                                <XCircle class="size-4" />
                                {{ t('booking.cancelButton') }}
                            </Button>
                        </div>
                    </div>

                    <!-- standing appointment: the other weeks of the same series -->
                    <div v-if="series.length" class="rounded-xl border border-primary/25 bg-primary/5 p-4">
                        <p class="text-sm font-semibold">{{ t('booking.seriesTitle', { n: num(series.length + 1) }) }}</p>
                        <p class="mt-1 text-xs text-muted-foreground">{{ t('booking.seriesHint') }}</p>
                        <div class="mt-3 grid gap-2 sm:grid-cols-2">
                            <Link
                                v-for="sibling in series"
                                :key="sibling.code"
                                :href="route('bookings.show', sibling.code)"
                                class="flex items-center justify-between rounded-lg border bg-background px-3 py-2 text-xs transition-colors hover:border-primary/50"
                            >
                                <span dir="ltr">{{ dateTime(sibling.starts_at) }}</span>
                                <Badge variant="outline" class="text-[10px]">{{ sibling.status_label }}</Badge>
                            </Link>
                        </div>
                    </div>

                    <div class="flex gap-2">
                        <Button as-child class="flex-1">
                            <Link :href="route('home')">{{ t('booking.home') }}</Link>
                        </Button>
                        <Button as-child variant="outline" class="flex-1 gap-1">
                            <a :href="route('bookings.ics', appointment.code)" download>
                                <CalendarPlus class="size-4" />
                                {{ t('booking.addToCalendar') }}
                            </a>
                        </Button>
                        <Button v-if="gcalUrl" as-child variant="outline" class="flex-1 gap-1">
                            <a :href="gcalUrl" target="_blank" rel="noopener">
                                <CalendarPlus class="size-4" />
                                {{ t('booking.addToGoogleCalendar') }}
                            </a>
                        </Button>
                        <Button as-child variant="outline" class="flex-1">
                            <Link :href="`/b/${appointment.business.slug}`">{{ t('booking.newBooking') }}</Link>
                        </Button>
                        <!-- finished service: one click back to the same service
                             and staff member, wizard preselected -->
                        <Button v-if="appointment.status === 'completed'" as-child variant="outline" class="flex-1 gap-1">
                            <Link
                                :href="
                                    route('businesses.show', {
                                        business: appointment.business.slug,
                                        service_id: appointment.service_id,
                                        staff_id: appointment.staff_id ?? undefined,
                                    })
                                "
                            >
                                <RefreshCw class="size-4" />
                                {{ t('booking.rebook') }}
                            </Link>
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </section>
    </PublicLayout>
</template>

<style scoped>
/* The printed receipt is the code box alone — navigation, forms and
   actions stay out of the paper. */
@media print {
    body * {
        visibility: hidden;
    }

    .print-receipt,
    .print-receipt * {
        visibility: visible;
    }

    .print-receipt {
        position: absolute;
        top: 2rem;
        left: 50%;
        transform: translateX(-50%);
        border: 1px solid #cbd5e1;
    }
}
</style>
