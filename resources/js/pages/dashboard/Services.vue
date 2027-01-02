<script setup lang="ts">
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import FlashMessages from '@/components/FlashMessages.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useLocale } from '@/composables/useLocale';
import AppLayout from '@/layouts/AppLayout.vue';
import { BreadcrumbItem, ServiceItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

const props = defineProps<{
    staff: { id: number; name: string; is_active: boolean }[];
    business: { id: number; name: string };
    services: ServiceItem[];
}>();

const { t, num, price } = useLocale();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('panel.dashboard.title'), href: '/dashboard' },
    { title: t('panel.services.title'), href: '/services' },
]);

const showDialog = ref(false);
const editingService = ref<ServiceItem | null>(null);
const confirmTarget = ref<ServiceItem | null>(null);

const form = useForm({
    name: '',
    duration_minutes: '30',
    price: '0',
    is_active: true as boolean,
    sort_order: '0',
    business_id: props.business.id,
    staff_ids: null as number[] | null,
});

function openCreate(): void {
    editingService.value = null;
    form.clearErrors();
    form.reset();
    showDialog.value = true;
}

function openEdit(service: ServiceItem): void {
    editingService.value = service;
    form.clearErrors();
    form.name = service.name;
    form.staff_ids = service.staff_ids?.filter((id) => props.staff.some((member) => member.id === id)) ?? null;
    form.duration_minutes = String(service.duration_minutes);
    form.price = String(service.price);
    form.is_active = service.is_active ?? true;
    form.sort_order = String(service.sort_order ?? 0);
    showDialog.value = true;
}

function save(): void {
    if (editingService.value) {
        form.put(route('services.update', editingService.value.id), {
            preserveScroll: true,
            onSuccess: () => (showDialog.value = false),
        });
    } else {
        form.post(route('services.store'), {
            preserveScroll: true,
            onSuccess: () => (showDialog.value = false),
        });
    }
}

function destroy(service: ServiceItem): void {
    confirmTarget.value = service;
}

function confirmDestroy(): void {
    if (!confirmTarget.value) return;

    const service = confirmTarget.value;
    confirmTarget.value = null;

    router.delete(route('services.destroy', service.id), { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('panel.services.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex-1 space-y-6 p-4 md:p-6">
            <FlashMessages />

            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-bold">{{ t('panel.services.title') }}</h1>
                    <p class="text-sm text-muted-foreground">{{ business.name }}</p>
                </div>

                <Button @click="openCreate">
                    <Plus class="size-4" />
                    {{ t('panel.services.new') }}
                </Button>
            </div>

            <div class="overflow-x-auto rounded-xl border bg-background">
                <table class="data-table w-full text-sm">
                    <thead class="border-b bg-muted/50 text-start text-xs text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">{{ t('panel.services.thName') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.services.thDuration') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.services.thPrice') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.common.status') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="service in services" :key="service.id" class="border-b last:border-0">
                            <td class="px-4 py-3 font-medium" :data-label="t('panel.services.thName')">{{ service.name }}</td>
                            <td class="px-4 py-3" :data-label="t('panel.services.thDuration')">
                                {{ t('panel.common.minutes', { n: num(service.duration_minutes) }) }}
                            </td>
                            <td class="px-4 py-3" :data-label="t('panel.services.thPrice')">{{ price(service.price) }}</td>
                            <td class="px-4 py-3" :data-label="t('panel.common.status')">
                                <Badge :variant="service.is_active ? 'secondary' : 'outline'">
                                    {{ service.is_active ? t('panel.common.active') : t('panel.common.inactive') }}
                                </Badge>
                            </td>
                            <td class="px-4 py-3" :data-label="t('panel.common.actions')">
                                <div class="flex items-center gap-1">
                                    <Button variant="ghost" size="icon" :aria-label="t('panel.common.edit')" @click="openEdit(service)">
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button variant="ghost" size="icon" :aria-label="t('panel.common.delete')" @click="destroy(service)">
                                        <Trash2 class="size-4 text-destructive" />
                                    </Button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="services.length === 0">
                            <td colspan="5" class="px-4 py-10 text-center text-muted-foreground">{{ t('panel.services.empty') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Dialog v-model:open="showDialog">
                <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{{ editingService ? t('panel.services.editTitle') : t('panel.services.newTitle') }}</DialogTitle>
                        <DialogDescription>{{ t('panel.services.desc') }}</DialogDescription>
                    </DialogHeader>

                    <div class="space-y-4">
                        <div class="space-y-2">
                            <Label for="name">{{ t('panel.services.name') }}</Label>
                            <Input id="name" v-model="form.name" :placeholder="t('panel.services.namePlaceholder')" />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div class="space-y-2">
                                <Label for="duration">{{ t('panel.services.duration') }}</Label>
                                <Input id="duration" v-model="form.duration_minutes" type="number" min="5" max="480" dir="ltr" />
                                <InputError :message="form.errors.duration_minutes" />
                            </div>
                            <div class="space-y-2">
                                <Label for="price">{{ t('panel.services.price') }}</Label>
                                <Input id="price" v-model="form.price" type="number" min="0" dir="ltr" />
                                <InputError :message="form.errors.price" />
                            </div>
                        </div>

                        <fieldset class="space-y-2 rounded-lg border p-3">
                            <legend class="px-1 text-sm font-medium">{{ t('assignment.title') }}</legend>
                            <label class="flex min-h-11 items-center gap-2 text-sm">
                                <input
                                    type="checkbox"
                                    :checked="form.staff_ids === null"
                                    @change="form.staff_ids = form.staff_ids === null ? [] : null"
                                />
                                {{ t('assignment.all') }}
                            </label>
                            <div v-if="form.staff_ids !== null" class="max-h-44 overflow-y-auto">
                                <label v-for="member in staff" :key="member.id" class="flex min-h-11 items-center gap-2 text-sm">
                                    <input v-model="form.staff_ids" type="checkbox" :value="member.id" />
                                    {{ member.name }}
                                    <span v-if="!member.is_active">{{ t('panel.common.inactive') }}</span>
                                </label>
                                <p v-if="!form.staff_ids.length" class="text-sm text-muted-foreground">{{ t('assignment.unavailable') }}</p>
                            </div>
                            <InputError :message="form.errors.staff_ids" />
                        </fieldset>

                        <div class="flex items-center justify-between">
                            <Label for="active">{{ t('panel.services.isActive') }}</Label>
                            <Checkbox
                                id="active"
                                :checked="form.is_active"
                                @update:checked="(checked: boolean | 'indeterminate') => (form.is_active = checked === true)"
                            />
                        </div>
                    </div>

                    <DialogFooter>
                        <Button variant="outline" @click="showDialog = false">{{ t('panel.common.cancel') }}</Button>
                        <Button :disabled="form.processing" @click="save">{{ t('panel.common.save') }}</Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>

            <ConfirmDialog
                :open="confirmTarget !== null"
                :title="t('panel.common.confirmTitle')"
                :description="confirmTarget ? t('panel.common.confirmDelete', { name: confirmTarget.name }) : ''"
                :confirm-label="t('panel.common.delete')"
                @update:open="
                    (open: boolean) => {
                        if (!open) confirmTarget = null;
                    }
                "
                @confirm="confirmDestroy"
            />
        </div>
    </AppLayout>
</template>
