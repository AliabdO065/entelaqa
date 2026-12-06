<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { ListFilter, LoaderCircle } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
const emit = defineEmits<{ apply: [] }>();
const { t } = usePreferences();
const busy = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;
const composing = ref(false);
function clear() {
  clearTimeout(timer);
}
function apply() {
  clear();
  if (!composing.value) void nextTick(() => emit('apply'));
}
function input(event: Event) {
  if (composing.value || (event instanceof InputEvent && event.isComposing)) return;
  const element = event.target;
  if (
    !(element instanceof HTMLInputElement) ||
    ['checkbox', 'radio', 'date', 'month'].includes(element.type)
  )
    return;
  clear();
  timer = setTimeout(apply, 320);
}
function change(event: Event) {
  const element = event.target;
  if (
    element instanceof HTMLSelectElement ||
    (element instanceof HTMLInputElement &&
      ['checkbox', 'radio', 'date', 'month'].includes(element.type))
  )
    apply();
}
const stopStart = router.on('start', () => {
  busy.value = true;
});
const stopFinish = router.on('finish', () => {
  busy.value = false;
});
const stopBefore = router.on('before', clear);
onBeforeUnmount(() => {
  clear();
  stopStart();
  stopFinish();
  stopBefore();
});
</script>
<template>
  <form
    class="filter-bar"
    role="search"
    :aria-label="t('uxFilters')"
    :aria-busy="busy"
    @submit.prevent="apply"
    @input="input"
    @change="change"
    @compositionstart="composing = true"
    @compositionend="
      composing = false;
      input($event);
    "
  >
    <div class="filter-bar-caption">
      <ListFilter class="size-4" aria-hidden="true" /><span>{{ t('uxFilters') }}</span
      ><span
        class="ms-auto flex items-center gap-2 text-xs font-normal text-muted-foreground"
        role="status"
        ><LoaderCircle
          v-if="busy"
          class="size-3.5 animate-spin motion-reduce:animate-none"
          aria-hidden="true"
        />{{ t(busy ? 'loading' : 'uxLive') }}</span
      >
    </div>
    <div class="filter-bar-fields"><slot /></div>
  </form>
</template>
