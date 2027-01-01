<script setup lang="ts">
import FlashMessages from '@/components/FlashMessages.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import WeekChart from '@/components/WeekChart.vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import type { AppointmentItem, BreadcrumbItem, BusinessSummary, ChartPoint, StatCardData } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { CalendarClock, Hourglass, RefreshCw } from 'lucide-vue-next';
import { computed, ref } from 'vue';

type Visit = Omit<AppointmentItem, 'customer_phone'>;

const props = defineProps<{
    stats: StatCardData;
    as_of: string;
    next_confirmed: Visit | null;
    today_appointments: Visit[];
    upcoming: Visit[];
    chart: ChartPoint[];
    businesses: BusinessSummary[];
    business_id: number | null;
}>();

const { t, num, price, dateShort, weekdayShort, statusLabel } = useLocale();
const breadcrumbs = computed<BreadcrumbItem[]>(() => [{ title: t('panel.dashboard.title'), href: '/dashboard' }]);
const today = computed(() => props.as_of.slice(0, 10));
const refreshing = ref(false);
const pendingToday = computed(() => props.today_appointments.filter((visit) => visit.status === 'pending').length);
const agenda = computed(() => [
    { key: 'today', title: t('panel.dashboard.todayTitle'), visits: props.today_appointments, empty: t('panel.dashboard.emptyToday') },
    { key: 'future', title: t('panel.dashboard.upcomingTitle'), visits: props.upcoming, empty: t('panel.dashboard.emptyUpcoming') },
]);

function clock(timestamp: string): string {
    return num(timestamp.slice(11, 16));
}

function appointments(date?: string, status?: string): string {
    return route('appointments.index', { business_id: props.business_id ?? undefined, date, status });
}

function changeBusiness(businessId: number): void {
    router.get(route('dashboard'), { business_id: businessId || undefined }, { preserveState: true });
}

function refresh(): void {
    refreshing.value = true;
    router.reload({
        onFinish: () => {
            refreshing.value = false;
        },
    });
}
</script>

