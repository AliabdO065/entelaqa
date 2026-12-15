<script setup lang="ts">
import { computed, ref, watch } from 'vue';
const props = withDefaults(defineProps<{ name: string; src?: string | null; large?: boolean }>(), {
  src: null,
  large: false,
});
const failed = ref(false);
watch(
  () => props.src,
  () => {
    failed.value = false;
  },
);
const initials = computed(() =>
  props.name
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => Array.from(part)[0])
    .join(''),
);
</script>
<template>
  <span class="profile-avatar" :class="large ? 'profile-avatar-large' : ''" aria-hidden="true">
    <img v-if="src && !failed" :src="src" alt="" decoding="async" @error="failed = true" />
    <span v-else class="profile-avatar-initials">{{ initials }}</span>
  </span>
</template>
