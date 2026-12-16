<script setup lang="ts">
import { inject, provide, ref, watch } from 'vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { X } from '@lucide/vue';
import {
  DialogRoot,
  DialogPortal,
  DialogOverlay,
  DialogContent,
  DialogTitle,
  DialogDescription,
  DialogClose,
} from 'reka-ui';
import { usePreferences } from '@/composables/usePreferences';
import { dialogDepth } from '@/lib/dialog';
withDefaults(defineProps<{ title: string; description?: string; wide?: boolean }>(), {
  description: '',
  wide: false,
});
const depth = inject(dialogDepth, 0);
provide(dialogDepth, depth + 1);
const open = defineModel<boolean>('open', { default: false });
const { t, direction } = usePreferences();
let invoker: HTMLElement | null = null;
const dirty = ref(false),
  discardOpen = ref(false),
  body = ref<HTMLElement | null>(null);
function markDirty(event: Event) {
  if (event.target instanceof HTMLElement && event.target.closest('form')) dirty.value = true;
}
function requestOpen(value: boolean) {
  if (!value && dirty.value && body.value?.querySelector('form')) {
    discardOpen.value = true;
    return;
  }
  open.value = value;
}
function discard() {
  dirty.value = false;
  discardOpen.value = false;
  open.value = false;
}
watch(
  open,
  (value) => {
    dirty.value = false;
    discardOpen.value = false;
    if (value)
      invoker = document.activeElement instanceof HTMLElement ? document.activeElement : null;
  },
  { flush: 'sync' },
);
function restore(event: Event) {
  event.preventDefault();
  if (invoker?.isConnected) invoker.focus();
}
</script>
<template>
  <DialogRoot :open="open" @update:open="requestOpen"
    ><DialogPortal
      ><DialogOverlay
        :style="{ zIndex: 40 + depth * 20 }"
        class="fixed inset-0 bg-navy/60 backdrop-blur-sm" /><DialogContent
        :dir="direction"
        :style="{ zIndex: 50 + depth * 20 }"
        data-testid="management-dialog"
        :class="[
          'fixed start-1/2 top-1/2 flex max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] -translate-y-1/2 flex-col rounded-2xl border bg-card shadow-overlay ltr:-translate-x-1/2 rtl:translate-x-1/2',
          wide ? 'max-w-3xl' : 'max-w-lg',
        ]"
        @close-auto-focus="restore"
        ><div class="flex shrink-0 items-start justify-between gap-4 border-b px-5 py-5 sm:px-7">
          <div>
            <DialogTitle class="text-xl font-semibold">{{ title }}</DialogTitle
            ><DialogDescription class="mt-2 text-xs leading-relaxed text-muted-foreground">{{
              description || t('wsNothingSaved')
            }}</DialogDescription>
          </div>
          <DialogClose class="icon-button -me-2 -mt-2" :aria-label="t('closeDialog')"
            ><X class="size-5"
          /></DialogClose>
        </div>
        <div
          ref="body"
          class="min-h-0 overflow-y-auto overscroll-contain px-5 py-6 sm:px-7"
          @input="markDirty"
          @change="markDirty"
        >
          <slot />
        </div>
        <div v-if="$slots.footer" class="shrink-0 border-t px-5 py-4 sm:px-7">
          <slot name="footer" />
        </div>
        <ConfirmDialog
          v-model:open="discardOpen"
          :title="t('unsavedTitle')"
          :description="t('unsavedCopy')"
          :confirm-label="t('unsavedDiscard')"
          destructive
          @confirm="discard" /></DialogContent></DialogPortal
  ></DialogRoot>
</template>
