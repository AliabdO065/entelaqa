<script setup lang="ts">
import { Moon, Sun } from '@lucide/vue';
import { usePreferences } from '@/composables/usePreferences';
const { t, appearance, setAppearance } = usePreferences();
</script>
<template>
  <button
    type="button"
    class="icon-button"
    :aria-label="t(appearance === 'dark' ? 'switchToLight' : 'switchToDark')"
    :title="t(appearance === 'dark' ? 'switchToLight' : 'switchToDark')"
    :aria-pressed="appearance === 'dark'"
    data-testid="theme-trigger"
    @click="setAppearance(appearance === 'dark' ? 'light' : 'dark')"
  >
    <Sun v-if="appearance === 'dark'" class="size-[18px]" aria-hidden="true" />
    <Moon v-else class="size-[18px]" aria-hidden="true" />
  </button>
</template>
