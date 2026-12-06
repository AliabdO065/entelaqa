<script setup lang="ts">
import { usePreferences } from '@/composables/usePreferences';
withDefaults(defineProps<{ rows?: number }>(), { rows: 3 });
const { t } = usePreferences();
</script>
<template>
  <div role="status" :aria-label="t('loading')" class="space-y-5">
    <span class="sr-only">{{ t('loading') }}</span>
    <div
      v-for="row in rows"
      :key="row"
      class="flex animate-pulse items-center gap-3 motion-reduce:animate-none"
      aria-hidden="true"
    >
      <span class="size-11 shrink-0 rounded-xl bg-muted" /><span class="flex-1 space-y-2"
        ><span class="block h-3 w-2/3 rounded bg-muted" /><span
          class="block h-2.5 w-1/3 rounded bg-muted"
      /></span>
    </div>
  </div>
</template>
