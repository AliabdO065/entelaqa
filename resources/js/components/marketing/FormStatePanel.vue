<script setup lang="ts">
import { CircleAlert, CircleCheck } from '@lucide/vue';
defineProps<{ kind: 'success' | 'error'; title: string; description: string }>();
</script>
<template>
  <div
    tabindex="-1"
    :role="kind === 'error' ? 'alert' : 'status'"
    :class="[
      'rounded-2xl border p-5 outline-none',
      kind === 'success'
        ? 'border-success/30 bg-success-soft/60'
        : 'border-destructive/30 bg-danger-soft/60',
    ]"
  >
    <span
      :class="[
        'mb-3 flex size-10 items-center justify-center rounded-full',
        kind === 'success' ? 'bg-success-soft text-success' : 'bg-danger-soft text-destructive',
      ]"
      ><component
        :is="kind === 'success' ? CircleCheck : CircleAlert"
        class="size-5"
        aria-hidden="true"
    /></span>
    <h3 class="font-semibold">{{ title }}</h3>
    <p class="mt-2 text-sm leading-relaxed text-muted-foreground">{{ description }}</p>
    <div v-if="$slots.default" class="mt-5"><slot /></div>
  </div>
</template>
