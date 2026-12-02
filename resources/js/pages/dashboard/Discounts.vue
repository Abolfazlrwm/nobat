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
import { BreadcrumbItem, DiscountCodeItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/vue3';
import { Pencil, Plus, TicketPercent, Trash2 } from 'lucide-vue-next';
import { computed, ref } from 'vue';

defineProps<{
    business: { id: number; name: string };
    codes: DiscountCodeItem[];
}>();

const { t, num, price, isFa } = useLocale();

const breadcrumbs = computed<BreadcrumbItem[]>(() => [
    { title: t('panel.dashboard.title'), href: '/dashboard' },
    { title: t('panel.discounts.title'), href: '/discounts' },
]);

const showDialog = ref(false);
const editingCode = ref<DiscountCodeItem | null>(null);
const confirmTarget = ref<DiscountCodeItem | null>(null);

const form = useForm({
    code: '',
    type: 'percent',
    value: '10',
    min_amount: '',
    max_uses: '',
    per_user_limit: '',
    starts_at: '',
    expires_at: '',
    is_active: true as boolean,
});

/** The server sends Persian type/value labels; recompute them for the active locale. */
const typeLabel = (code: DiscountCodeItem): string =>
    isFa.value ? code.type_label : code.type === 'percent' ? t('panel.discounts.typePercent') : t('panel.discounts.typeFixed');

const valueLabel = (code: DiscountCodeItem): string =>
    isFa.value ? code.value_label : code.type === 'percent' ? `${num(code.value)}%` : price(code.value);

function openCreate(): void {
    editingCode.value = null;
    form.clearErrors();
    form.reset();
    showDialog.value = true;
}

function openEdit(code: DiscountCodeItem): void {
    editingCode.value = code;
    form.clearErrors();
    form.code = code.code;
    form.type = code.type;
    form.value = String(code.value);
    form.min_amount = code.min_amount ? String(code.min_amount) : '';
    form.max_uses = code.max_uses ? String(code.max_uses) : '';
    form.per_user_limit = code.per_user_limit ? String(code.per_user_limit) : '';
    form.starts_at = code.starts_at ?? '';
    form.expires_at = code.expires_at ?? '';
    form.is_active = code.is_active ?? true;
    showDialog.value = true;
}

function save(): void {
    form.transform((data) => ({
        code: data.code,
        type: data.type,
        value: Number(data.value),
        min_amount: data.min_amount === '' ? null : Number(data.min_amount),
        max_uses: data.max_uses === '' ? null : Number(data.max_uses),
        per_user_limit: data.per_user_limit === '' ? null : Number(data.per_user_limit),
        starts_at: data.starts_at === '' ? null : data.starts_at,
        expires_at: data.expires_at === '' ? null : data.expires_at,
        is_active: data.is_active,
    }));

    if (editingCode.value) {
        form.put(route('discounts.update', editingCode.value.id), {
            preserveScroll: true,
            onSuccess: () => (showDialog.value = false),
        });
    } else {
        form.post(route('discounts.store'), {
            preserveScroll: true,
            onSuccess: () => (showDialog.value = false),
        });
    }
}

function toggle(code: DiscountCodeItem): void {
    router.patch(route('discounts.toggle', code.id), {}, { preserveScroll: true });
}

function destroy(code: DiscountCodeItem): void {
    confirmTarget.value = code;
}

function confirmDestroy(): void {
    if (!confirmTarget.value) return;

    const code = confirmTarget.value;
    confirmTarget.value = null;

    router.delete(route('discounts.destroy', code.id), { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('panel.discounts.title')" />

    <AppLayout :breadcrumbs="breadcrumbs">
        <div class="flex-1 space-y-6 p-4 md:p-6">
            <FlashMessages />

            <div class="flex items-center justify-between">
                <div>
                    <h1 class="flex items-center gap-2 text-xl font-bold">
                        <TicketPercent class="size-5 text-primary" />
                        {{ t('panel.discounts.title') }}
                    </h1>
                    <p class="text-sm text-muted-foreground">{{ business.name }}</p>
                </div>

                <Button @click="openCreate">
                    <Plus class="size-4" />
                    {{ t('panel.discounts.new') }}
                </Button>
            </div>

            <div class="overflow-x-auto rounded-xl border bg-background">
                <table class="data-table w-full text-sm">
                    <thead class="border-b bg-muted/50 text-start text-xs text-muted-foreground">
                        <tr>
                            <th class="px-4 py-3 font-medium">{{ t('panel.discounts.thCode') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.discounts.thType') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.discounts.thValue') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.discounts.thMin') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.discounts.thUsed') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.discounts.thDeadline') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.common.status') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('panel.common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="code in codes" :key="code.id" class="border-b last:border-0">
                            <td class="px-4 py-3 font-mono font-bold" dir="ltr" :data-label="t('panel.discounts.thCode')">{{ code.code }}</td>
                            <td class="px-4 py-3" :data-label="t('panel.discounts.thType')">{{ typeLabel(code) }}</td>
                            <td class="px-4 py-3" dir="ltr" :data-label="t('panel.discounts.thValue')">{{ valueLabel(code) }}</td>
                            <td class="px-4 py-3" :data-label="t('panel.discounts.thMin')">{{ code.min_amount ? price(code.min_amount) : '—' }}</td>
                            <td class="px-4 py-3" :data-label="t('panel.discounts.thUsed')">
                                {{ num(code.used_count) }}
                                <span v-if="code.max_uses"> / {{ num(code.max_uses) }}</span>
                            </td>
                            <td class="px-4 py-3 text-xs text-muted-foreground" :data-label="t('panel.discounts.thDeadline')">
                                <span v-if="code.expires_at || code.starts_at" dir="ltr">
                                    {{ code.starts_at ?? '…' }} → {{ code.expires_at ?? '…' }}
                                </span>
                                <span v-else>{{ t('panel.discounts.noDeadline') }}</span>
                            </td>
                            <td class="px-4 py-3" :data-label="t('panel.common.status')">
                                <Badge :variant="code.is_active ? 'secondary' : 'outline'">
                                    {{ code.is_active ? t('panel.common.active') : t('panel.common.inactive') }}
                                </Badge>
                            </td>
                            <td class="px-4 py-3" :data-label="t('panel.common.actions')">
                                <div class="flex items-center gap-1">
                                    <Button variant="ghost" size="icon" :aria-label="t('panel.common.edit')" @click="openEdit(code)">
                                        <Pencil class="size-4" />
                                    </Button>
                                    <Button variant="ghost" size="sm" @click="toggle(code)">
                                        {{ code.is_active ? t('panel.common.inactive') : t('panel.discounts.activate') }}
                                    </Button>
                                    <Button variant="ghost" size="icon" :aria-label="t('panel.common.delete')" @click="destroy(code)">
                                        <Trash2 class="size-4 text-destructive" />
                                    </Button>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="codes.length === 0">
                            <td colspan="8" class="px-4 py-10 text-center text-muted-foreground">
                                {{ t('panel.discounts.empty') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <Dialog v-model:open="showDialog">
                <DialogContent class="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>{{ editingCode ? t('panel.discounts.editTitle') : t('panel.discounts.newTitle') }}</DialogTitle>
                        <DialogDescription>{{ t('panel.discounts.desc') }}</DialogDescription>
                    </DialogHeader>

                    <div class="space-y-4">
                        <div class="grid grid-cols-2 gap-3">
                            <div class="space-y-2">
                                <Label for="code">{{ t('panel.discounts.codeLabel') }}</Label>
                                <Input id="code" v-model="form.code" placeholder="WELCOME10" dir="ltr" class="font-mono" />
                                <InputError :message="form.errors.code" />
                            </div>
                            <div class="space-y-2">
                                <Label for="type">{{ t('panel.discounts.typeLabel') }}</Label>
                                <select id="type" v-model="form.type" class="h-9 w-full rounded-md border border-input bg-background px-3 text-sm">
                                    <option value="percent">{{ t('panel.discounts.typePercent') }}</option>
                                    <option value="fixed">{{ t('panel.discounts.fixedOption') }}</option>
                                </select>
                                <InputError :message="form.errors.type" />
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div class="space-y-2">
                                <Label for="value">{{
                                    form.type === 'percent' ? t('panel.discounts.valuePercent') : t('panel.discounts.valueFixed')
                                }}</Label>
                                <Input
                                    id="value"
                                    v-model="form.value"
                                    type="number"
                                    :min="form.type === 'percent' ? 1 : 1"
                                    :max="form.type === 'percent' ? 100 : undefined"
                                    dir="ltr"
                                />
                                <InputError :message="form.errors.value" />
                            </div>
                            <div class="space-y-2">
                                <Label for="min_amount">{{ t('panel.discounts.minAmount') }}</Label>
                                <Input
                                    id="min_amount"
                                    v-model="form.min_amount"
                                    type="number"
                                    min="0"
                                    dir="ltr"
                                    :placeholder="t('panel.common.optional')"
                                />
                                <InputError :message="form.errors.min_amount" />
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div class="space-y-2">
                                <Label for="max_uses">{{ t('panel.discounts.maxUses') }}</Label>
                                <Input
                                    id="max_uses"
                                    v-model="form.max_uses"
                                    type="number"
                                    min="1"
                                    dir="ltr"
                                    :placeholder="t('panel.common.optional')"
                                />
                                <InputError :message="form.errors.max_uses" />
                            </div>
                            <div class="space-y-2">
                                <Label for="per_user_limit">{{ t('panel.discounts.perUser') }}</Label>
                                <Input
                                    id="per_user_limit"
                                    v-model="form.per_user_limit"
                                    type="number"
                                    min="1"
                                    dir="ltr"
                                    :placeholder="t('panel.common.optional')"
                                />
                                <InputError :message="form.errors.per_user_limit" />
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div class="space-y-2">
                                <Label for="starts_at">{{ t('panel.discounts.startsAt') }}</Label>
                                <Input id="starts_at" v-model="form.starts_at" type="date" dir="ltr" />
                                <InputError :message="form.errors.starts_at" />
                            </div>
                            <div class="space-y-2">
                                <Label for="expires_at">{{ t('panel.discounts.expiresAt') }}</Label>
                                <Input id="expires_at" v-model="form.expires_at" type="date" dir="ltr" />
                                <InputError :message="form.errors.expires_at" />
                            </div>
                        </div>

                        <div class="flex items-center justify-between">
                            <Label for="active">{{ t('panel.discounts.isActive') }}</Label>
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
                :description="confirmTarget ? t('panel.common.confirmDeleteCode', { code: confirmTarget.code }) : ''"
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
