<script setup lang="ts">
import { computed } from 'vue';
import StatusBadge from '@/components/StatusBadge.vue';
import { usePreferences } from '@/composables/usePreferences';
import type { TranslationKey } from '@/i18n/dictionary';
const props = defineProps<{ status: string }>();
const { t } = usePreferences();
const statuses: Record<
  string,
  { key: TranslationKey; tone: 'success' | 'warning' | 'neutral' | 'primary' | 'danger' }
> = {
  active: { key: 'active', tone: 'success' },
  needsAttention: { key: 'needsAttention', tone: 'warning' },
  draft: { key: 'draft', tone: 'neutral' },
  upcoming: { key: 'upcoming', tone: 'primary' },
  completed: { key: 'completed', tone: 'success' },
  released: { key: 'wsReleased', tone: 'success' },
  unreleased: { key: 'wsUnreleased', tone: 'neutral' },
  present: { key: 'wsPresent', tone: 'success' },
  late: { key: 'wsLate', tone: 'warning' },
  absent: { key: 'wsAbsent', tone: 'danger' },
  excused: { key: 'wsExcused', tone: 'primary' },
  unmarked: { key: 'wsUnmarked', tone: 'neutral' },
};
const meta = computed(() => statuses[props.status] ?? statuses.draft!);
</script>
<template><StatusBadge :label="t(meta.key)" :tone="meta.tone" /></template>
