<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import PreviewOverlay from '@/components/workspace/PreviewOverlay.vue';
import { Button } from '@/components/ui/button';
import { usePreferences } from '@/composables/usePreferences';
const props = withDefaults(
  defineProps<{ title: string; description: string; returnTo: string; busy?: boolean }>(),
  { busy: false },
);
const open = ref(true);
const { t } = usePreferences();
function close(value: boolean) {
  if (value || props.busy) return;
  open.value = false;
  router.visit(props.returnTo, { preserveScroll: true });
}
</script>
<template>
  <PreviewOverlay :open="open" :title="title" :description="description" wide @update:open="close">
    <slot />
    <template #footer>
      <div class="flex flex-wrap items-center justify-between gap-3">
        <Button type="button" variant="outline" :disabled="busy" @click="close(false)">{{
          t('close')
        }}</Button>
        <div v-if="$slots.actions" class="flex flex-wrap gap-2"><slot name="actions" /></div>
      </div>
    </template>
  </PreviewOverlay>
</template>
