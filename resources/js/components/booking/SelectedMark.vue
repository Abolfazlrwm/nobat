<script setup lang="ts">
/**
 * The corner tick on a selectable wizard card. It scales in when the card
 * is chosen; the card itself carries aria-pressed, so this is decorative.
 */
import { Check } from 'lucide-vue-next';

defineProps<{ on: boolean }>();
</script>

<template>
    <span
        aria-hidden="true"
        class="absolute inset-e-3 top-3 flex size-5 items-center justify-center rounded-full bg-primary text-primary-foreground transition-[scale,opacity] duration-200 ease-out motion-reduce:transition-none"
        :class="on ? 'scale-100 opacity-100' : 'scale-50 opacity-0'"
    >
        <Check class="size-3" :stroke-width="3" />
    </span>
</template>
