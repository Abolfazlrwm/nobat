<script setup lang="ts">
import { useLocale } from '@/composables/useLocale';
import { THEME_SWATCHES, useTheme, type Theme } from '@/composables/useTheme';
import { Check } from 'lucide-vue-next';

defineProps<{ compact?: boolean }>();

const { t } = useLocale();
const { theme, setTheme, themes } = useTheme();
</script>

<template>
    <!-- Native radios: arrow keys and screen readers work without extra code. -->
    <fieldset class="flex flex-wrap gap-2">
        <legend class="sr-only">{{ t('theme.palette') }}</legend>
        <label
            v-for="name in themes"
            :key="name"
            class="group relative flex cursor-pointer items-center gap-2 rounded-lg border bg-background text-sm transition-[border-color,box-shadow] has-[:checked]:border-primary has-[:checked]:ring-1 has-[:checked]:ring-primary has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
            :class="compact ? 'size-9 justify-center p-0' : 'py-2 ps-2 pe-3'"
            :title="t(`theme.colors.${name}`)"
        >
            <input
                type="radio"
                name="nobat-theme"
                class="sr-only"
                :value="name"
                :checked="theme === name"
                :aria-label="t(`theme.colors.${name}`)"
                @change="setTheme(name as Theme)"
            />
            <span
                class="relative grid size-5 place-items-center rounded-full shadow-[inset_0_0_0_1px_rgb(0_0_0/0.12)]"
                :style="{ backgroundColor: THEME_SWATCHES[name] }"
                aria-hidden="true"
            >
                <Check v-if="theme === name" class="size-3 text-white" stroke-width="3" />
            </span>
            <span v-if="!compact">{{ t(`theme.colors.${name}`) }}</span>
        </label>
    </fieldset>
</template>
