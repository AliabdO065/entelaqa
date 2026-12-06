<script setup lang="ts">
withDefaults(
  defineProps<{ eyebrow: string; title: string; description?: string; centered?: boolean }>(),
  { description: '', centered: false },
);
</script>
<template>
  <div :class="['max-w-2xl', centered && 'mx-auto text-center']">
    <p class="eyebrow text-primary-ink">{{ eyebrow }}</p>
    <h2 class="mt-3 text-3xl leading-snug font-semibold tracking-tight sm:text-4xl">{{ title }}</h2>
    <p v-if="description" class="mt-4 text-sm leading-relaxed text-muted-foreground sm:text-base">
      {{ description }}
    </p>
  </div>
</template>
