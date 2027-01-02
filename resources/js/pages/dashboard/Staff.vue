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
import { BreadcrumbItem, StaffItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

defineProps<{
    business: { id: number; name: string; slug: string; is_active: boolean };
    staff: StaffItem[];
}>();

const { t } = useLocale();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('panel.dashboard.title'), href: '/dashboard' },
    { title: t('panel.staff.title'), href: '/staff' },
]);

const showDialog = ref(false);
const editingStaff = ref<StaffItem | null>(null);
const confirmTarget = ref<StaffItem | null>(null);

const form = useForm({
    name: '',
    specialty: '',
    is_active: true as boolean,
});

function openCreate(): void {
    editingStaff.value = null;
    form.clearErrors();
    form.reset();
    showDialog.value = true;
}

function openEdit(member: StaffItem): void {
    editingStaff.value = member;
    form.clearErrors();
    form.name = member.name;
    form.specialty = member.specialty ?? '';
    form.is_active = member.is_active ?? true;
    showDialog.value = true;
}

function save(): void {
    if (editingStaff.value) {
        form.put(route('staff.update', editingStaff.value.id), {
            preserveScroll: true,
            onSuccess: () => (showDialog.value = false),
        });
    } else {
        form.post(route('staff.store'), {
            preserveScroll: true,
            onSuccess: () => (showDialog.value = false),
        });
    }
}

function destroy(member: StaffItem): void {
    confirmTarget.value = member;
}

function confirmDestroy(): void {
    if (!confirmTarget.value) return;

    const member = confirmTarget.value;
    confirmTarget.value = null;

    router.delete(route('staff.destroy', member.id), { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('panel.staff.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex-1 space-y-6 p-4 md:p-6">
            <FlashMessages />

            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-xl font-bold">{{ t('panel.staff.title') }}</h1>
                    <p class="text-sm text-muted-foreground">{{ business.name }}</p>
                </div>

                <Button @click="openCreate">
                    <Plus class="size-4" />
                    {{ t('panel.staff.new') }}
                </Button>
            </div>

            <div class="overflow-x-auto rounded-xl border bg-background">
                <table class="data-table w-full text-sm">
                    <thead class="border-b bg-muted/50 text-start text-xs text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">{{ t('panel.staff.thName') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.staff.thSpecialty') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.staff.thAccount') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.common.status') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="member in staff" :key="member.id" class="border-b last:border-0">
                            <td class="px-4 py-3 font-medium" :data-label="t('panel.staff.thName')">
                                {{ member.name }}
                                <a
                                    v-if="business.is_active && member.is_active"
                                    :href="route('businesses.show', { business: business.slug, specialist: member.id })"
                                    class="block py-2 text-primary underline"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    {{ t('specialist.link', { name: member.name }) }}
                                </a>
                            </td>
                            <td class="px-4 py-3" :data-label="t('panel.staff.thSpecialty')">{{ member.specialty ?? '—' }}</td>
                            <td class="px-4 py-3" :data-label="t('panel.staff.thAccount')">
                                <Badge v-if="member.has_account" variant="secondary">{{ t('panel.common.has') }}</Badge>
                                <span v-else class="text-muted-foreground">—</span>
                            </td>
                            <td class="px-4 py-3" :data-label="t('panel.common.status')">
                                <Badge :variant="member.is_active ? 'secondary' : 'outline'">
                                    {{ member.is_active ? t('panel.common.active') : t('panel.common.inactive') }}
                                </Badge>
                            </td>
                            <td class="px-4 py-3" :data-label="t('panel.common.actions')">
                                <div class="flex items-center gap-1">
                                    <Button variant="ghost" size="icon" :aria-label="t('panel.common.edit')" @click="openEdit(member)">
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button variant="ghost" size="icon" :aria-label="t('panel.common.delete')" @click="destroy(member)">
                                        <Trash2 class="size-4 text-destructive" />
                                    </Button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="staff.length === 0">
                            <td colspan="5" class="px-4 py-10 text-center text-muted-foreground">{{ t('panel.staff.empty') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Dialog v-model:open="showDialog">
                <DialogContent class="sm:max-w-md">
                    <DialogHeader>
                        <DialogTitle>{{ editingStaff ? t('panel.staff.editTitle') : t('panel.staff.newTitle') }}</DialogTitle>
                        <DialogDescription>{{ t('panel.staff.desc') }}</DialogDescription>
                    </DialogHeader>

                    <div class="space-y-4">
                        <div class="space-y-2">
                            <Label for="name">{{ t('panel.staff.name') }}</Label>
                            <Input id="name" v-model="form.name" :placeholder="t('panel.staff.namePlaceholder')" />
                            <InputError :message="form.errors.name" />
                        </div>

                        <div class="space-y-2">
                            <Label for="specialty">{{ t('panel.staff.specialty') }}</Label>
                            <Input id="specialty" v-model="form.specialty" :placeholder="t('panel.staff.specialtyPlaceholder')" />
                            <InputError :message="form.errors.specialty" />
                        </div>

                        <div class="flex items-center justify-between">
                            <Label for="active">{{ t('panel.staff.isActive') }}</Label>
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
                :description="confirmTarget ? t('panel.common.confirmDeleteName', { name: confirmTarget.name }) : ''"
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