<template>
    <Head :title="t('panel.dashboard.title')" />
    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="min-w-0 flex-1 space-y-5 p-4 md:p-6">
            <FlashMessages />
            <header class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-bold">{{ t('panel.dashboard.title') }}</h1>
                    <p class="mt-1 text-sm text-muted-foreground">{{ weekdayShort(today) }} · {{ dateShort(today) }}</p>
                </div>
                <div class="flex max-w-full flex-wrap items-center gap-2">
                    <select
                        v-if="businesses.length"
                        :aria-label="t('panel.dashboard.chooseBusiness')"
                        :value="business_id ?? ''"
                        class="h-11 max-w-full rounded-md border bg-background px-3 text-sm"
                        @change="changeBusiness(Number(($event.target as HTMLSelectElement).value))"
                    >
                        <option value="">{{ t('panel.dashboard.allBusinesses') }}</option>
                        <option v-for="business in businesses" :key="business.id" :value="business.id">{{ business.name }}</option>
                    </select>
                    <Button variant="outline" class="h-11" :disabled="refreshing" @click="refresh">
                        <RefreshCw aria-hidden="true" :class="{ 'animate-spin motion-reduce:animate-none': refreshing }" />
                        {{ t('panel.dashboard.refresh') }}
                        <bdi class="text-xs text-muted-foreground tabular-nums">{{ clock(as_of) }}</bdi>
                    </Button>
                </div>
            </header>

            <div class="grid gap-4 lg:grid-cols-2">
                <section class="min-w-0 rounded-2xl border border-primary/20 bg-primary/5 p-5">
                    <h2 class="flex items-center gap-2 text-sm font-semibold text-primary">
                        <CalendarClock class="size-5" aria-hidden="true" />
                        {{ t('panel.dashboard.nextConfirmed') }}
                    </h2>
                    <template v-if="next_confirmed">
                        <div class="mt-4 flex flex-wrap items-baseline gap-3">
                            <time :datetime="next_confirmed.starts_at" class="text-3xl font-bold tabular-nums" dir="ltr">
                                {{ clock(next_confirmed.starts_at) }}
                            </time>
                            <span class="text-sm font-medium">{{ dateShort(next_confirmed.starts_at) }}</span>
                        </div>
                        <p class="mt-3 font-semibold wrap-anywhere"><bdi>{{ next_confirmed.customer_name }}</bdi></p>
                        <p class="mt-1 text-sm leading-6 wrap-anywhere text-muted-foreground">
                            {{ [next_confirmed.service_name, next_confirmed.staff_name, next_confirmed.business_name].filter(Boolean).join(' · ') }}
                        </p>
                    </template>
                    <p v-else class="mt-5 text-sm text-muted-foreground">{{ t('panel.dashboard.noConfirmed') }}</p>
                </section>

                <section class="min-w-0 rounded-2xl border bg-card p-5">
                    <h2 class="flex items-center gap-2 text-sm font-semibold">
                        <Hourglass class="size-5 text-primary" aria-hidden="true" />
                        {{ t('panel.dashboard.statPending') }}
                    </h2>
                    <p class="mt-4 flex flex-wrap items-baseline gap-3">
                        <strong class="text-3xl tabular-nums">{{ num(stats.pending_count) }}</strong>
                        <span class="text-sm text-muted-foreground">{{ t('panel.dashboard.pendingToday', { n: num(pendingToday) }) }}</span>
                    </p>
                    <div class="mt-4 flex flex-wrap gap-2">
                        <Button v-if="stats.pending_count" as-child class="h-11">
                            <Link :href="appointments(undefined, 'pending')">{{ t('panel.dashboard.review') }}</Link>
                        </Button>
                        <Button as-child variant="outline" class="h-11">
                            <Link :href="appointments(today)">{{ t('panel.dashboard.openToday') }}</Link>
                        </Button>
                    </div>
                </section>
            </div>

            <div class="grid items-start gap-4 lg:grid-cols-2">
                <section v-for="list in agenda" :key="list.key" class="min-w-0 rounded-2xl border bg-card">
                    <h2 class="flex items-center justify-between gap-2 border-b px-4 py-3 font-semibold">
                        {{ list.title }}
                        <span class="rounded-full bg-muted px-3 py-1 text-sm tabular-nums">{{ num(list.visits.length) }}</span>
                    </h2>
                    <ul v-if="list.visits.length" class="divide-y">
                        <li v-for="visit in list.visits" :key="visit.id">
                            <Link
                                :href="appointments(visit.starts_at.slice(0, 10), visit.status)"
                                class="flex items-center gap-3 p-4 text-sm hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring"
                            >
                                <time :datetime="visit.starts_at" class="shrink-0 font-semibold tabular-nums">
                                    <bdi>{{ clock(visit.starts_at) }}</bdi>
                                    <span v-if="list.key === 'future'" class="mt-1 block text-xs font-normal text-muted-foreground">
                                        {{ dateShort(visit.starts_at) }}
                                    </span>
                                </time>
                                <div class="min-w-0 flex-1">
                                    <p class="font-medium wrap-anywhere"><bdi>{{ visit.customer_name }}</bdi></p>
                                    <p class="mt-1 text-xs leading-5 wrap-anywhere text-muted-foreground">
                                        {{ [visit.service_name, visit.staff_name, visit.business_name].filter(Boolean).join(' · ') }}
                                    </p>
                                    <StatusBadge :status="visit.status" :label="statusLabel(visit.status, visit.status_label)" class="mt-2" />
                                </div>
                            </Link>
                        </li>
                    </ul>
                    <p v-else class="p-6 text-center text-sm text-muted-foreground">{{ list.empty }}</p>
                </section>
            </div>

            <dl class="grid gap-4 rounded-2xl border bg-card p-5 sm:grid-cols-2">
                <div>
                    <dt class="text-sm text-muted-foreground">{{ t('panel.dashboard.statWeek') }}</dt>
                    <dd class="mt-1 text-xl font-bold tabular-nums">{{ num(stats.week_count) }}</dd>
                </div>
                <div>
                    <dt class="text-sm text-muted-foreground">{{ t('panel.dashboard.statRevenue') }}</dt>
                    <dd class="mt-1 text-xl font-bold tabular-nums">{{ price(stats.month_revenue) }}</dd>
                </div>
            </dl>
            <WeekChart :points="chart" />
        </div>
    </AppLayout>
</template>
