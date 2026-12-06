<script setup lang="ts">
import { computed } from 'vue';
import qrcode from 'qrcode-generator';
const props = defineProps<{ value: string; label: string }>();
const matrix = computed(() => {
  const code = qrcode(0, 'M');
  code.addData(props.value, 'Byte');
  code.make();
  const size = code.getModuleCount();
  let path = '';
  for (let y = 0; y < size; y++)
    for (let x = 0; x < size; x++) if (code.isDark(y, x)) path += `M${x + 4} ${y + 4}h1v1h-1z`;
  return { size: size + 8, path };
});
</script>
<template>
  <svg
    :viewBox="`0 0 ${matrix.size} ${matrix.size}`"
    role="img"
    :aria-label="label"
    class="aspect-square w-52 max-w-full rounded-xl bg-white"
    shape-rendering="crispEdges"
  >
    <rect :width="matrix.size" :height="matrix.size" fill="#fff" />
    <path :d="matrix.path" fill="#0C1427" />
  </svg>
</template>
