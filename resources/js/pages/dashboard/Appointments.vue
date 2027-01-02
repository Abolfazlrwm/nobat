<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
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
import { AppointmentItem, BreadcrumbItem, Paginated } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { MoreHorizontal } from 'lucide-vue-next';
import { computed, reactive } from 'vue';

const props = defineProps<{
    reception: {
        id: number;
        name: string;
        staff: string | null;
        service: string | null;
        time: string;
        arrival: string | null;
        start: string | null;
    }[] | null;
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

const filters = reactive({
    status: props.filters.status ?? '',
    date: props.filters.date ?? '',
    staff_id: props.filters.staff_id ? String(props.filters.staff_id) : '',
});

const queueState = reactive({ busy: false, error: '' });

function moveVisit(id: number, action: 'arrive' | 'start' | 'complete'): void {
    if (queueState.busy) return;
    queueState.busy = true;
    queueState.error = '';
    const data: Record<string, string> = action === 'complete' ? { status: 'completed' } : { reception: action };
    router.patch(route('appointments.status', id), data, {
        preserveScroll: true,
        onError: (errors) => {
            queueState.error = errors.reception ?? errors.status ?? '';
        },
        onFinish: () => {
            queueState.busy = false;
        },
    });
}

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

const absence = reactive<{ target: AppointmentItem | null; error: string }>({ target: null, error: '' });

function setStatus(appointment: AppointmentItem, status: string): void {
    absence.error = '';
    if (status === 'no_show') {
        absence.target = appointment;
        return;
    }
    router.patch(route('appointments.status', appointment.id), { status }, { preserveScroll: true });
}

function confirmAbsence(): void {
    if (!absence.target) return;
    const id = absence.target.id;
    absence.target = null;
    router.patch(
        route('appointments.status', id),
        { status: 'no_show' },
        {
            preserveScroll: true,
            onError: (errors) => {
                absence.error = errors.status ?? t('absence.rule');
            },
        },
    );
}
</script>

<template>
    <Head :title="t('panel.appointments.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex-1 space-y-6 p-4 md:p-6">
            <FlashMessages />

            <section v-if="reception" class="rounded-xl border bg-background p-4" aria-labelledby="reception-title">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="reception-title" class="font-semibold">{{ t('reception.title') }} · {{ num(reception.length) }}</h2>
                    <Button variant="outline" :disabled="queueState.busy" @click="router.reload({ only: ['reception'] })">
                        {{ t('reception.refresh') }}
                    </Button>
                </div>
                <p v-if="queueState.error" role="alert" class="mt-2 text-sm text-destructive">{{ queueState.error }}</p>
                <p v-if="!reception.length" class="mt-2 text-sm text-muted-foreground">{{ t('reception.empty') }}</p>
                <ul class="max-h-[55dvh] divide-y overflow-y-auto">
                    <li v-for="visit in reception" :key="visit.id" class="flex flex-wrap items-center gap-3 py-3 text-sm">
                        <bdi class="font-mono font-medium">{{ num(visit.time) }}</bdi>
                        <div class="min-w-36 flex-1">
                            <p class="font-medium">
                                <bdi>{{ visit.name }}</bdi>
                            </p>
                            <p class="text-muted-foreground">{{ visit.service }} · {{ visit.staff }}</p>
                            <p v-if="visit.start" class="font-medium text-primary">{{ t('reception.serving', { time: num(visit.start) }) }}</p>
                            <p v-else-if="visit.arrival" class="font-medium">{{ t('reception.waiting', { time: num(visit.arrival) }) }}</p>
                        </div>
                        <Button
                            class="min-h-11 w-full sm:w-auto"
                            :disabled="queueState.busy"
                            @click="moveVisit(visit.id, visit.start ? 'complete' : visit.arrival ? 'start' : 'arrive')"
                        >
                            {{ t(visit.start ? 'reception.end' : visit.arrival ? 'reception.start' : 'reception.arrive') }}
                        </Button>
                    </li>
                </ul>
            </section>

            <ConfirmDialog
                :open="absence.target !== null"
                :title="t('absence.title')"
                :description="absence.target ? t('absence.prompt', { name: absence.target.customer_name, time: dateTime(absence.target.starts_at) }) : ''"
                :confirm-label="t('absence.confirm')"
                @update:open="absence.target = null"
                @confirm="confirmAbsence"
            />
            <p v-if="absence.error" role="alert" class="text-sm text-destructive">{{ absence.error }}</p>
            <p class="text-sm text-muted-foreground">{{ t('absence.rule') }}</p>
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
                                            :disabled="status.value === appointment.status || (status.value === 'no_show' && !appointment.can_mark_absent)"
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
