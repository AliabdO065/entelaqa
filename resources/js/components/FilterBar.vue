<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { LoaderCircle } from '@lucide/vue';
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
    data-testid="directory-filters"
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
    <span class="sr-only" role="status">{{ t(busy ? 'loading' : 'uxLive') }}</span>
    <LoaderCircle
      v-if="busy"
      class="filter-loading size-4 animate-spin motion-reduce:animate-none"
      aria-hidden="true"
    />
    <div class="filter-bar-fields"><slot /></div>
  </form>
</template>
