<script setup lang="ts">
import FlashMessages from '@/components/FlashMessages.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import { AppointmentItem, BreadcrumbItem, Paginated } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { MoreHorizontal } from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps<{
    appointments: Paginated<AppointmentItem>;
    filters: { status: string | null; date: string | null; staff_id: number | null };
    statuses: { value: string; label: string }[];
    staff_options: { id: number; name: string }[];
}>();

const { t, num, dateTime, statusLabel } = useLocale();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('panel.dashboard.title'), href: '/dashboard' },
    { title: t('panel.appointments.title'), href: '/appointments' },
]);

const offerVisit = ref<AppointmentItem | null>(null);
const day = ref('');
const times = ref<{ starts_at: string; label: string }[]>([]);
const fetching = ref(false);
const proposal = useForm({ proposed_at: null as string | null });

watch([offerVisit, day], async ([visit, date], previous, cleanup) => {
    if (previous[0]?.id !== visit?.id && date) {
        day.value = '';
        return;
    }
    times.value = [];
    fetching.value = false;
    proposal.clearErrors();
    proposal.reset();
    if (!visit?.offer || !date) return;
    const controller = new AbortController();
    cleanup(() => controller.abort());
    const { business, service_id, staff_id } = visit.offer;
    fetching.value = true;
    try {
        const url = route('businesses.slots', { business, service_id, staff_id, date });
        const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
        if (!response.ok) throw new Error('Unavailable');
        const data = await response.json();
        if (!controller.signal.aborted) times.value = data.slots ?? [];
    } catch {
        if (!controller.signal.aborted) proposal.setError('proposed_at', t('offer.failed'));
    } finally {
        if (!controller.signal.aborted) fetching.value = false;
    }
});

function sendOffer(time: string | null): void {
    if (!offerVisit.value || proposal.processing) return;
    proposal.proposed_at = time;
    proposal.patch(route('appointments.propose', offerVisit.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            offerVisit.value = null;
            day.value = '';
        },
    });
}

const filters = reactive({
    status: props.filters.status ?? '',
    date: props.filters.date ?? '',
    staff_id: props.filters.staff_id ? String(props.filters.staff_id) : '',
});

function applyFilters(): void {
    router.get(
        route('appointments.index'),
        {
            status: filters.status || undefined,
            date: filters.date || undefined,
            staff_id: filters.staff_id || undefined,
        },
        { preserveState: true },
    );
}

