<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Copy, KeyRound } from '@lucide/vue';
import PreviewOverlay from './PreviewOverlay.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
defineProps<{ name: string }>();
const open = defineModel<boolean>('open', { default: false });
const { t } = usePreferences();
const sample = ref('');
const copied = ref(false);
const copyFailed = ref(false);
watch(open, () => {
  sample.value = '';
  copied.value = false;
  copyFailed.value = false;
});
async function reveal() {
  const bytes = crypto.getRandomValues(new Uint8Array(6));
  sample.value =
    'DEMO-' +
    Array.from(bytes, (b) => b.toString(16).padStart(2, '0'))
      .join('')
      .toUpperCase();
  await nextTick();
  document.getElementById('sample-credential')?.focus();
}
async function copy() {
  try {
    await navigator.clipboard.writeText(sample.value);
    copied.value = true;
  } catch {
    copyFailed.value = true;
  }
}
onBeforeUnmount(() => {
  sample.value = '';
});
</script>
<template>
  <PreviewOverlay
    v-model:open="open"
    :title="t(sample ? 'wsCredentialTitle' : 'wsResetTitle')"
    :description="t(sample ? 'wsCredentialCopy' : 'wsResetCopy')"
    ><div class="flex items-center gap-3 rounded-xl bg-muted p-4">
      <KeyRound class="size-5 text-primary-ink" aria-hidden="true" />
      <p class="text-sm font-semibold">{{ name }}</p>
    </div>
    <div v-if="sample" class="mt-6 space-y-4">
      <label for="sample-credential" class="text-sm font-medium">{{ t('wsSamplePassword') }}</label
      ><input
        id="sample-credential"
        :value="sample"
        readonly
        dir="ltr"
        class="field-input text-center font-mono tracking-wide"
        autocomplete="off"
        data-testid="sample-credential"
      />
      <p class="text-xs text-muted-foreground">{{ t('wsCredentialCleared') }}</p>
      <Button type="button" variant="outline" @click="copy"
        ><Copy class="size-4" aria-hidden="true" />{{ t(copied ? 'wsCopied' : 'wsCopy') }}</Button
      >
      <p v-if="copyFailed" role="status" class="text-xs text-warning">{{ t('wsCopyFailed') }}</p>
    </div>
    <Button v-else class="mt-6 w-full" @click="reveal">{{ t('wsResetConfirm') }}</Button
    ><template #footer
      ><Button variant="outline" class="w-full" @click="open = false">{{
        t('wsClose')
      }}</Button></template
    ></PreviewOverlay
  >
</template>
