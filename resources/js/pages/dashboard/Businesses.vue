<script setup lang="ts">
import FlashMessages from '@/components/FlashMessages.vue';
import ReceptionQr from '@/components/ReceptionQr.vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { Button } from '@/components/ui/button';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import { AdminBusiness, BreadcrumbItem } from '@/types';
import { Head, router } from '@inertiajs/vue3';
import { Power, QrCode } from 'lucide-vue-next';
import { computed, ref } from 'vue';

defineProps<{
    businesses: AdminBusiness[];
    categories?: { value: string; label: string }[];
}>();

const { t, num } = useLocale();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('panel.dashboard.title'), href: '/dashboard' },
    { title: t('panel.businesses.title'), href: '/businesses' },
]);

const qrBusiness = ref<AdminBusiness | null>(null);
const qrOpen = ref(false);

function showQr(business: AdminBusiness): void {
    qrBusiness.value = business;
    qrOpen.value = true;
}

function toggle(business: AdminBusiness): void {
    router.patch(route('businesses.toggle', business.id), {}, { preserveScroll: true });
}

function setCategory(business: AdminBusiness, event: Event): void {
    router.patch(
        route('businesses.category', business.id),
        {
            category: (event.target as HTMLSelectElement).value,
        },
        { preserveScroll: true },
    );
}
</script>

<template>
    <Head :title="t('panel.businesses.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex-1 space-y-6 p-4 md:p-6">
            <FlashMessages />

            <div>
                <h1 class="text-xl font-bold">{{ t('panel.businesses.title') }}</h1>
                <p class="text-sm text-muted-foreground">{{ t('panel.businesses.subtitle') }}</p>
            </div>

            <div class="overflow-x-auto rounded-xl border bg-background">
                <table class="data-table w-full text-sm">
                    <thead class="border-b bg-muted/50 text-start text-xs text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">{{ t('panel.businesses.thName') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.businesses.thManager') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.businesses.thCategory') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.businesses.thServices') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.businesses.thStaff') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.businesses.thAppointments') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.common.status') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="business in businesses" :key="business.id" class="border-b last:border-0">
                            <td class="px-4 py-3" :data-label="t('panel.businesses.thName')">
                                <div class="font-medium">{{ business.name }}</div>
                                <div class="text-xs text-muted-foreground" dir="ltr">{{ business.slug }}</div>
                            </td>
                            <td class="px-4 py-3" :data-label="t('panel.businesses.thManager')">
                                <div>{{ business.owner_name }}</div>
                                <div class="text-xs text-muted-foreground" dir="ltr">{{ business.owner_email }}</div>
                            </td>
                            <td class="px-4 py-3" :data-label="t('panel.businesses.thCategory')">
                                <select
                                    :value="business.category ?? ''"
                                    class="rounded-lg border bg-background px-2 py-1.5 text-xs"
                                    :aria-label="t('panel.businesses.thCategory')"
                                    @change="setCategory(business, $event)"
                                >
                                    <option value="" disabled>{{ t('panel.businesses.pickCategory') }}</option>
                                    <option v-for="category in categories ?? []" :key="category.value" :value="category.value">
                                        {{ category.label }}
                                    </option>
                                </select>
                            </td>
                            <td class="px-4 py-3" :data-label="t('panel.businesses.thServices')">{{ num(business.services_count) }}</td>
                            <td class="px-4 py-3" :data-label="t('panel.businesses.thStaff')">{{ num(business.staff_count) }}</td>
                            <td class="px-4 py-3" :data-label="t('panel.businesses.thAppointments')">{{ num(business.appointments_count) }}</td>
                            <td class="px-4 py-3" :data-label="t('panel.common.status')">
                                <StatusBadge
                                    :status="business.is_active ? 'confirmed' : 'cancelled'"
                                    :label="business.is_active ? t('panel.common.active') : t('panel.common.inactive')"
                                />
                            </td>
                            <td class="px-4 py-3" :data-label="t('panel.common.actions')">
                                <div class="flex flex-wrap items-center gap-2">
                                    <Button variant="outline" size="sm" @click="showQr(business)">
                                        <QrCode class="me-1 size-4" />
                                        {{ t('panel.qr.open') }}
                                    </Button>
                                    <Button :variant="business.is_active ? 'outline' : 'default'" size="sm" @click="toggle(business)">
                                        <Power class="size-4" />
                                        {{ business.is_active ? t('panel.businesses.deactivate') : t('panel.businesses.activate') }}
                                    </Button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="businesses.length === 0">
                            <td colspan="8" class="px-4 py-10 text-center text-muted-foreground">{{ t('panel.businesses.empty') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <ReceptionQr v-model:open="qrOpen" :business-name="qrBusiness?.name ?? ''" :slug="qrBusiness?.slug ?? ''" />
        </div>
    </AppLayout>
</template>
