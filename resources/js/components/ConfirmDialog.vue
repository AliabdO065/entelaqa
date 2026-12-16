<script setup lang="ts">
import {
  AlertDialogRoot,
  AlertDialogPortal,
  AlertDialogOverlay,
  AlertDialogContent,
  AlertDialogTitle,
  AlertDialogDescription,
  AlertDialogCancel,
  AlertDialogAction,
} from 'reka-ui';
import { Button } from '@/components/ui/button';
import { inject, watch } from 'vue';
import { dialogDepth } from '@/lib/dialog';
import { usePreferences } from '@/composables/usePreferences';
withDefaults(
  defineProps<{
    title: string;
    description: string;
    confirmLabel?: string;
    destructive?: boolean;
  }>(),
  { confirmLabel: '', destructive: false },
);
const open = defineModel<boolean>('open', { default: false });
const depth = inject(dialogDepth, 0);
let returnFocus: HTMLElement | null = null;
watch(
  open,
  (value) => {
    if (value)
      returnFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
  },
  { flush: 'sync' },
);
function restoreFocus(event: Event) {
  event.preventDefault();
  if (returnFocus?.isConnected) returnFocus.focus();
}
defineEmits<{ confirm: [] }>();
const { t, direction } = usePreferences();
</script>
<template>
  <AlertDialogRoot v-model:open="open"
    ><AlertDialogPortal
      ><AlertDialogOverlay
        :style="{ zIndex: 40 + depth * 20 }"
        class="fixed inset-0 bg-navy/60 backdrop-blur-sm"
      /><AlertDialogContent
        :dir="direction"
        :style="{ zIndex: 50 + depth * 20 }"
        class="fixed start-1/2 top-1/2 w-[calc(100%-2rem)] max-w-md -translate-y-1/2 rounded-2xl border bg-card p-6 shadow-overlay ltr:-translate-x-1/2 rtl:translate-x-1/2"
        @close-auto-focus="restoreFocus"
        ><AlertDialogTitle class="text-xl font-semibold">{{ title }}</AlertDialogTitle
        ><AlertDialogDescription class="mt-3 text-sm leading-relaxed text-muted-foreground">{{
          description
        }}</AlertDialogDescription>
        <div class="mt-7 flex flex-wrap justify-end gap-3">
          <AlertDialogCancel as-child
            ><Button type="button" variant="outline">{{ t('cancel') }}</Button></AlertDialogCancel
          ><AlertDialogAction as-child
            ><Button
              type="button"
              :variant="destructive ? 'destructive' : 'default'"
              @click="$emit('confirm')"
              >{{ confirmLabel || t('confirm') }}</Button
            ></AlertDialogAction
          >
        </div></AlertDialogContent
      ></AlertDialogPortal
    ></AlertDialogRoot
  >
</template>
