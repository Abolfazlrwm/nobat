<script setup lang="ts">
import FlashMessages from '@/components/FlashMessages.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import { BreadcrumbItem, WeekdayOption, WindowItem } from '@/types';
import { Head, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from 'lucide-vue-next';
import { computed, nextTick, ref, watch } from 'vue';

const props = defineProps<{
    business: { id: number; name: string };
    windows: WindowItem[];
    impact?: {
        version: string;
        count: number;
        visits: { id: number; date: string; staff_id: number; start: string; end: string }[];
    } | null;
    exceptions: DayRule[];
    staff: { id: number; name: string }[];
    weekdays: WeekdayOption[];
}>();

const { t, num, isFa, dateShort } = useLocale();
type DayRule = { date: string; kind: string; staff_id: number | null; starts_at: string | null; ends_at: string | null };
const days = useForm({ business_id: props.business.id, exceptions: props.exceptions.map((rule) => ({ ...rule })) });

const reviewed = ref<string | null>(null);
watch(() => days.exceptions, () => (reviewed.value = null), { deep: true });

function addRule(): void {
    days.exceptions.push({ date: '', kind: 'closed', staff_id: null, starts_at: null, ends_at: null });
}

function saveDays(): void {
    days.transform((data) => ({
        ...data,
        reviewed: reviewed.value,
        exceptions: data.exceptions.map((rule) => ({
            ...rule,
            staff_id: rule.kind === 'leave' ? rule.staff_id : null,
            starts_at: rule.kind === 'special' ? rule.starts_at : null,
            ends_at: rule.kind === 'special' ? rule.ends_at : null,
        })),
    })).post(route('working-hours.store'), {
        preserveScroll: true,
        onError: async () => {
            await nextTick();
            reviewed.value = props.impact?.version ?? null;
        },
        onSuccess: () => {
            reviewed.value = null;
            days.defaults();
        },
    });
}

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('panel.dashboard.title'), href: '/dashboard' },
    { title: t('panel.workingHours.title'), href: '/working-hours' },
]);

interface DraftWindow {
    /** Index signature keeps DraftWindow[] assignable to Inertia's FormDataType. */
    [key: string]: string;
    weekday: string;
    starts_at: string;
    ends_at: string;
}

const form = useForm<{ windows: DraftWindow[] }>({
    windows: props.windows.map((window) => ({
        weekday: String(window.weekday),
        starts_at: window.starts_at,
        ends_at: window.ends_at,
    })),
});

/** The server sends Persian weekday names; overlay the localized label. */
const weekdayLabel = (value: number, fallback: string): string => (isFa.value ? fallback : t(`panel.weekdays.${value}`));

function addWindow(): void {
    form.windows.push({ weekday: '0', starts_at: '09:00', ends_at: '17:00' });
}

function removeWindow(index: number): void {
    form.windows.splice(index, 1);
}

/** First server error for one draft row, so the message lands next to its row. */
function rowError(index: number): string | undefined {
    const errors = form.errors as Record<string, string | undefined>;

    return errors[`windows.${index}.weekday`] ?? errors[`windows.${index}.starts_at`] ?? errors[`windows.${index}.ends_at`];
}

