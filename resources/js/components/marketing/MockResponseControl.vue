<script setup lang="ts">
import { useId } from 'vue';
import { ChevronDown, FlaskConical } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
import type { MockOutcome } from '@/types/marketing';
withDefaults(defineProps<{ disabled?: boolean }>(), { disabled: false });
const value = defineModel<MockOutcome>({ default: 'success' });
const id = useId();
const { t } = usePreferences();
</script>
<template>
  <details class="group border-t text-muted-foreground" data-testid="preview-tools">
    <summary
      class="flex min-h-11 cursor-pointer list-none items-center gap-2 rounded-md py-2 text-xs focus-visible:outline-2 [&::-webkit-details-marker]:hidden"
    >
      <FlaskConical class="size-3.5 shrink-0" aria-hidden="true" /><span>{{
        t('publicPreviewTools')
      }}</span
      ><ChevronDown
        class="ms-auto size-4 shrink-0 transition-transform group-open:rotate-180 motion-reduce:transition-none"
        aria-hidden="true"
      />
    </summary>
    <div
      class="mt-2 flex flex-col justify-between gap-3 rounded-xl border border-dashed bg-background/60 p-3.5 sm:flex-row sm:items-center"
    >
      <div>
        <label :for="id" class="text-xs font-semibold">{{ t('publicOutcome') }}</label>
        <p :id="`${id}-hint`" class="mt-1 text-[11px] text-muted-foreground">
          {{ t('publicOutcomeHint') }}
        </p>
      </div>
      <select
        :id="id"
        v-model="value"
        :disabled="disabled"
        :aria-describedby="`${id}-hint`"
        class="field-input sm:w-40"
        data-testid="mock-outcome"
      >
        <option value="success">{{ t('publicSuccessOption') }}</option>
        <option value="error">{{ t('publicErrorOption') }}</option>
      </select>
    </div>
  </details>
</template>
