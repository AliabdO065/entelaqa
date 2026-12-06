<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';
const props = withDefaults(defineProps<{ compact?: boolean; class?: HTMLAttributes['class'] }>(), {
  compact: false,
  class: undefined,
});
</script>
<template>
  <div
    :class="
      cn(
        'relative isolate overflow-hidden',
        compact ? 'size-32' : 'aspect-square w-full max-w-64',
        props.class,
      )
    "
    aria-hidden="true"
    data-testid="orbit-illustration"
  >
    <div class="orbit" />
    <div class="orbit !rotate-[35deg]" />
    <div class="orbit !rotate-[95deg]" />
    <div class="absolute inset-[40%] rounded-full bg-emerald shadow-[0_0_55px_#10b98155]" />
    <div class="absolute start-[18%] top-[46%] size-3 rounded-full bg-[#B8B4FF]" />
    <div class="absolute end-[27%] top-[27%] size-2 rounded-full bg-[#B8B4FF]" />
    <div class="absolute end-[27%] bottom-[28%] size-2.5 rounded-full bg-white" />
    <span class="absolute start-[22%] top-[21%] text-xl font-light text-white/50">+</span
    ><span class="absolute end-[17%] bottom-[20%] text-xl font-light text-white/50">+</span>
  </div>
</template>