function save(): void {
    form.post(route('working-hours.store'), { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('panel.workingHours.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex-1 space-y-6 p-4 md:p-6">
            <FlashMessages />

            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-bold">{{ t('panel.workingHours.title') }}</h1>
                    <p class="text-sm text-muted-foreground">{{ t('panel.workingHours.subtitle', { name: business.name }) }}</p>
                </div>

                <Button variant="outline" @click="addWindow">
                    <Plus class="size-4" />
                    {{ t('panel.workingHours.add') }}
                </Button>
            </div>

            <div class="rounded-xl border bg-background p-4">
                <p v-if="form.errors.windows" class="mb-3 text-sm text-red-600 dark:text-red-500">
                    {{ form.errors.windows }}
                </p>

                <div v-for="(draft, index) in form.windows" :key="index" class="mb-3">
                    <div class="flex items-center gap-3">
                        <select v-model="draft.weekday" class="h-9 rounded-md border border-input bg-background px-3 text-sm">
                            <option v-for="weekday in weekdays" :key="weekday.value" :value="String(weekday.value)">
                                {{ weekdayLabel(weekday.value, weekday.label) }}
                            </option>
                        </select>

                        <input
                            v-model="draft.starts_at"
                            type="time"
                            dir="ltr"
                            class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        />

                        <span class="text-sm text-muted-foreground">{{ t('panel.common.till') }}</span>

                        <input v-model="draft.ends_at" type="time" dir="ltr" class="h-9 rounded-md border border-input bg-background px-3 text-sm" />

                        <Button variant="ghost" size="icon" :aria-label="t('panel.common.delete')" @click="removeWindow(index)">
                            <Trash2 class="size-4 text-destructive" />
                        </Button>
                    </div>

                    <InputError :message="rowError(index)" />
                </div>

                <p v-if="form.windows.length === 0" class="py-8 text-center text-sm text-muted-foreground">
                    {{ t('panel.workingHours.emptyDraft') }}
                </p>

                <div class="mt-4 flex justify-end">
                    <Button :disabled="form.windows.length === 0 || form.processing" @click="save">
                        {{ t('panel.workingHours.save') }}
                    </Button>
                </div>
            </div>

            <form class="space-y-3 rounded-xl border bg-background p-4" @submit.prevent="saveDays">
                <h2 class="font-semibold">{{ t('dayRules.title') }}</h2>
                <p class="text-sm text-muted-foreground">{{ t('dayRules.help') }}</p>
                <div v-for="(rule, index) in days.exceptions" :key="index" class="flex flex-wrap items-center gap-2 border-t pt-3">
                    <input v-model="rule.date" required type="date" class="h-11 rounded-md border px-2" :aria-label="t('dayRules.date')" />
                    <span v-if="rule.date" class="text-sm">{{ dateShort(rule.date) }}</span>
                    <select v-model="rule.kind" class="h-11 rounded-md border bg-background px-2" :aria-label="t('dayRules.title')">
                        <option v-for="kind in ['closed', 'special', 'leave']" :key="kind" :value="kind">{{ t(`dayRules.${kind}`) }}</option>
                    </select>
                    <select v-if="rule.kind === 'leave'" v-model="rule.staff_id" required class="h-11 border" :aria-label="t('booking.staff')">
                        <option disabled :value="null">{{ t('booking.staff') }}</option>
                        <option v-for="person in staff" :key="person.id" :value="person.id">{{ person.name }}</option>
                    </select>
                    <template v-if="rule.kind === 'special'">
                        <input v-model="rule.starts_at" type="time" required class="h-11 border" :aria-label="t('dayRules.start')" />
                        <input v-model="rule.ends_at" type="time" required class="h-11 border" :aria-label="t('dayRules.end')" />
                    </template>
                    <Button type="button" variant="outline" @click="days.exceptions.splice(index, 1)">{{ t('panel.common.delete') }}</Button>
                </div>
                <p class="text-sm text-muted-foreground">{{ t('impact.note') }}</p>
                <section v-if="reviewed && impact" class="rounded-lg border border-amber-500 p-3 text-sm" aria-live="polite">
                    <h3 class="font-semibold">{{ t('impact.count', { n: num(impact.count) }) }}</h3>
                    <ul class="max-h-56 divide-y overflow-y-auto">
                        <li v-for="visit in impact.visits" :key="visit.id" class="flex flex-wrap gap-2 py-2">
                            <span>{{ dateShort(visit.date) }}</span>
                            <bdi dir="ltr">{{ num(visit.start) }} – {{ num(visit.end) }}</bdi>
                            <bdi>{{ staff.find((member) => member.id === visit.staff_id)?.name }}</bdi>
                        </li>
                    </ul>
                    <p v-if="impact.count > impact.visits.length">{{ t('impact.more') }}</p>
                </section>
                <p v-for="(error, key) in days.errors" :key="key" role="alert" class="text-sm text-destructive">{{ error }}</p>
                <div class="flex flex-wrap gap-2">
                    <Button type="button" variant="outline" :disabled="days.exceptions.length >= 120" @click="addRule">{{ t('dayRules.add') }}</Button>
                    <Button :disabled="!days.isDirty || days.processing">{{ t(reviewed ? 'impact.confirm' : 'dayRules.save') }}</Button>
                </div>
            </form>

            <div class="rounded-xl border bg-background p-4">
                <h2 class="mb-3 text-sm font-medium">{{ t('panel.workingHours.currentWindows') }}</h2>

                <div class="flex flex-wrap gap-2">
                    <span v-for="window in windows" :key="window.id" class="inline-flex items-center gap-2 rounded-full bg-muted px-3 py-1 text-xs">
                        {{ weekdayLabel(window.weekday, window.weekday_name) }}
                        <span dir="ltr">{{ num(window.starts_at) }} {{ t('panel.common.till') }} {{ num(window.ends_at) }}</span>
                    </span>
                </div>

                <p v-if="windows.length === 0" class="py-4 text-center text-sm text-muted-foreground">{{ t('panel.workingHours.empty') }}</p>
            </div>
        </div>
    </AppLayout>
</template>
