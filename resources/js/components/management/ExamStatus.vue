<script setup lang="ts">
import { usePreferences } from '@/composables/usePreferences';
import type { TranslationKey } from '@/i18n/dictionary';
defineProps<{ status: string }>();
const { t } = usePreferences();
const keys: Record<string, TranslationKey> = {
  draft: 'axDraft',
  scheduled: 'axScheduled',
  open: 'axOpenStatus',
  closed: 'axClosed',
  archived: 'axArchived',
  in_progress: 'axInProgress',
  submitted: 'axSubmitted',
  expired: 'axExpired',
  graded: 'axGraded',
};
</script>
<template>
  <span class="rounded-lg bg-muted px-3 py-1 text-xs font-medium">{{
    t(keys[status] ?? 'axStatus')
  }}</span>
</template>
