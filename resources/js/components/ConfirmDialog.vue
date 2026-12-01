<script setup lang="ts">
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { useLocale } from '@/composables/useLocale';

interface Props {
    open: boolean;
    title?: string;
    description?: string;
    confirmLabel?: string;
    cancelLabel?: string;
    destructive?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    title: '',
    description: '',
    confirmLabel: '',
    cancelLabel: '',
    destructive: true,
});

const emit = defineEmits<{
    'update:open': [value: boolean];
    confirm: [];
}>();

const { t } = useLocale();

function close(): void {
    emit('update:open', false);
}
</script>

<template>
    <Dialog :open="props.open" @update:open="close">
        <DialogContent class="sm:max-w-sm">
            <DialogHeader>
                <DialogTitle>{{ title || t('panel.common.confirmTitle') }}</DialogTitle>
                <DialogDescription v-if="description">{{ description }}</DialogDescription>
            </DialogHeader>

            <DialogFooter>
                <Button variant="outline" @click="close">{{ cancelLabel || t('panel.common.cancel') }}</Button>
                <Button :variant="destructive ? 'destructive' : 'default'" @click="emit('confirm')">
                    {{ confirmLabel || t('panel.common.confirm') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
