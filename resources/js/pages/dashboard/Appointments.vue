<script setup lang="ts">
import FlashMessages from '@/components/FlashMessages.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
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
import { bookingMobile } from '@/lib/bookingMobile';
import { AppointmentItem, BreadcrumbItem, Paginated } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { MoreHorizontal } from 'lucide-vue-next';
import { computed, reactive, ref, watch } from 'vue';

const props = defineProps<{
    appointments: Paginated<AppointmentItem>;
    filters: { status: string | null; date: string | null; staff_id: number | null };
    statuses: { value: string; label: string }[];
    desk: { name: string; slug: string; staff: { id: number; name: string }[]; services: { id: number; name: string }[] } | null;
    staff_options: { id: number; name: string }[];
}>();

const { t, num, dateTime, statusLabel } = useLocale();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('panel.dashboard.title'), href: '/dashboard' },
    { title: t('panel.appointments.title'), href: '/appointments' },
]);

const booking = useForm({
    front_desk: true,
    service_id: props.desk?.services[0]?.id ?? 0,
    staff_id: props.desk?.staff[0]?.id ?? 0,
    starts_at: '',
    customer_name: '',
    customer_phone: '',
});
const date = ref('');
const expanded = ref(false);
const loading = ref(false);
const error = ref(false);
const reload = ref(0);
const available = ref<{ starts_at: string }[]>([]);

watch([expanded, date, () => booking.service_id, () => booking.staff_id, reload], async (_, _previous, cleanup) => {
    booking.starts_at = '';
    available.value = [];
    loading.value = false;
    error.value = false;
    if (!expanded.value || !props.desk || !booking.staff_id || !booking.service_id) return;
    const controller = new AbortController();
    cleanup(() => controller.abort());
    loading.value = true;
    try {
        const url = route('businesses.slots', {
            business: props.desk.slug,
            service_id: booking.service_id,
            staff_id: booking.staff_id,
            ...(date.value ? { date: date.value } : { next_available: 1 }),
        });
        const response = await fetch(url, { signal: controller.signal, headers: { Accept: 'application/json' } });
        if (!response.ok) throw new Error('Slots unavailable');
        const data = await response.json();
        if (!controller.signal.aborted) available.value = data.slots;
    } catch {
        if (!controller.signal.aborted) error.value = true;
    } finally {
        if (!controller.signal.aborted) loading.value = false;
    }
});

function registerGuest(): void {
    if (!props.desk || !booking.starts_at || booking.processing) return;
    booking.customer_phone = bookingMobile(booking.customer_phone) ?? booking.customer_phone;
    booking.post(route('bookings.store', props.desk.slug), {
        onError: (errors) => {
            if (errors.starts_at) reload.value++;
        },
        onSuccess: () => {
            booking.reset();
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

            <details v-if="desk" class="rounded-xl border bg-background p-4" @toggle="expanded = ($event.target as HTMLDetailsElement).open">
                <summary class="cursor-pointer font-semibold">{{ t('desk.title') }} · {{ desk.name }}</summary>
                <p class="my-3 text-sm text-muted-foreground">{{ t('desk.info') }}</p>
                <form v-if="desk.services.length && desk.staff.length" class="grid gap-3 sm:grid-cols-2" @submit.prevent="registerGuest">
                    <label class="grid gap-1">
                        {{ t('booking.service') }}
                        <select v-model="booking.service_id" class="h-11 rounded-md border bg-background px-2">
                            <option v-for="s in desk.services" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>
                    </label>
                    <label class="grid gap-1">
                        {{ t('booking.staff') }}
                        <select v-model="booking.staff_id" class="h-11 rounded-md border bg-background px-2">
                            <option v-for="s in desk.staff" :key="s.id" :value="s.id">{{ s.name }}</option>
                        </select>
                    </label>
                    <label class="grid gap-1">
                        {{ t('desk.date') }}
                        <input v-model="date" class="h-11 rounded-md border bg-background px-2" type="date" />
                    </label>
                    <label class="grid gap-1">
                        {{ t('booking.time') }}
                        <select v-model="booking.starts_at" required class="h-11 rounded-md border bg-background px-2">
                            <option disabled value="">{{ loading ? '…' : available.length ? t('booking.time') : t('desk.empty') }}</option>
                            <option v-for="slot in available" :key="slot.starts_at" :value="slot.starts_at">{{ dateTime(slot.starts_at) }}</option>
                        </select>
                    </label>
                    <Button v-if="error" type="button" variant="outline" @click="reload++">{{ t('desk.retry') }}</Button>
                    <label class="grid gap-1">
                        {{ t('desk.name') }}
                        <input v-model.trim="booking.customer_name" required maxlength="100" class="h-11 rounded-md border px-2" autocomplete="off" />
                    </label>
                    <label class="grid gap-1">
                        {{ t('desk.phone') }}
                        <input v-model.trim="booking.customer_phone" type="tel" required dir="ltr" class="h-11 rounded-md border px-2" autocomplete="off" />
                    </label>
                    <p v-for="message in booking.errors" :key="message" role="alert" class="text-sm text-destructive">{{ message }}</p>
                    <Button class="min-h-11 sm:col-span-2" :disabled="!booking.starts_at || booking.processing">{{ t('desk.save') }}</Button>
                </form>
                <p v-else>{{ t('desk.setup') }}</p>
            </details>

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
