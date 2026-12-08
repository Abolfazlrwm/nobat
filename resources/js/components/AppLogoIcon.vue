<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

interface Props {
    className?: HTMLAttributes['class'];
}

defineProps<Props>();
</script>

<template>
    <!-- Shamseh: the eight-pointed star of Persian tilework, with an open
         centre — the slot a booking fills. -->
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 40 40" :class="className" v-bind="$attrs" aria-hidden="true">
        <path
            fill="currentColor"
            fill-rule="evenodd"
            d="M20.00 1.50 L23.89 10.60 L33.08 6.92 L29.40 16.11 L38.50 20.00 L29.40 23.89 L33.08 33.08 L23.89 29.40 L20.00 38.50 L16.11 29.40 L6.92 33.08 L10.60 23.89 L1.50 20.00 L10.60 16.11 L6.92 6.92 L16.11 10.60 Z M20 16.86a3.15 3.15 0 1 1 0 6.29a3.15 3.15 0 1 1 0 -6.29Z"
        />
    </svg>
</template>
