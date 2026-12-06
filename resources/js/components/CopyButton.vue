<script setup lang="ts">
import { ref } from 'vue';
import { Copy, Check } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
const props = defineProps<{ value: string; absolute?: boolean }>();
const { t } = usePreferences();
const state = ref<'idle' | 'copied' | 'error'>('idle');
async function copy() {
  try {
    await navigator.clipboard.writeText(
      props.absolute ? new URL(props.value, window.location.origin).href : props.value,
    );
    state.value = 'copied';
  } catch {
    state.value = 'error';
  }
}
</script>
<template>
  <span class="inline-flex min-w-0 items-center gap-1">
    <button
      type="button"
      class="icon-button"
      :aria-label="t('stCopyValue')"
      :title="t('stCopyValue')"
      @click="copy"
    >
      <component :is="state === 'copied' ? Check : Copy" class="size-4" aria-hidden="true" />
    </button>
    <span role="status" class="text-xs text-muted-foreground">{{
      state === 'copied' ? t('stCopied') : state === 'error' ? t('stCopyFailure') : ''
    }}</span>
  </span>
</template>
