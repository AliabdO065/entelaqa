<script setup lang="ts">
import type { Component } from 'vue';
import { ArrowUpRight } from '@lucide/vue';
withDefaults(
  defineProps<{
    label: string;
    value: string;
    hint?: string;
    icon: Component;
    trend?: boolean;
    compact?: boolean;
    tone?: 'primary' | 'success' | 'warning' | 'neutral';
  }>(),
  { tone: 'primary', trend: false, hint: '', compact: false },
);
const tones = {
  primary: 'bg-primary-soft text-primary-ink',
  success: 'bg-success-soft text-success',
  warning: 'bg-warning-soft text-warning',
  neutral: 'bg-muted text-muted-foreground',
};
</script>
<template>
  <article :class="['panel min-w-0', compact ? 'p-4 sm:p-5' : 'p-5 sm:p-6']">
    <div class="flex items-start justify-between gap-2">
      <p class="min-w-0 text-sm font-medium text-muted-foreground">{{ label }}</p>
      <span
        :class="[
          compact
            ? 'hidden size-9 shrink-0 items-center justify-center rounded-xl xl:flex'
            : 'flex size-10 shrink-0 items-center justify-center rounded-xl',
          tones[tone],
        ]"
        ><component :is="icon" class="size-[19px]" aria-hidden="true"
      /></span>
    </div>
    <p
      :class="[
        'mt-2 font-semibold tracking-tight tabular-nums',
        compact ? 'text-2xl sm:text-3xl' : 'text-3xl sm:text-[2rem]',
      ]"
    >
      <bdi dir="ltr" class="numeric-value">{{ value }}</bdi>
    </p>
    <p
      v-if="hint"
      :class="[
        'mt-3 flex items-center gap-1 text-xs',
        trend ? 'text-success' : 'text-muted-foreground',
      ]"
    >
      <ArrowUpRight v-if="trend" class="size-3.5" aria-hidden="true" />{{ hint }}
    </p>
  </article>
</template>
