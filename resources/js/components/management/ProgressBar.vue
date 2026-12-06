<script setup lang="ts">
defineProps<{ value: number; max: number; label: string }>();
</script>
<template>
  <div
    role="progressbar"
    :aria-label="label"
    :aria-valuenow="value"
    :aria-valuemin="0"
    :aria-valuemax="max || 1"
    class="h-2 overflow-hidden rounded-full bg-muted"
  >
    <div
      class="h-full rounded-full bg-primary transition-[width] motion-reduce:transition-none"
      :style="{ width: `${max > 0 ? Math.min(100, Math.max(0, (value / max) * 100)) : 0}%` }"
    />
  </div>
</template>
