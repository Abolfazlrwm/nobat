<script setup lang="ts">
/**
 * A confirmation mark that settles in and draws its tick once. The
 * animation lives in app.css (.check-mark-*) and is skipped entirely for
 * visitors who prefer reduced motion.
 */
withDefaults(defineProps<{ size?: number }>(), { size: 56 });
</script>

<template>
    <svg :width="size" :height="size" viewBox="0 0 56 56" fill="none" aria-hidden="true" class="shrink-0">
        <circle class="check-mark-ring fill-primary/10 stroke-primary/30" cx="28" cy="28" r="26" stroke-width="1.5" />
        <path
            class="check-mark-tick stroke-primary"
            d="M17.5 28.5 24.5 35.5 38.5 20.5"
            stroke-width="3.5"
            stroke-linecap="round"
            stroke-linejoin="round"
            pathLength="1"
        />
    </svg>
</template>