function setStatus(appointment: AppointmentItem, status: string): void {
    router.patch(route('appointments.status', appointment.id), { status }, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('panel.appointments.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex-1 space-y-6 p-4 md:p-6">
            <FlashMessages />

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-xl font-bold">{{ t('panel.appointments.title') }}</h1>
                    <p class="text-sm text-muted-foreground">{{ t('panel.appointments.subtitle') }}</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select v-model="filters.status" class="h-9 rounded-md border border-input bg-background px-3 text-sm" @change="applyFilters">
                        <option value="">{{ t('panel.appointments.allStatuses') }}</option>
                        <option v-for="status in statuses" :key="status.value" :value="status.value">
                            {{ statusLabel(status.value, status.label) }}
                        </option>
                    </select>

                    <select v-model="filters.staff_id" class="h-9 rounded-md border border-input bg-background px-3 text-sm" @change="applyFilters">
                        <option value="">{{ t('panel.appointments.allStaff') }}</option>
                        <option v-for="staff in staff_options" :key="staff.id" :value="String(staff.id)">
                            {{ staff.name }}
                        </option>
                    </select>

                    <input
                        v-model="filters.date"
                        type="date"
                        dir="ltr"
                        class="h-9 rounded-md border border-input bg-background px-3 text-sm"
                        @change="applyFilters"
                    />
                </div>
            </div>

            <div class="overflow-x-auto rounded-xl border bg-background">
                <table class="data-table w-full text-sm">
                    <thead class="border-b bg-muted/50 text-start text-xs text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">{{ t('panel.appointments.customer') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.appointments.service') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.appointments.staff') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.appointments.time') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.appointments.status') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.appointments.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="appointment in appointments.data" :key="appointment.id" class="border-b last:border-0">
                            <td class="px-4 py-3" :data-label="t('panel.appointments.customer')">
                                <div class="font-medium">{{ appointment.customer_name }}</div>
                                <div class="text-xs text-muted-foreground" dir="ltr">{{ num(appointment.customer_phone) }}</div>
                            </td>
                            <td class="px-4 py-3" :data-label="t('panel.appointments.service')">{{ appointment.service_name }}</td>
                            <td class="px-4 py-3" :data-label="t('panel.appointments.staff')">{{ appointment.staff_name }}</td>
                            <td class="px-4 py-3 text-xs" dir="ltr" :data-label="t('panel.appointments.time')">
                                {{ dateTime(appointment.starts_at) }}
                            </td>
                            <td class="px-4 py-3" :data-label="t('panel.appointments.status')">
                                <StatusBadge :status="appointment.status" :label="statusLabel(appointment.status, appointment.status_label)" />
                            </td>
                            <td class="px-4 py-3" :data-label="t('panel.appointments.actions')">
                                <Button v-if="appointment.offer" variant="outline" class="min-h-11" @click="offerVisit = appointment">
                                    {{ t(appointment.offer.time ? 'offer.change' : 'offer.title') }}
                                </Button>
                                <DropdownMenu>
                                    <DropdownMenuTrigger as-child>
                                        <Button variant="ghost" size="icon" :aria-label="t('panel.appointments.actions')">
                                            <MoreHorizontal class="size-4" />
                                        </Button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent align="start">
                                        <DropdownMenuLabel>{{ t('panel.appointments.changeStatus') }}</DropdownMenuLabel>
                                        <DropdownMenuSeparator />
                                        <DropdownMenuItem
                                            v-for="status in statuses"
                                            :key="status.value"
                                            :disabled="status.value === appointment.status"
                                            @click="setStatus(appointment, status.value)"
                                        >
                                            {{ statusLabel(status.value, status.label) }}
                                        </DropdownMenuItem>
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </td>
                        </tr>

                        <tr v-if="appointments.data.length === 0">
                            <td colspan="6" class="px-4 py-10 text-center text-muted-foreground">{{ t('panel.appointments.empty') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Dialog :open="offerVisit !== null" @update:open="offerVisit = null">
                <DialogContent class="max-h-[90dvh] overflow-y-auto">
                    <DialogHeader>
                        <DialogTitle>{{ t('offer.title') }}</DialogTitle>
                        <DialogDescription>{{ t('offer.hint') }}</DialogDescription>
                    </DialogHeader>
                    <p v-if="offerVisit">{{ offerVisit.service_name }} · {{ dateTime(offerVisit.starts_at) }}</p>
                    <div v-if="offerVisit?.offer?.time" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border p-3">
                        <bdi>{{ dateTime(offerVisit.offer.time) }}</bdi>
                        <Button variant="outline" :disabled="proposal.processing" @click="sendOffer(null)">{{ t('offer.withdraw') }}</Button>
                    </div>
                    <label class="grid gap-2 text-sm">
                        {{ t('offer.day') }}
                        <input v-model="day" type="date" class="min-h-11 rounded-md border bg-background p-2" />
                    </label>
                    <p v-if="fetching" role="status">{{ t('booking.rescheduleSlotsLoading') }}</p>
                    <p v-else-if="day && !times.length && !proposal.errors.proposed_at" role="status">{{ t('offer.empty') }}</p>
                    <div class="grid grid-cols-3 gap-2">
                        <Button
                            v-for="time in times"
                            :key="time.starts_at"
                            :variant="time.starts_at === proposal.proposed_at ? 'default' : 'outline'"
                            :aria-pressed="time.starts_at === proposal.proposed_at"
                            class="min-h-11"
                            @click="proposal.proposed_at = time.starts_at"
                        >
                            {{ num(time.label) }}
                        </Button>
                    </div>
                    <p v-if="proposal.errors.proposed_at" role="alert">{{ proposal.errors.proposed_at }}</p>
                    <Button :disabled="!proposal.proposed_at || proposal.processing || fetching" class="min-h-11" @click="sendOffer(proposal.proposed_at)">
                        {{ t('offer.send') }}
                    </Button>
                </DialogContent>
            </Dialog>

            <div v-if="appointments.last_page > 1" class="flex items-center justify-center gap-1">
                <Button
                    v-for="(link, index) in appointments.links"
                    :key="index"
                    :variant="link.active ? 'default' : 'outline'"
                    size="sm"
                    :disabled="!link.url"
                    @click="router.get(link.url ?? '', {}, { preserveState: true })"
                >
                    <span v-html="link.label" />
                </Button>
            </div>
        </div>
    </AppLayout>
</template>
