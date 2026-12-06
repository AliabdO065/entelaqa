<script setup lang="ts">
import { usePreferences } from '@/composables/usePreferences';
import type { TranslationKey } from '@/i18n/dictionary';
defineProps<{ value: string }>();
const { t } = usePreferences();
const labels: Record<string, TranslationKey> = {
  todo: 'tkTodo',
  in_progress: 'tkInProgress',
  done: 'tkDone',
  low: 'tkLow',
  normal: 'tkNormal',
  high: 'tkHigh',
  draft: 'tkDraft',
  published: 'tkPublished',
  archived: 'tkArchived',
};
</script>
<template>
  <span
    :class="[
      'inline-flex rounded-lg px-2 py-1 text-xs font-medium',
      value === 'done'
        ? 'bg-success-soft text-success'
        : value === 'high'
          ? 'bg-warning-soft text-warning'
          : 'bg-muted text-muted-foreground',
    ]"
    >{{ t(labels[value] ?? 'tkStatus') }}</span
  >
</template>
