<script setup lang="ts">
import type { Component } from 'vue';
import { Button } from '@/components/ui/button';
withDefaults(defineProps<{ icon: Component; label: string; destructive?: boolean }>(), {
  destructive: false,
});
</script>
<template>
  <Button
    variant="ghost"
    size="icon"
    :aria-label="label"
    :title="label"
    :class="[
      'rounded-xl border border-transparent hover:border-border',
      destructive && 'text-destructive hover:bg-danger-soft hover:text-destructive',
    ]"
  >
    <component :is="icon" class="size-4" aria-hidden="true" />
  </Button>
</template>
