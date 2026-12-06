<script setup lang="ts">
defineProps<{ title: string; description?: string; eyebrow?: string }>();
</script>
<template>
  <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
    <div class="min-w-0">
      <p v-if="eyebrow" class="mb-2 text-sm font-medium text-muted-foreground">{{ eyebrow }}</p>
      <h1 class="text-[1.7rem] leading-snug font-semibold tracking-tight sm:text-[2rem]">
        {{ title }}
      </h1>
      <p v-if="description" class="mt-2 max-w-2xl text-sm leading-relaxed text-muted-foreground">
        {{ description }}
      </p>
    </div>
    <div
      v-if="$slots.default"
      class="flex min-w-0 max-w-full shrink-0 flex-wrap items-center gap-2"
    >
      <slot />
    </div>
  </div>
</template>
