<script setup lang="ts">
import { FlaskConical } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
const { t } = usePreferences();
</script>
<template>
  <div
    class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-primary/15 bg-primary-soft/45 px-4 py-3"
  >
    <span class="flex items-center gap-2 text-xs font-semibold text-primary-ink"
      ><FlaskConical class="size-4" aria-hidden="true" />{{ t('demo') }}</span
    >
    <p class="max-w-2xl text-xs leading-relaxed text-muted-foreground">{{ t('wsFictional') }}</p>
  </div>
</template>
