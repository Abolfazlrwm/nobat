<script setup lang="ts">
import ThemePicker from '@/components/ThemePicker.vue';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { useAppearance } from '@/composables/useAppearance';
import { useLocale } from '@/composables/useLocale';
import { Monitor, Moon, Palette, Sun } from 'lucide-vue-next';

const { t } = useLocale();
const { appearance, updateAppearance } = useAppearance();

const modes = [
    { value: 'light', Icon: Sun },
    { value: 'dark', Icon: Moon },
    { value: 'system', Icon: Monitor },
] as const;
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <Button variant="ghost" size="icon" class="size-8" :aria-label="t('theme.menu')" :title="t('theme.menu')">
                <Palette class="size-4" />
            </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-64 p-3">
            <DropdownMenuLabel class="px-0 pt-0 text-xs font-medium text-muted-foreground">{{ t('theme.mode') }}</DropdownMenuLabel>
            <div class="grid grid-cols-3 gap-1 rounded-lg bg-muted p-1" role="group" :aria-label="t('theme.mode')">
                <button
                    v-for="{ value, Icon } in modes"
                    :key="value"
                    type="button"
                    :aria-pressed="appearance === value"
                    class="flex items-center justify-center gap-1.5 rounded-md py-1.5 text-xs transition-colors"
                    :class="appearance === value ? 'bg-background font-medium shadow-xs' : 'text-muted-foreground hover:text-foreground'"
                    @click="updateAppearance(value)"
                >
                    <component :is="Icon" class="size-3.5" />
                    {{ t(`theme.${value}`) }}
                </button>
            </div>
            <DropdownMenuSeparator class="-mx-3 my-3" />
            <DropdownMenuLabel class="px-0 pt-0 text-xs font-medium text-muted-foreground">{{ t('theme.palette') }}</DropdownMenuLabel>
            <ThemePicker compact />
        </DropdownMenuContent>
    </DropdownMenu>
</template>
