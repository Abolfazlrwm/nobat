<script setup lang="ts">
import { useAppearance } from '@/composables/useAppearance';
import { useLocale } from '@/composables/useLocale';
import { Monitor, Moon, Sun } from 'lucide-vue-next';

interface Props {
    class?: string;
}

const { class: containerClass = '' } = defineProps<Props>();

const { t } = useLocale();
const { appearance, updateAppearance } = useAppearance();

const tabs = [
    { value: 'light', Icon: Sun, labelKey: 'theme.light' },
    { value: 'dark', Icon: Moon, labelKey: 'theme.dark' },
    { value: 'system', Icon: Monitor, labelKey: 'theme.system' },
] as const;
</script>

<template>
    <div :class="['inline-flex gap-1 rounded-lg bg-muted p-1', containerClass]" role="group">
        <button
            v-for="{ value, Icon, labelKey } in tabs"
            :key="value"
            type="button"
            :aria-pressed="appearance === value"
            @click="updateAppearance(value)"
            :class="[
                'flex items-center rounded-md px-3.5 py-1.5 transition-colors',
                appearance === value ? 'bg-background shadow-xs' : 'text-muted-foreground hover:bg-accent hover:text-accent-foreground',
            ]"
        >
            <component :is="Icon" class="-ms-1 h-4 w-4" />
            <span class="ms-1.5 text-sm">{{ t(labelKey) }}</span>
        </button>
    </div>
</template>
