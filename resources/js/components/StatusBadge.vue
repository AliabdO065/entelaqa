<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';
const props = withDefaults(
  defineProps<{
    label: string;
    tone?: 'success' | 'warning' | 'neutral' | 'primary' | 'danger';
    class?: HTMLAttributes['class'];
  }>(),
  { tone: 'neutral', class: undefined },
);
const tones = {
  success: 'bg-success-soft text-success',
  warning: 'bg-warning-soft text-warning',
  neutral: 'bg-muted text-muted-foreground',
  primary: 'bg-primary-soft text-primary-ink',
  danger: 'bg-danger-soft text-destructive',
};
</script>
<template>
  <span
    :class="
      cn(
        'inline-flex w-fit items-center gap-1.5 rounded-md px-2.5 py-1 text-xs font-semibold',
        tones[tone],
        props.class,
      )
    "
    ><span class="size-1.5 rounded-full bg-current" aria-hidden="true" />{{ label }}</span
  >
</template>
