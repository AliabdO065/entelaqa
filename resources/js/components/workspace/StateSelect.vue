<script setup lang="ts">
import { useId } from 'vue';
import { usePreferences } from '@/composables/usePreferences';
import type { ViewState } from '@/types/workspace';
const state = defineModel<ViewState>({ default: 'ready' });
const id = useId();
const { t } = usePreferences();
</script>
<template>
  <label
    :for="id"
    class="flex flex-col gap-2 text-xs text-muted-foreground sm:flex-row sm:items-center"
    ><span>{{ t('wsDisplayState') }}</span
    ><select :id="id" v-model="state" class="field-input sm:w-40">
      <option value="ready">{{ t('wsReady') }}</option>
      <option value="empty">{{ t('wsEmpty') }}</option>
      <option value="loading">{{ t('wsLoading') }}</option>
      <option value="error">{{ t('wsError') }}</option>
      <option value="forbidden">{{ t('wsForbidden') }}</option>
    </select></label
  >
</template>
