<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue';
import { CircleAlert, LockKeyhole } from '@lucide/vue';
import EmptyState from '@/components/EmptyState.vue';
import LoadingSkeleton from '@/components/LoadingSkeleton.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
import type { ViewState } from '@/types/workspace';
const state = defineModel<ViewState>({ default: 'ready' });
const { t } = usePreferences();
const retrying = ref(false);
let timer: number | undefined;
function retry() {
  retrying.value = true;
  timer = window.setTimeout(() => {
    retrying.value = false;
    state.value = 'ready';
  }, 600);
}
onBeforeUnmount(() => {
  if (timer !== undefined) clearTimeout(timer);
});
</script>
<template>
  <div v-if="state === 'ready' && !retrying"><slot /></div>
  <div v-else-if="state === 'loading' || retrying" class="panel space-y-6 p-7" aria-busy="true">
    <p class="text-xs text-muted-foreground">{{ t('wsLoadingCopy') }}</p>
    <LoadingSkeleton :rows="4" />
  </div>
  <div v-else-if="state === 'empty'" class="panel">
    <EmptyState :title="t('wsEmptyTitle')" :description="t('wsEmptyCopy')"
      ><Button variant="outline" @click="state = 'ready'">{{
        t('wsReturnContent')
      }}</Button></EmptyState
    >
  </div>
  <div v-else class="panel flex flex-col items-center px-6 py-14 text-center">
    <span
      :class="[
        'mb-5 flex size-14 items-center justify-center rounded-2xl',
        state === 'forbidden'
          ? 'bg-primary-soft text-primary-ink'
          : 'bg-danger-soft text-destructive',
      ]"
      ><LockKeyhole v-if="state === 'forbidden'" class="size-6" aria-hidden="true" /><CircleAlert
        v-else
        class="size-6"
        aria-hidden="true"
    /></span>
    <h2 class="text-xl font-semibold">
      {{ t(state === 'forbidden' ? 'wsForbiddenTitle' : 'wsErrorTitle') }}
    </h2>
    <p class="mt-3 max-w-md text-sm leading-relaxed text-muted-foreground">
      {{ t(state === 'forbidden' ? 'wsForbiddenCopy' : 'wsErrorCopy') }}
    </p>
    <Button
      class="mt-6"
      variant="outline"
      @click="state === 'error' ? retry() : (state = 'ready')"
      >{{ t(state === 'error' ? 'wsRetry' : 'wsReturnContent') }}</Button
    >
  </div>
</template>
