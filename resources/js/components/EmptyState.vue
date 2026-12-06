<script setup lang="ts">
import { Sprout } from '@lucide/vue';
withDefaults(defineProps<{ title: string; description: string; heading?: 'h1' | 'h2' | 'h3' }>(), {
  heading: 'h3',
});
</script>
<template>
  <div class="flex flex-col items-center px-5 py-12 text-center">
    <span
      class="mb-4 flex size-14 items-center justify-center rounded-2xl bg-primary-soft text-primary-ink"
      ><Sprout class="size-6" aria-hidden="true"
    /></span>
    <component :is="heading" class="font-semibold">{{ title }}</component>
    <p class="mt-2 max-w-xs text-sm text-muted-foreground">{{ description }}</p>
    <div v-if="$slots.default" class="mt-5"><slot /></div>
  </div>
</template>
